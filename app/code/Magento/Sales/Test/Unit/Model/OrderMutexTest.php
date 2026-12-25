<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Sales\Test\Unit\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Adapter\DeadlockException;
use Magento\Framework\DB\Adapter\LockWaitException;
use Magento\Framework\DB\DeadlockRecoveryExecutor;
use Magento\Framework\DB\Select;
use Magento\Sales\Model\OrderMutex;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class OrderMutexTest extends TestCase
{
    /**
     * @var ResourceConnection|MockObject
     */
    private $resourceConnection;

    /**
     * @var AdapterInterface|MockObject
     */
    private $adapterInterface;

    /**
     * @var DeadlockRecoveryExecutor|MockObject
     */
    private $deadlockRecovery;

    /**
     * @var OrderMutex
     */
    private $orderMutex;

    protected function setUp(): void
    {
        parent::setUp();
        $this->resourceConnection = $this->createMock(ResourceConnection::class);
        $this->adapterInterface = $this->createMock(AdapterInterface::class);
        $this->deadlockRecovery = $this->createMock(DeadlockRecoveryExecutor::class);

        $this->orderMutex = new OrderMutex(
            $this->resourceConnection,
            $this->deadlockRecovery
        );
    }

    public function testExecute()
    {
        $orderId = 1;
        $this->resourceConnection->expects($this->once())->method('getConnection')->with('sales')
            ->willReturn($this->adapterInterface);
        $this->deadlockRecovery->expects($this->once())->method('execute')->willReturn('success');
        $result = $this->orderMutex->execute($orderId, fn () => '1');

        $this->assertEquals('success', $result);
    }

    /**
     * @param string $exceptionClass
     */
    #[DataProvider('retryableExceptions')]
    public function testNestedTransactionIsNotIndependentlyReplayed(string $exceptionClass): void
    {
        $fault = new $exceptionClass('outer transaction conflict');
        $select = $this->createMock(Select::class);
        $select->method('from')->willReturnSelf();
        $select->method('where')->willReturnSelf();
        $select->method('forUpdate')->willReturnSelf();
        $this->resourceConnection->method('getConnection')->willReturn($this->adapterInterface);
        $this->resourceConnection->method('getTableName')->willReturnArgument(0);
        $this->adapterInterface->method('getTransactionLevel')->willReturn(1);
        $this->adapterInterface->method('select')->willReturn($select);
        $this->adapterInterface->expects($this->once())->method('query');
        $this->adapterInterface->expects($this->never())->method('beginTransaction');
        $this->adapterInterface->expects($this->never())->method('commit');
        $this->adapterInterface->expects($this->never())->method('rollBack');
        $this->deadlockRecovery->expects($this->never())->method('execute');
        try {
            $this->orderMutex->execute(1, static fn () => throw $fault);
            self::fail('The outer transaction owner must receive the original exception.');
        } catch (DeadlockException|LockWaitException $exception) {
            self::assertSame($fault, $exception);
        }
    }

    /**
     * @return array
     */
    public static function retryableExceptions(): array
    {
        return [[DeadlockException::class], [LockWaitException::class]];
    }
}
