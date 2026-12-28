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
use PHPUnit\Framework\TestCase;

class UpdatedAtListProviderTest extends TestCase
{
    private const CUTOFF = '2026-01-01 12:00:00';

    private const FLAG = 'sales_grid_async_timestamp_entity_id_sales_order_grid';

    public function testGetIdsWithCutoffKeepsPositionUntilRangeHasNoMismatches(): void
    {
        $flagManager = $this->createMock(FlagManager::class);
        $flagManager->expects($this->never())->method('saveFlag');
        $provider = $this->createProvider($flagManager, [['1', '2'], ['2', '3'], [], ['3']]);

        self::assertSame(['1', '2', '3'], $this->getIds($provider));
        self::assertSame(['3'], $this->getIds($provider));
    }

    public function testGetIdsWithCutoffCompletesOneRangePerCutoff(): void
    {
        $flagManager = $this->createMock(FlagManager::class);
        $flagManager->expects($this->once())->method('saveFlag')->with(self::FLAG, 10000);
        $provider = $this->createProvider($flagManager, [['1'], [], [], ['2'], ['3']]);

        self::assertSame(['1'], $this->getIds($provider));
        self::assertSame([], $this->getIds($provider), 'Only the latest updates are checked again.');
        self::assertSame(['2', '3'], $this->getIds($provider, '2026-01-01 12:01:00'));
    }

    public function testGetIdsWithCutoffStartsOverOnceTheLastRangeHasNoMismatches(): void
    {
        $flagManager = $this->createMock(FlagManager::class);
        $flagManager->method('getFlagData')->willReturn(20000);
        $flagManager->expects($this->once())->method('saveFlag')->with(self::FLAG, 0);

        self::assertSame([], $this->getIds($this->createProvider($flagManager, [[], []])));
    }

    public function testGetIdsWithCutoffSkipsRangeIfLatestUpdatesCoverTheTable(): void
    {
        $flagManager = $this->createMock(FlagManager::class);
        $flagManager->expects($this->never())->method('saveFlag');

        self::assertSame(['1'], $this->getIds($this->createProvider($flagManager, [['1']], 10000)));
    }

    private function getIds(UpdatedAtListProvider $provider, string $cutoff = self::CUTOFF): array
    {
        return $provider->getIdsWithCutoff('sales_order', 'sales_order_grid', $cutoff);
    }

    /**
     * Creates a provider whose queries for mismatches return the given results in turn.
     */
    private function createProvider(
        FlagManager $flagManager,
        array $results,
        int $maxEntityId = 25000
    ): UpdatedAtListProvider {
        $select = $this->createStub(Select::class);
        foreach (['from', 'joinInner', 'where', 'order', 'limit'] as $method) {
            $select->method($method)->willReturnSelf();
        }
        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('fetchOne')->willReturn($maxEntityId);
        $connection->expects($this->exactly(count($results)))
            ->method('fetchAll')
            ->willReturnOnConsecutiveCalls(...$results);
        $resourceConnection = $this->createStub(ResourceConnection::class);
        $resourceConnection->method('getConnection')->willReturn($connection);
        $resourceConnection->method('getTableName')->willReturnArgument(0);

        return new UpdatedAtListProvider($resourceConnection, $flagManager);
    }
}
