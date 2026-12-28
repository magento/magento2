<?php
/**
 * Copyright 2017 Adobe
 * All Rights Reserved.
 */
namespace Magento\Sales\Model\ResourceModel\Provider;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\FlagManager;

/**
 * Retrieves IDs of entities whose source and grid timestamps differ.
 *
 * Checks the latest updates every time and all other entities one ID range per run, so that the cost of a run does not
 * grow with the source table.
 */
class UpdatedAtListProvider implements NotSyncedDataProviderInterface, NotSyncedDataProviderWithCutoffInterface
{
    /**
     * Number of latest updates to check.
     */
    private const LATEST_UPDATES_LIMIT = 10000;

    /**
     * Number of entity IDs to scan per run.
     */
    private const ENTITY_ID_SCAN_RANGE = 10000;

    /**
     * Prefix for persisted per-grid position of the entity ID scan.
     */
    private const GRID_SCAN_FLAG_PREFIX = 'sales_grid_async_timestamp_entity_id_';

    /**
     * @var ResourceConnection
     */
    private $resourceConnection;

    /**
     * @var AdapterInterface
     */
    private $connection;

    /**
     * @var FlagManager
     */
    private $flagManager;

    /**
     * Cutoff of the last run that scanned an ID range, by grid.
     *
     * @var string[]
     */
    private $scannedCutoffs = [];

    /**
     * @param ResourceConnection $resourceConnection
     * @param FlagManager|null $flagManager
     */
    public function __construct(
        ResourceConnection $resourceConnection,
        ?FlagManager $flagManager = null
    ) {
        $this->connection = $resourceConnection->getConnection('sales');
        $this->resourceConnection = $resourceConnection;
        $this->flagManager = $flagManager ?? ObjectManager::getInstance()->get(FlagManager::class);
    }

    /**
     * @inheritdoc
     */
    public function getIds($mainTableName, $gridTableName)
    {
        $cutoff = (new \DateTimeImmutable('now', new \DateTimeZone('UTC')))
            ->sub(new \DateInterval('PT1S'))
            ->format('Y-m-d H:i:s');
        return $this->getIdsWithCutoff($mainTableName, $gridTableName, $cutoff);
    }

    /**
     * @inheritdoc
     */
    public function getIdsWithCutoff($mainTableName, $gridTableName, $cutoff)
    {
        $mainTableName = $this->resourceConnection->getTableName($mainTableName);
        $gridTableName = $this->resourceConnection->getTableName($gridTableName);
        $latestUpdates = $this->connection->select()
            ->from($mainTableName, ['entity_id', 'updated_at'])
            ->where('updated_at <= ?', $cutoff)
            ->order(['updated_at ' . Select::SQL_DESC, 'entity_id ' . Select::SQL_DESC])
            ->limit(self::LATEST_UPDATES_LIMIT);

        return array_values(array_unique(array_merge(
            $this->getMismatchedIds($latestUpdates, $gridTableName),
            $this->getMismatchedIdsFromNextRange($mainTableName, $gridTableName, $cutoff)
        )));
    }

    /**
     * Returns mismatches from the next range of entity IDs, starting over once the last entity is reached.
     *
     * A scheduled run calls the provider with the same cutoff until nothing is left to sync. The position moves on once
     * the range has no mismatches, so that rows which could not be written are found again by the next run. Only one
     * range is completed per cutoff.
     *
     * @param string $mainTableName
     * @param string $gridTableName
     * @param string $cutoff
     * @return array
     */
    private function getMismatchedIdsFromNextRange(string $mainTableName, string $gridTableName, string $cutoff): array
    {
        if (($this->scannedCutoffs[$gridTableName] ?? null) === $cutoff) {
            return [];
        }

        $maxEntityId = (int)$this->connection->fetchOne(
            $this->connection->select()->from($mainTableName, [new \Zend_Db_Expr('MAX(entity_id)')])
        );
        if ($maxEntityId <= self::LATEST_UPDATES_LIMIT) {
            // The check of the latest updates covers the whole table.
            return [];
        }
        $flagCode = self::GRID_SCAN_FLAG_PREFIX . $gridTableName;
        $scanFromEntityId = (int)$this->flagManager->getFlagData($flagCode);
        if ($scanFromEntityId >= $maxEntityId) {
            $scanFromEntityId = 0;
        }
        $scanUntilEntityId = min($scanFromEntityId + self::ENTITY_ID_SCAN_RANGE, $maxEntityId);
        $range = $this->connection->select()
            ->from($mainTableName, ['entity_id', 'updated_at'])
            ->where('entity_id > ?', $scanFromEntityId)
            ->where('entity_id <= ?', $scanUntilEntityId)
            ->where('updated_at <= ?', $cutoff)
            ->limit(self::ENTITY_ID_SCAN_RANGE);
        $ids = $this->getMismatchedIds($range, $gridTableName);
        if (empty($ids)) {
            // Start over right away, or new entities would keep the scan at the end of the table.
            $this->flagManager->saveFlag($flagCode, $scanUntilEntityId < $maxEntityId ? $scanUntilEntityId : 0);
            $this->scannedCutoffs[$gridTableName] = $cutoff;
        }

        return $ids;
    }

    /**
     * Returns IDs of the selected entities whose grid timestamp is different or empty.
     *
     * The limit of the subselect makes the database read the selected entities first, not the whole grid.
     *
     * @param Select $entities
     * @param string $gridTableName
     * @return array
     */
    private function getMismatchedIds(Select $entities, string $gridTableName): array
    {
        $select = $this->connection->select()
            ->from(['main_table' => $entities], ['main_table.entity_id'])
            ->joinInner(
                ['grid_table' => $gridTableName],
                'main_table.entity_id = grid_table.entity_id'
                . ' AND (main_table.updated_at <> grid_table.updated_at OR grid_table.updated_at IS NULL)',
                []
            );

        return $this->connection->fetchAll($select, [], \Zend_Db::FETCH_COLUMN);
    }
}
