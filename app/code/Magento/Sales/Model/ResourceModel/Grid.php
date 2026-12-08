<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
namespace Magento\Sales\Model\ResourceModel;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\ResourceModel\Db\Context;
use Magento\Sales\Model\Grid\LastUpdateTimeCache;
use Magento\Sales\Model\ResourceModel\Provider\NotSyncedDataProviderWithCutoffInterface;

/**
 * Sales order grid resource model.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class Grid extends AbstractGrid
{
    /**
     * @var string
     */
    protected $gridTableName;

    /**
     * @var string
     */
    protected $mainTableName;

    /**
     * @var string
     */
    protected $orderIdField;

    /**
     * @var array
     */
    protected $joins;

    /**
     * @var array
     */
    protected $columns;

    /**
     * @var NotSyncedDataProviderWithCutoffInterface
     */
    private $notSyncedDataProvider;

    /**
     * @var LastUpdateTimeCache
     */
    private $lastUpdateTimeCache;

    /**
     * Grids whose rows also project this grid's entity, matched by their order ID field
     *
     * @var Grid[]
     */
    private $dependentGrids;

    /**
     * Order grid rows batch size
     */
    public const BATCH_SIZE = 100;

    /**
     * Maximum reconciliation iterations per cron run.
     */
    private const MAX_REFRESH_ITERATIONS = 1000;

    /**
     * @param Context $context
     * @param string $mainTableName
     * @param string $gridTableName
     * @param string $orderIdField
     * @param array $joins
     * @param array $columns
     * @param string $connectionName
     * @param NotSyncedDataProviderWithCutoffInterface|null $notSyncedDataProvider
     * @param LastUpdateTimeCache|null $lastUpdateTimeCache
     * @param Grid[] $dependentGrids
     * @SuppressWarnings(PHPMD.ExcessiveParameterList)
     */
    public function __construct(
        Context $context,
        $mainTableName,
        $gridTableName,
        $orderIdField,
        array $joins = [],
        array $columns = [],
        $connectionName = null,
        ?NotSyncedDataProviderWithCutoffInterface $notSyncedDataProvider = null,
        ?LastUpdateTimeCache $lastUpdateTimeCache = null,
        array $dependentGrids = []
    ) {
        $this->mainTableName = $mainTableName;
        $this->gridTableName = $gridTableName;
        $this->orderIdField = $orderIdField;
        $this->joins = $joins;
        $this->columns = $columns;
        $this->notSyncedDataProvider = $notSyncedDataProvider ??
            ObjectManager::getInstance()->get(NotSyncedDataProviderWithCutoffInterface::class);
        $this->lastUpdateTimeCache = $lastUpdateTimeCache ??
            ObjectManager::getInstance()->get(LastUpdateTimeCache::class);
        $this->dependentGrids = $dependentGrids;

        parent::__construct($context, $connectionName);

        $this->connection = $this->_resources->getConnection('sales');
    }

    /**
     * Adds new orders to the grid.
     *
     * Only orders that correspond to $value and $field parameters will be added.
     * Refreshing by entity ID also refreshes the dependent grids' rows for that entity.
     *
     * @param int|string $value
     * @param null|string $field
     * @return \Zend_Db_Statement_Interface
     */
    public function refresh($value, $field = null)
    {
        $select = $this->getGridOriginSelect()
            ->where(($field ?: $this->mainTableName . '.entity_id') . ' = ?', $value);
        $sql = $this->getConnection()
            ->insertFromSelect(
                $select,
                $this->getTable($this->gridTableName),
                array_keys($this->columns),
                AdapterInterface::INSERT_ON_DUPLICATE
            );

        $this->addCommitCallback(function () use ($sql) {
            $this->getConnection()->query($sql);
        });

        if ($field === null) {
            foreach ($this->dependentGrids as $grid) {
                $grid->refresh($value, $grid->getOrderIdField());
            }
        }

        // need for backward compatibility
        return $this->getConnection()->query($sql);
    }

    /**
     * Refreshes rows that belong to the given orders and were last updated at or before the cutoff.
     *
     * @param array $orderIds
     * @param string $cutoff
     * @return array IDs of the given orders that have rows updated after the cutoff
     */
    public function refreshByOrderIds(array $orderIds, string $cutoff): array
    {
        $select = $this->getGridOriginSelect()
            ->where($this->orderIdField . ' IN (?)', $orderIds)
            ->where($this->mainTableName . '.updated_at <= ?', $cutoff);
        $this->getConnection()->query(
            $this->getConnection()->insertFromSelect(
                $select,
                $this->getTable($this->gridTableName),
                array_keys($this->columns),
                AdapterInterface::INSERT_ON_DUPLICATE
            )
        );

        return $this->getConnection()->fetchCol(
            $this->getConnection()->select()
                ->distinct()
                ->from([$this->mainTableName => $this->getTable($this->mainTableName)], [$this->orderIdField])
                ->where($this->orderIdField . ' IN (?)', $orderIds)
                ->where($this->mainTableName . '.updated_at > ?', $cutoff)
        );
    }

    /**
     * Adds new orders to the grid.
     *
     * Missing rows and eligible timestamp mismatches are reconciled. Dependent grids are refreshed
     * before the rows are written, so a failed refresh is retried on the next run. Rows whose dependent
     * rows were updated after the cutoff are left out of sync until a later run can refresh both.
     *
     * @return void
     */
    public function refreshBySchedule()
    {
        $cutoff = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->sub(new \DateInterval('PT1S'))
            ->format('Y-m-d H:i:s');

        $lastUpdatedAt = null;
        $deferredIds = [];
        $iteration = 0;
        while ($iteration < self::MAX_REFRESH_ITERATIONS) {
            $iteration++;
            $notSyncedIds = array_diff(
                $this->notSyncedDataProvider->getIdsWithCutoff($this->mainTableName, $this->gridTableName, $cutoff),
                array_keys($deferredIds)
            );
            if (empty($notSyncedIds)) {
                break;
            }
            foreach (array_chunk($notSyncedIds, self::BATCH_SIZE) as $bunch) {
                $select = $this->getGridOriginSelect()->where($this->mainTableName . '.entity_id IN (?)', $bunch);
                $fetchResult = $this->getConnection()->fetchAll($select);
                $bunchDeferredIds = [];
                foreach ($this->dependentGrids as $grid) {
                    foreach ($grid->refreshByOrderIds($bunch, $cutoff) as $orderId) {
                        $bunchDeferredIds[$orderId] = true;
                    }
                }
                if ($bunchDeferredIds) {
                    $deferredIds += $bunchDeferredIds;
                    $fetchResult = array_values(array_filter(
                        $fetchResult,
                        fn (array $row) => !isset($bunchDeferredIds[$row['entity_id']])
                    ));
                }
                if (!$fetchResult) {
                    continue;
                }

                $this->getConnection()->insertOnDuplicate(
                    $this->getTable($this->gridTableName),
                    $fetchResult,
                    array_keys($this->columns)
                );

                $timestamps = array_column($fetchResult, 'updated_at');
                if ($timestamps) {
                    $lastUpdatedAt = max(max($timestamps), $lastUpdatedAt);
                    $this->lastUpdateTimeCache->save($this->gridTableName, $lastUpdatedAt);
                }
            }
        }
    }

    /**
     * Get order id field.
     *
     * @return string
     */
    public function getOrderIdField()
    {
        return $this->orderIdField;
    }

    /**
     * Returns select object
     *
     * @return \Magento\Framework\DB\Select
     */
    public function getGridOriginSelect()
    {
        $select = $this->getConnection()->select()
            ->from([$this->mainTableName => $this->getTable($this->mainTableName)], []);
        foreach ($this->joins as $joinName => $data) {
            $select->joinLeft(
                [$joinName => $this->getTable($data['table'])],
                sprintf(
                    '%s.%s = %s.%s',
                    $this->mainTableName,
                    $data['origin_column'],
                    $joinName,
                    $data['target_column']
                ),
                []
            );
        }
        $columns = [];
        foreach ($this->columns as $key => $value) {
            if ($value instanceof \Zend_Db_Expr) {
                $columns[$key] = $value;
            } else {
                $columns[$key] = new \Zend_Db_Expr($value);
            }
        }
        $select->columns($columns);
        return $select;
    }

    /**
     * @inheritDoc
     */
    public function getMainTable()
    {
        if (empty($this->mainTableName)) {
            throw new LocalizedException(new \Magento\Framework\Phrase('Empty main table name'));
        }
        return $this->mainTableName;
    }
}
