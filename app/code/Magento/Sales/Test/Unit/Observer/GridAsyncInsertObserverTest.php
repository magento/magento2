<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Sales\Test\Unit\Observer;

use Magento\Framework\App\Config\Value;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;
use Magento\Sales\Model\GridAsyncInsert;
use Magento\Sales\Observer\GridAsyncInsertObserver;
use PHPUnit\Framework\TestCase;

class GridAsyncInsertObserverTest extends TestCase
{
    public function testSyncWaitsUntilTheSettingIsCommitted(): void
    {
        $asyncInsert = $this->createMock(GridAsyncInsert::class);
        $asyncInsert->expects($this->never())->method('asyncInsertAll');
        $resource = $this->createResource(1);
        $resource->expects($this->once())->method('addCommitCallback')->with([$asyncInsert, 'asyncInsertAll']);

        $this->execute($asyncInsert, $resource);
    }

    public function testSyncRunsDirectlyWithoutTransaction(): void
    {
        $asyncInsert = $this->createMock(GridAsyncInsert::class);
        $asyncInsert->expects($this->once())->method('asyncInsertAll');
        $resource = $this->createResource(0);
        $resource->expects($this->never())->method('addCommitCallback');

        $this->execute($asyncInsert, $resource);
    }

    private function createResource(int $transactionLevel): AbstractDb
    {
        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('getTransactionLevel')->willReturn($transactionLevel);
        $resource = $this->createMock(AbstractDb::class);
        $resource->method('getConnection')->willReturn($connection);

        return $resource;
    }

    private function execute(GridAsyncInsert $asyncInsert, AbstractDb $resource): void
    {
        $value = $this->createStub(Value::class);
        $value->method('getResource')->willReturn($resource);

        (new GridAsyncInsertObserver($asyncInsert))->execute(
            new Observer(['event' => new Event(['data_object' => $value])])
        );
    }
}
