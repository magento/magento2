<?php
/**
 * Copyright 2017 Adobe
 * All Rights Reserved.
 */
namespace Magento\Sales\Model\ResourceModel\Provider;

use Magento\Framework\FlagManager;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Sales\Model\ResourceModel\Provider\Query\IdListBuilder;

/**
 * Provides latest updated entities ids list
 */
class UpdatedIdListProvider implements NotSyncedDataProviderInterface
{
    /**
     * Number of entity IDs scanned per reconciliation range.
     */
    private const ENTITY_ID_SCAN_RANGE = 10000;

    /**
     * Prefix for persisted per-grid cursor flag.
     */
    private const GRID_CURSOR_FLAG_PREFIX = 'sales_grid_async_last_entity_id_';

    /**
     * Prefix for persisted per-grid position of the recovery scan behind the cursor.
     */
    private const GRID_RECOVERY_FLAG_PREFIX = 'sales_grid_async_recovery_entity_id_';

    /**
     * @var ResourceConnection
     */
    private $resourceConnection;

    /**
     * @var AdapterInterface
     */
    private $connection;

    /**
     * @var IdListBuilder
     */
    private $idListQueryBuilder;

    /**
     * @var FlagManager
     */
    private $flagManager;

    /**
     * Grids whose recovery range was already scanned by this instance.
     *
     * @var bool[]
     */
    private $recoveredGrids = [];

    /**
     * NotSyncedDataProvider constructor.
     * @param ResourceConnection $resourceConnection
     * @param IdListBuilder|null $idListQueryBuilder
     * @param FlagManager|null $flagManager
     */
    public function __construct(
        ResourceConnection $resourceConnection,
        ?IdListBuilder $idListQueryBuilder = null,
        ?FlagManager $flagManager = null
    ) {
        $this->resourceConnection = $resourceConnection;
        $this->idListQueryBuilder = $idListQueryBuilder ?? ObjectManager::getInstance()->get(IdListBuilder::class);
        $this->flagManager = $flagManager ?? ObjectManager::getInstance()->get(FlagManager::class);
    }

    /**
     * @inheritdoc
     */
    public function getIds($mainTableName, $gridTableName)
    {
        $mainTableName = $this->resourceConnection->getTableName($mainTableName);
        $gridTableName = $this->resourceConnection->getTableName($gridTableName);
        $maxEntityId = $this->getMaxEntityId($mainTableName);
        if ($maxEntityId === 0) {
            return [];
        }

        $cursorFlagCode = self::GRID_CURSOR_FLAG_PREFIX . $gridTableName;
        $lastProcessedEntityId = $this->getLastProcessedEntityId($cursorFlagCode, $maxEntityId);
        if ($lastProcessedEntityId < $maxEntityId) {
            $scanUntilEntityId = min($lastProcessedEntityId + self::ENTITY_ID_SCAN_RANGE, $maxEntityId);
            $select = $this->idListQueryBuilder->build(
                $mainTableName,
                $gridTableName,
                $lastProcessedEntityId,
                $scanUntilEntityId
            );
            $ids = $this->getConnection()->fetchAll($select, [], \Zend_Db::FETCH_COLUMN);
            if (!empty($ids)) {
                return $ids;
            }
            $this->flagManager->saveFlag($cursorFlagCode, $scanUntilEntityId);
            $lastProcessedEntityId = $scanUntilEntityId;
        }

        return $this->getMissingIdsBehindCursor($mainTableName, $gridTableName, $lastProcessedEntityId);
    }

    /**
     * Returns missing entity IDs from the next range behind the cursor, starting over once the cursor is reached.
     *
     * A scheduled run calls the provider until nothing is left to sync. The position moves on once the range has no
     * missing rows, so that rows which could not be written are found again by the next run. Only one range is
     * completed per instance.
     *
     * @param string $mainTableName
     * @param string $gridTableName
     * @param int $lastProcessedEntityId
     * @return array
     */
    private function getMissingIdsBehindCursor(
        string $mainTableName,
        string $gridTableName,
        int $lastProcessedEntityId
    ): array {
        if (isset($this->recoveredGrids[$gridTableName])) {
            return [];
        }

        $recoveryFlagCode = self::GRID_RECOVERY_FLAG_PREFIX . $gridTableName;
        $scanFromEntityId = (int)$this->flagManager->getFlagData($recoveryFlagCode);
        if ($scanFromEntityId >= $lastProcessedEntityId) {
            $scanFromEntityId = 0;
        }
        $scanUntilEntityId = min($scanFromEntityId + self::ENTITY_ID_SCAN_RANGE, $lastProcessedEntityId);
        $select = $this->idListQueryBuilder->build(
            $mainTableName,
            $gridTableName,
            $scanFromEntityId,
            $scanUntilEntityId
        );
        $ids = $this->getConnection()->fetchAll($select, [], \Zend_Db::FETCH_COLUMN);
        if (empty($ids)) {
            // Start over right away, or new entities would keep the scan at the end of the table.
            $this->flagManager->saveFlag(
                $recoveryFlagCode,
                $scanUntilEntityId < $lastProcessedEntityId ? $scanUntilEntityId : 0
            );
            $this->recoveredGrids[$gridTableName] = true;
        }

        return $ids;
    }

    /**
     * Returns connection.
     *
     * @return AdapterInterface
     */
    private function getConnection()
    {
        if (!$this->connection) {
            $this->connection = $this->resourceConnection->getConnection('sales');
        }

        return $this->connection;
    }

    /**
     * Returns maximum entity ID for source table.
     *
     * @param string $mainTableName
     * @return int
     */
    private function getMaxEntityId(string $mainTableName): int
    {
        $select = $this->getConnection()->select()->from(
            ['main_table' => $mainTableName],
            ['max_entity_id' => new \Zend_Db_Expr('MAX(main_table.entity_id)')]
        );
        $maxEntityId = (int)$this->getConnection()->fetchOne($select);

        return max(0, $maxEntityId);
    }

    /**
     * Returns last processed entity ID for a grid cursor.
     *
     * @param string $cursorFlagCode
     * @param int $maxEntityId
     * @return int
     */
    private function getLastProcessedEntityId(string $cursorFlagCode, int $maxEntityId): int
    {
        $storedCursor = $this->flagManager->getFlagData($cursorFlagCode);
        if (!is_numeric($storedCursor)) {
            return max(0, $maxEntityId - self::ENTITY_ID_SCAN_RANGE);
        }

        return max(0, min((int)$storedCursor, $maxEntityId));
    }
}
