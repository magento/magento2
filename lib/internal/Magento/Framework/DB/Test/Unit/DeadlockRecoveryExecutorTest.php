<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\DB\Test\Unit;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Adapter\DeadlockException;
use Magento\Framework\DB\Adapter\LockWaitException;
use Magento\Framework\DB\DeadlockRecoveryExecutor;
use Magento\Framework\DB\TransactionCallback;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DeadlockRecoveryExecutorTest extends TestCase
{
    private const ATTEMPTS = 5;

    /**
     * @var AdapterInterface|MockObject
     */
    private $adapterInterface;

    /**
     * @var DeadlockRecoveryExecutor
     */
    private $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->adapterInterface = $this->createMock(AdapterInterface::class);

        $this->subject = new DeadlockRecoveryExecutor(self::ATTEMPTS, 0);
    }

    /**
     * Test database operation executes at the first attempt.
     */
    public function testExecuteDeadlock()
    {
        $data = 'success';
        $this->adapterInterface->expects($this->once())
            ->method('beginTransaction')
            ->willReturnSelf();
        $this->adapterInterface->expects($this->once())
            ->method('commit')
            ->willReturnSelf();

        $result = $this->subject->execute($this->adapterInterface, fn () => $data, []);
        $this->assertEquals($data, $result);
    }

    /**
     * Test database operation encounters deadlock, and recovers.
     */
    public function testExecuteDeadlockRecovered()
    {
        $data = 'success';
        $attempts = 0;
        $recoveryAt = 2;
        $callback = function () use (&$attempts, $data, $recoveryAt) {
            $attempts++;
            if ($attempts >= $recoveryAt) {
                return $data;
            }
            throw new DeadlockException();
        };

        $this->adapterInterface->expects($this->exactly($recoveryAt))
            ->method('beginTransaction')
            ->willReturnSelf();
        $this->adapterInterface->expects($this->exactly($recoveryAt-1))
            ->method('rollback')
            ->willReturnSelf();
        $this->adapterInterface->expects($this->once())
            ->method('commit');

        $result = $this->subject->execute($this->adapterInterface, $callback, []);
        $this->assertEquals($data, $result);
    }

    /**
     * Test database operation encounters unrecovered deadlock.
     */
    public function testExecuteDeadlockExhausted()
    {
        $this->expectException(DeadlockException::class);
        $this->adapterInterface->expects($this->exactly(self::ATTEMPTS))
            ->method('beginTransaction')
            ->willReturnSelf();
        $this->adapterInterface->expects($this->exactly(self::ATTEMPTS))
            ->method('rollback')
            ->willReturnSelf();
        $this->adapterInterface->expects($this->never())
            ->method('commit');

        $this->subject->execute($this->adapterInterface, fn () => throw new DeadlockException(), []);
    }

    /**
     * Test LogicException thrown when no attempts performed.
     */
    public function testExecuteDeadlockNotAttempted()
    {
        $this->expectException(\LogicException::class);
        $subject = new DeadlockRecoveryExecutor(0, 0);
        $subject->execute($this->adapterInterface, fn () => 'success', []);
    }

    /**
     * A retry veto must also apply to errors raised by the final commit.
     *
     * @param string $exceptionClass
     */
    #[DataProvider('retryableExceptions')]
    public function testDoesNotReplayCommitAfterNonTransactionalSideEffect(string $exceptionClass): void
    {
        $fault = new $exceptionClass('commit conflict');
        $calls = 0;
        $transaction = new TransactionCallback(static function () use (&$calls) {
            $calls++;
            return 'done';
        });
        $transaction->disableRetry();
        $this->adapterInterface->expects($this->once())->method('beginTransaction');
        $this->adapterInterface->expects($this->once())->method('commit')->willThrowException($fault);
        $this->adapterInterface->expects($this->once())->method('rollBack');
        try {
            $this->subject->execute($this->adapterInterface, $transaction, []);
            self::fail('Commit failure must be surfaced without replay.');
        } catch (DeadlockException|LockWaitException $exception) {
            self::assertSame($fault, $exception);
        }
        self::assertSame(1, $calls);
    }

    /**
     * @return array
     */
    public static function retryableExceptions(): array
    {
        return [[DeadlockException::class], [LockWaitException::class]];
    }

    /**
     * A side effect anywhere inside the transaction must prevent replay of the whole transaction.
     *
     * @param callable $sideEffect
     */
    #[DataProvider('nestedSideEffects')]
    public function testDoesNotReplayTransactionAfterNestedSideEffect(callable $sideEffect): void
    {
        $fault = new DeadlockException('conflict after nested side effect');
        $calls = 0;
        $this->adapterInterface->expects($this->once())->method('beginTransaction');
        $this->adapterInterface->expects($this->once())->method('rollBack');
        try {
            $this->subject->execute(
                $this->adapterInterface,
                static function () use ($sideEffect, $fault, &$calls) {
                    $calls++;
                    $sideEffect();
                    throw $fault;
                },
                []
            );
            self::fail('The transaction must not be replayed.');
        } catch (DeadlockException $exception) {
            self::assertSame($fault, $exception);
        }
        self::assertSame(1, $calls);
    }

    /**
     * @return array
     */
    public static function nestedSideEffects(): array
    {
        return [
            'nested transaction veto' => [
                static fn () => (new TransactionCallback(static fn () => null))->disableRetry()
            ],
            'external service call' => [static fn () => TransactionCallback::preventReplay()],
        ];
    }
}
