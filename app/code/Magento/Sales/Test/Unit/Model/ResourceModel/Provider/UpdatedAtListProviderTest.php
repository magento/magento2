<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Sales\Test\Unit\Model\ResourceModel\Provider;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\FlagManager;
use Magento\Sales\Model\ResourceModel\Provider\UpdatedAtListProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class UpdatedAtListProviderTest extends TestCase
{
    private const CUTOFF = '2026-01-01 12:00:00';

    private const FLAG = 'sales_grid_async_timestamp_entity_id_prefix_sales_order_grid';

    private const LATEST_UPDATES = ['updated_at <= ?' => self::CUTOFF, 'limit' => 10000];

    /**
     * Bounds of the entities read by every query for mismatches.
     *
     * @var array
     */
    private array $queries = [];

    #[DataProvider('rangeDataProvider')]
    public function testGetIdsWithCutoffChecksLatestUpdatesAndNextRange(
        mixed $position,
        int $scanFrom,
        int $scanUntil
    ): void {
        $flagManager = $this->createMock(FlagManager::class);
        $flagManager->method('getFlagData')->with(self::FLAG)->willReturn($position);
        $flagManager->expects($this->once())->method('saveFlag')->with(self::FLAG, $scanUntil);
        $provider = $this->createProvider($flagManager, [['42', '7'], ['7', '3'], [], []]);
        $range = [
            'entity_id > ?' => $scanFrom,
            'entity_id <= ?' => $scanUntil,
            'updated_at <= ?' => self::CUTOFF,
            'limit' => 10000
        ];

        self::assertSame(
            ['42', '7', '3'],
            $provider->getIdsWithCutoff('sales_order', 'sales_order_grid', self::CUTOFF)
        );
        self::assertSame([], $provider->getIdsWithCutoff('sales_order', 'sales_order_grid', self::CUTOFF));
        self::assertSame([self::LATEST_UPDATES, $range, self::LATEST_UPDATES, $range], $this->queries);
    }

    public static function rangeDataProvider(): array
    {
        return [
            'starts at the first entity' => [null, 0, 10000],
            'continues from the saved position' => [10000, 10000, 20000],
            'stops at the last entity' => [20000, 20000, 25000],
            'starts over after the last entity' => [25000, 0, 10000],
        ];
    }

    public function testGetIdsWithCutoffKeepsPositionUntilRangeHasNoMismatches(): void
    {
        $flagManager = $this->createMock(FlagManager::class);
        $flagManager->expects($this->never())->method('saveFlag');
        $provider = $this->createProvider($flagManager, [[], ['2'], [], ['2']]);

        self::assertSame(['2'], $provider->getIdsWithCutoff('sales_order', 'sales_order_grid', self::CUTOFF));
        self::assertSame(['2'], $provider->getIdsWithCutoff('sales_order', 'sales_order_grid', self::CUTOFF));
    }

    public function testGetIdsWithCutoffCompletesOneRangePerCutoff(): void
    {
        $flagManager = $this->createMock(FlagManager::class);
        $flagManager->expects($this->once())->method('saveFlag');
        $provider = $this->createProvider($flagManager, [['1'], [], [], ['3'], ['4']]);

        self::assertSame(['1'], $provider->getIdsWithCutoff('sales_order', 'sales_order_grid', self::CUTOFF));
        self::assertSame([], $provider->getIdsWithCutoff('sales_order', 'sales_order_grid', self::CUTOFF));
        self::assertSame(self::LATEST_UPDATES, $this->queries[2]);
        self::assertSame(
            ['3', '4'],
            $provider->getIdsWithCutoff('sales_order', 'sales_order_grid', '2026-01-01 12:01:00')
        );
    }

    public function testGetIdsWithCutoffSkipsRangeIfLatestUpdatesCoverTheTable(): void
    {
        $flagManager = $this->createMock(FlagManager::class);
        $flagManager->expects($this->never())->method('saveFlag');
        $provider = $this->createProvider($flagManager, [['1']], '10000');

        self::assertSame(['1'], $provider->getIdsWithCutoff('sales_order', 'sales_order_grid', self::CUTOFF));
        self::assertSame([self::LATEST_UPDATES], $this->queries);
    }

    private function createProvider(
        FlagManager $flagManager,
        array $results,
        string $maxEntityId = '25000'
    ): UpdatedAtListProvider {
        $bounds = new \SplObjectStorage();
        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('select')->willReturnCallback(function () use ($bounds): Select {
            $select = $this->createStub(Select::class);
            $bounds[$select] = [];
            $select->method('from')->willReturnCallback(
                static function (mixed $table) use ($select, $bounds): Select {
                    if (is_array($table)) {
                        $bounds[$select] = $bounds[$table['main_table']];
                    }
                    return $select;
                }
            );
            $select->method('joinInner')->willReturnCallback(
                static function (array $table, string $condition) use ($select): Select {
                    self::assertSame(['grid_table' => 'prefix_sales_order_grid'], $table);
                    self::assertSame(
                        'main_table.entity_id = grid_table.entity_id'
                        . ' AND (main_table.updated_at <> grid_table.updated_at OR grid_table.updated_at IS NULL)',
                        $condition
                    );
                    return $select;
                }
            );
            $select->method('where')->willReturnCallback(
                static function (string $condition, mixed $value) use ($select, $bounds): Select {
                    $bounds[$select] = $bounds[$select] + [$condition => $value];
                    return $select;
                }
            );
            $select->method('order')->willReturnSelf();
            $select->method('limit')->willReturnCallback(
                static function (int $limit) use ($select, $bounds): Select {
                    $bounds[$select] = $bounds[$select] + ['limit' => $limit];
                    return $select;
                }
            );
            return $select;
        });
        $connection->method('fetchOne')->willReturn($maxEntityId);
        $connection->method('fetchAll')->willReturnCallback(
            function (Select $select) use (&$results, $bounds): array {
                $this->queries[] = $bounds[$select];
                return array_shift($results);
            }
        );
        $resourceConnection = $this->createStub(ResourceConnection::class);
        $resourceConnection->method('getConnection')->willReturn($connection);
        $resourceConnection->method('getTableName')
            ->willReturnCallback(static fn(string $table): string => 'prefix_' . $table);

        return new UpdatedAtListProvider($resourceConnection, $flagManager);
    }
}
