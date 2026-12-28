<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Sales\Model\ResourceModel\Provider;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\FlagManager;
use Magento\Framework\ObjectManagerInterface;
use Magento\Sales\Model\ResourceModel\Grid;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Covers how timestamp mismatches are found over several scheduled runs.
 */
class UpdatedAtListProviderBoundedScanTest extends TestCase
{
    private const GRID = 'sales_order_grid';

    private const RANGE = 10000;

    private const OLD_TIMESTAMP = '2020-01-01 12:00:00';

    /** @var ObjectManagerInterface */
    private ObjectManagerInterface $objectManager;

    /** @var AdapterInterface */
    private AdapterInterface $connection;

    protected function setUp(): void
    {
        $this->objectManager = Bootstrap::getObjectManager();
        $this->connection = $this->objectManager->get(ResourceConnection::class)->getConnection('sales');
    }

    #[DataFixture('Magento/Sales/_files/order.php')]
    public function testOlderMismatchesAreFoundOneRangePerRunWithoutDelayingLatestUpdates(): void
    {
        [$first, $last] = $this->createOrdersWithOldMismatches();
        $latest = $first + self::RANGE + 1;

        // A run that finds the first order but fails to write it does not move the scan.
        self::assertContains(
            $first,
            array_map(
                'intval',
                $this->objectManager->create(UpdatedAtListProvider::class)->getIds('sales_order', self::GRID)
            )
        );

        // The scan starts at the first order, so the last order is in the third range.
        foreach ([[$first], [], [$last]] as $run => $expected) {
            $stale = array_filter([$first, $last], fn(int $entityId): bool => $this->isStale($entityId));
            $this->makeGridRowStale($latest, gmdate('Y-m-d H:i:s', time() - 30 + $run));

            $this->runSchedule();

            self::assertFalse($this->isStale($latest), "Run $run must sync the latest update.");
            $synced = array_filter($stale, fn(int $entityId): bool => !$this->isStale($entityId));
            self::assertSame($expected, array_values($synced), "Older orders synced in run $run.");
        }

        // A mismatch that appears behind the position of the scan is found on the next pass.
        $this->makeGridRowStale($first, self::OLD_TIMESTAMP);
        $runsUntilFound = (int)ceil($first / self::RANGE);
        for ($run = 1; $run <= $runsUntilFound; $run++) {
            self::assertTrue($this->isStale($first));
            $this->runSchedule();
        }
        self::assertFalse($this->isStale($first));
    }

    #[
        AppArea('adminhtml'),
        Config('dev/grid/async_indexing', 1),
        DataFixture('Magento/Sales/_files/order.php')
    ]
    public function testDisablingAsyncIndexingSyncsAllMismatches(): void
    {
        [$first, $last] = $this->createOrdersWithOldMismatches();

        $this->objectManager->get(ManagerInterface::class)->dispatch('config_data_dev_grid_async_indexing_disabled');

        self::assertFalse($this->isStale($first));
        self::assertFalse($this->isStale($last), 'No scheduled run follows, so all orders must be synced.');
    }

    /**
     * Creates orders in three scan ranges. The first and the last one differ from the grid.
     *
     * @return int[] IDs of the first and the last order
     */
    private function createOrdersWithOldMismatches(): array
    {
        $first = (int)$this->connection->fetchOne(
            $this->connection->select()->from($this->connection->getTableName('sales_order'), 'entity_id')
                ->where('increment_id = ?', '100000001')
        );
        $last = $first + 2 * self::RANGE;
        $this->createOrders($first + 1, $last);
        $this->objectManager->get(FlagManager::class)
            ->saveFlag('sales_grid_async_timestamp_entity_id_' . self::GRID, $first - 1);
        $this->makeGridRowStale($first, self::OLD_TIMESTAMP);
        $this->makeGridRowStale($last, self::OLD_TIMESTAMP);

        return [$first, $last];
    }

    /**
     * Runs the scheduled refresh as a new process would.
     */
    private function runSchedule(): void
    {
        /** @var Grid $grid */
        $grid = $this->objectManager->create(
            'Magento\Sales\Model\ResourceModel\Order\Grid',
            ['notSyncedDataProvider' => $this->objectManager->create(UpdatedAtListProvider::class)]
        );
        $grid->refreshBySchedule();
    }

    /**
     * Creates orders updated a minute ago, enough to fill the check of the latest updates.
     */
    private function createOrders(int $fromEntityId, int $toEntityId): void
    {
        $updatedAt = gmdate('Y-m-d H:i:s', time() - 60);
        foreach (array_chunk(range($fromEntityId, $toEntityId), 5000) as $entityIds) {
            $this->connection->insertMultiple(
                $this->connection->getTableName('sales_order'),
                array_map(
                    static fn(int $entityId): array => [
                        'entity_id' => $entityId,
                        'increment_id' => 'scan' . $entityId,
                        'store_id' => 1,
                        'updated_at' => $updatedAt
                    ],
                    $entityIds
                )
            );
        }
    }

    /**
     * Leaves an order with a newer status and timestamp than its grid row.
     */
    private function makeGridRowStale(int $entityId, string $updatedAt): void
    {
        $this->connection->update(
            $this->connection->getTableName('sales_order'),
            ['status' => 'holded', 'updated_at' => $updatedAt],
            ['entity_id = ?' => $entityId]
        );
        $this->connection->insertOnDuplicate(
            $this->connection->getTableName(self::GRID),
            ['entity_id' => $entityId, 'status' => 'pending', 'updated_at' => null],
            ['status', 'updated_at']
        );
    }

    private function isStale(int $entityId): bool
    {
        return $this->connection->fetchOne(
            $this->connection->select()->from($this->connection->getTableName(self::GRID), 'status')
                ->where('entity_id = ?', $entityId)
        ) !== 'holded';
    }
}
