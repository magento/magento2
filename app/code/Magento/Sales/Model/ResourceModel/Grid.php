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
        ?LastUpdateTimeCache $lastUpdateTimeCache = null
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

        parent::__construct($context, $connectionName);

        $this->connection = $this->_resources->getConnection('sales');
    }

    /**
     * Adds new orders to the grid.
     *
     * Only orders that correspond to $value and $field parameters will be added.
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

        // need for backward compatibility
        return $this->getConnection()->query($sql);
    }

    /**
     * Adds new orders to the grid.
     *
     * Missing rows and eligible timestamp mismatches are reconciled.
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
     * Syncs the grid completely, for when no scheduled run will follow.
     *
     * A scheduled run looks for timestamp mismatches in a limited number of rows only. This also checks all others.
     *
     * @return void
     */
    public function refreshAll(): void
    {
        $this->refreshBySchedule();

        $entityId = 0;
        do {
            $select = $this->getConnection()->select()
                ->from(['main_table' => $this->getTable($this->mainTableName)], ['entity_id'])
                ->joinInner(
                    ['grid_table' => $this->getTable($this->gridTableName)],
                    'main_table.entity_id = grid_table.entity_id'
                    . ' AND (main_table.updated_at <> grid_table.updated_at OR grid_table.updated_at IS NULL)',
                    []
                )
                ->where('main_table.entity_id > ?', $entityId)
                ->order('main_table.entity_id')
                ->limit(self::BATCH_SIZE);
            $bunch = $this->getConnection()->fetchCol($select);
            if ($bunch) {
                // One statement, so that an entity saved at the same time is not overwritten with its previous values.
                $this->getConnection()->query(
                    $this->getConnection()->insertFromSelect(
                        $this->getGridOriginSelect()->where($this->mainTableName . '.entity_id IN (?)', $bunch),
                        $this->getTable($this->gridTableName),
                        array_keys($this->columns),
                        AdapterInterface::INSERT_ON_DUPLICATE
                    )
                );
                $entityId = end($bunch);
            }
        } while ($bunch);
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
