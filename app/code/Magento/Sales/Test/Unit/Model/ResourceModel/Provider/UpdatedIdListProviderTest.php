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
use Magento\Sales\Model\ResourceModel\Provider\Query\IdListBuilder;
use Magento\Sales\Model\ResourceModel\Provider\UpdatedIdListProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class UpdatedIdListProviderTest extends TestCase
{
    private const CURSOR_FLAG = 'sales_grid_async_last_entity_id_sales_order_grid';

    private const RECOVERY_FLAG = 'sales_grid_async_recovery_entity_id_sales_order_grid';

    /**
     * @var ResourceConnection&MockObject
     */
    private $resourceConnection;

    /**
     * @var AdapterInterface&MockObject
     */
    private $connection;

    /**
     * @var IdListBuilder&MockObject
     */
    private $idListBuilder;

    /**
     * @var FlagManager&MockObject
     */
    private $flagManager;

    protected function setUp(): void
    {
        $this->resourceConnection = $this->createMock(ResourceConnection::class);
        $this->connection = $this->createMock(AdapterInterface::class);
        $this->idListBuilder = $this->createMock(IdListBuilder::class);
        $this->flagManager = $this->createMock(FlagManager::class);

        $this->resourceConnection->method('getConnection')
            ->with('sales')
            ->willReturn($this->connection);
        $this->resourceConnection->method('getTableName')
            ->willReturnCallback(static fn(string $table): string => $table);
    }

    public function testGetIdsUsesPersistedCursorRange(): void
    {
        $maxEntitySelect = $this->createMock(Select::class);
        $idSelect = $this->createStub(Select::class);

        $this->connection->expects($this->once())
            ->method('select')
            ->willReturn($maxEntitySelect);
        $maxEntitySelect->expects($this->once())
            ->method('from')
            ->with(['main_table' => 'sales_order'], $this->anything())
            ->willReturnSelf();
        $this->connection->expects($this->once())
            ->method('fetchOne')
            ->with($maxEntitySelect)
            ->willReturn(12000);

        $this->flagManager->expects($this->once())
            ->method('getFlagData')
            ->with('sales_grid_async_last_entity_id_sales_order_grid')
            ->willReturn(10000);
        $this->idListBuilder->expects($this->once())
            ->method('build')
            ->with('sales_order', 'sales_order_grid', 10000, 12000)
            ->willReturn($idSelect);
        $this->connection->expects($this->once())
            ->method('fetchAll')
            ->with($idSelect, [], \Zend_Db::FETCH_COLUMN)
            ->willReturn([11001, 11002]);
        $this->flagManager->expects($this->never())->method('saveFlag');

        $provider = new UpdatedIdListProvider($this->resourceConnection, $this->idListBuilder, $this->flagManager);
        $actual = $provider->getIds('sales_order', 'sales_order_grid');

        self::assertSame([11001, 11002], $actual);
    }

    /**
     * @param int $maxEntityId
     * @param array $storedFlags
     * @param array $expectedRanges
     * @param array $expectedFlags
     */
    #[DataProvider('emptyRangeDataProvider')]
    public function testGetIdsScansOneRangeBehindCursorPerInstance(
        int $maxEntityId,
        array $storedFlags,
        array $expectedRanges,
        array $expectedFlags
    ): void {
        $ranges = [];
        $flags = $storedFlags;
        $this->mockStorage($maxEntityId, $flags, $ranges, []);

        $provider = new UpdatedIdListProvider($this->resourceConnection, $this->idListBuilder, $this->flagManager);

        self::assertSame([], $provider->getIds('sales_order', 'sales_order_grid'));
        self::assertSame($expectedRanges, $ranges);
        self::assertSame($expectedFlags, $flags);

        self::assertSame([], $provider->getIds('sales_order', 'sales_order_grid'));
        self::assertSame($expectedRanges, $ranges, 'A run must not scan a second range behind the cursor');
    }

    /**
     * @return array
     */
    public static function emptyRangeDataProvider(): array
    {
        return [
            'new cursor starts from tail' => [
                25000,
                [],
                [[15000, 25000], [0, 10000]],
                [self::CURSOR_FLAG => 25000, self::RECOVERY_FLAG => 10000],
            ],
            'caught-up cursor is kept' => [
                50000,
                [self::CURSOR_FLAG => 50000],
                [[0, 10000]],
                [self::CURSOR_FLAG => 50000, self::RECOVERY_FLAG => 10000],
            ],
            'stale cursor above max is clamped' => [
                50000,
                [self::CURSOR_FLAG => 60000, self::RECOVERY_FLAG => 45000],
                [[45000, 50000]],
                [self::CURSOR_FLAG => 60000, self::RECOVERY_FLAG => 0],
            ],
            'recovery resumes from its own position' => [
                50000,
                [self::CURSOR_FLAG => 50000, self::RECOVERY_FLAG => 10000],
                [[10000, 20000]],
                [self::CURSOR_FLAG => 50000, self::RECOVERY_FLAG => 20000],
            ],
            'recovery starts over once it reaches the cursor' => [
                50000,
                [self::CURSOR_FLAG => 50000, self::RECOVERY_FLAG => 40000],
                [[40000, 50000]],
                [self::CURSOR_FLAG => 50000, self::RECOVERY_FLAG => 0],
            ],
            'position above the cursor starts over' => [
                50000,
                [self::CURSOR_FLAG => 50000, self::RECOVERY_FLAG => 60000],
                [[0, 10000]],
                [self::CURSOR_FLAG => 50000, self::RECOVERY_FLAG => 10000],
            ],
        ];
    }

    public function testGetIdsReturnsNewEntitiesBeforeMissingOnesBehindCursor(): void
    {
        $ranges = [];
        $flags = [self::CURSOR_FLAG => 50000];
        $this->mockStorage(50001, $flags, $ranges, [[50001], [], [5, 42]]);

        $provider = new UpdatedIdListProvider($this->resourceConnection, $this->idListBuilder, $this->flagManager);

        self::assertSame([50001], $provider->getIds('sales_order', 'sales_order_grid'));
        self::assertSame([5, 42], $provider->getIds('sales_order', 'sales_order_grid'));
        self::assertSame([], $provider->getIds('sales_order', 'sales_order_grid'));
        self::assertSame([[50000, 50001], [50000, 50001], [0, 10000], [0, 10000]], $ranges);
        self::assertSame([self::CURSOR_FLAG => 50001, self::RECOVERY_FLAG => 10000], $flags);
    }

    public function testGetIdsReturnsMissingEntitiesAgainIfTheyWereNotWritten(): void
    {
        $ranges = [];
        $flags = [self::CURSOR_FLAG => 50000, self::RECOVERY_FLAG => 10000];
        $this->mockStorage(50000, $flags, $ranges, [[10005], [10005]]);

        foreach (['failed run', 'next run'] as $run) {
            $provider = new UpdatedIdListProvider($this->resourceConnection, $this->idListBuilder, $this->flagManager);
            self::assertSame([10005], $provider->getIds('sales_order', 'sales_order_grid'), $run);
        }
        self::assertSame([[10000, 20000], [10000, 20000]], $ranges);
        self::assertSame(10000, $flags[self::RECOVERY_FLAG]);
    }

    /**
     * Backs the mocks with in-memory flags and records each scanned entity ID range.
     *
     * @param int $maxEntityId
     * @param array $flags
     * @param array $ranges
     * @param array $results
     * @return void
     */
    private function mockStorage(int $maxEntityId, array &$flags, array &$ranges, array $results): void
    {
        $select = $this->createStub(Select::class);
        $select->method('from')->willReturnSelf();
        $this->connection->method('select')->willReturn($select);
        $this->connection->method('fetchOne')->willReturn($maxEntityId);
        $this->connection->method('fetchAll')->willReturnCallback(
            static function () use (&$results): array {
                return array_shift($results) ?? [];
            }
        );
        $this->idListBuilder->method('build')->willReturnCallback(
            static function (string $main, string $grid, int $from, int $to) use (&$ranges, $select): Select {
                $ranges[] = [$from, $to];
                return $select;
            }
        );
        $this->flagManager->method('getFlagData')->willReturnCallback(
            static function (string $code) use (&$flags): ?int {
                return $flags[$code] ?? null;
            }
        );
        $this->flagManager->method('saveFlag')->willReturnCallback(
            static function (string $code, int $value) use (&$flags): bool {
                $flags[$code] = $value;
                return true;
            }
        );
    }

    public function testGetIdsAdvancesOneStepWhenNewEntityArrives(): void
    {
        $maxEntitySelect = $this->createMock(Select::class);
        $idSelect = $this->createStub(Select::class);

        $this->connection->expects($this->once())
            ->method('select')
            ->willReturn($maxEntitySelect);
        $maxEntitySelect->expects($this->once())
            ->method('from')
            ->with(['main_table' => 'sales_order'], $this->anything())
            ->willReturnSelf();
        $this->connection->expects($this->once())
            ->method('fetchOne')
            ->with($maxEntitySelect)
            ->willReturn(50001);

        $this->flagManager->expects($this->once())
            ->method('getFlagData')
            ->with('sales_grid_async_last_entity_id_sales_order_grid')
            ->willReturn(50000);
        $this->idListBuilder->expects($this->once())
            ->method('build')
            ->with('sales_order', 'sales_order_grid', 50000, 50001)
            ->willReturn($idSelect);
        $this->connection->expects($this->once())
            ->method('fetchAll')
            ->with($idSelect, [], \Zend_Db::FETCH_COLUMN)
            ->willReturn([50001]);
        $this->flagManager->expects($this->never())->method('saveFlag');

        $provider = new UpdatedIdListProvider($this->resourceConnection, $this->idListBuilder, $this->flagManager);
        $actual = $provider->getIds('sales_order', 'sales_order_grid');

        self::assertSame([50001], $actual);
    }
}
