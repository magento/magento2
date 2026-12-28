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
            // A document save locks the document, then its order. Locking them the other way round here could deadlock.
            $inTransaction = $this->getConnection()->getTransactionLevel() > 0;
            foreach ($this->dependentGrids as $grid) {
                $refresh = static fn () => $grid->refresh($value, $grid->getOrderIdField());
                $inTransaction ? $this->addCommitCallback($refresh) : $refresh();
            }
        }

        // need for backward compatibility
        return $this->getConnection()->query($sql);
    }

    /**
     * Refreshes rows that belong to the given orders and were last updated at or before the cutoff.
     *
     * Rows updated after the cutoff are left to this grid's own schedule. Their grid timestamp is cleared, so
     * that schedule rewrites them even if they were indexed in the same second as a later change to their order.
     *
     * @param array $orderIds
     * @param string $cutoff
     * @return void
     */
    public function refreshByOrderIds(array $orderIds, string $cutoff): void
    {
        $connection = $this->getConnection();
        $select = $this->getGridOriginSelect()
            ->where($this->orderIdField . ' IN (?)', $orderIds)
            ->where($this->mainTableName . '.updated_at <= ?', $cutoff);
        $connection->query(
            $connection->insertFromSelect(
                $select,
                $this->getTable($this->gridTableName),
                array_keys($this->columns),
                AdapterInterface::INSERT_ON_DUPLICATE
            )
        );

        $entityIds = $connection->fetchCol(
            $connection->select()
                ->from([$this->mainTableName => $this->getTable($this->mainTableName)], ['entity_id'])
                ->where($this->orderIdField . ' IN (?)', $orderIds)
        );
        $connection->update(
            $this->getTable($this->gridTableName),
            ['updated_at' => null],
            ['entity_id IN (?)' => $entityIds, 'updated_at > ?' => $cutoff]
        );
    }

    /**
     * Adds new orders to the grid.
     *
     * Missing rows and eligible timestamp mismatches are reconciled. Dependent grids are refreshed
     * before the rows are written, so a failed refresh is retried on the next run.
     *
     * @return void
     */
    public function refreshBySchedule()
    {
        $cutoff = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->sub(new \DateInterval('PT1S'))
            ->format('Y-m-d H:i:s');

        $lastUpdatedAt = null;
        $iteration = 0;
        while ($iteration < self::MAX_REFRESH_ITERATIONS) {
            $iteration++;
            $notSyncedIds = $this->notSyncedDataProvider
                ->getIdsWithCutoff($this->mainTableName, $this->gridTableName, $cutoff);
            if (empty($notSyncedIds)) {
                break;
            }
            foreach (array_chunk($notSyncedIds, self::BATCH_SIZE) as $bunch) {
                $select = $this->getGridOriginSelect()->where($this->mainTableName . '.entity_id IN (?)', $bunch);
                $fetchResult = $this->getConnection()->fetchAll($select);
                foreach ($this->dependentGrids as $grid) {
                    $grid->refreshByOrderIds($bunch, $cutoff);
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
