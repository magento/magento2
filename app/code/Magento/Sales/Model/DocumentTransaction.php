<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Sales\Model;

use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Adapter\DeadlockException;
use Magento\Framework\DB\Adapter\LockWaitException;
use Magento\Framework\DB\TransactionCallback;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Model\CallbackPool;
use Magento\Framework\Phrase;
use Psr\Log\LoggerInterface;

/**
 * Lifecycle of a document operation, including fresh state and non-transactional side effects.
 */
class DocumentTransaction extends TransactionCallback
{
    /**
     * @var bool
     */
    private bool $nested;

    /**
     * @var bool
     */
    private bool $invoked = false;

    /**
     * @param AdapterInterface $connection
     * @param callable $callback
     * @param array $entities Repository/ID pairs affected by the operation.
     */
    public function __construct(
        private readonly AdapterInterface $connection,
        callable $callback,
        private readonly array $entities
    ) {
        parent::__construct($callback);
        $this->nested = $connection->getTransactionLevel() > 0;
        foreach ($entities as [$repository]) {
            if (!$repository instanceof EntityCacheInterface) {
                // A replacement repository must support fresh state before it can participate in retries.
                $this->disableRetry();
            }
        }
    }

    /**
     * Preserve caller-owned objects initially and rebuild failed state on retries.
     *
     * @param mixed $args
     * @return mixed
     */
    public function __invoke(...$args)
    {
        if ($this->invoked) {
            $this->clean();
        }
        $this->invoked = true;
        array_unshift($args, $this);
        return parent::__invoke(...$args);
    }

    /**
     * Execute and translate only terminal retryable failures at the owned transaction boundary.
     *
     * @param OrderMutexInterface $mutex
     * @param int $orderId
     * @param array $args
     * @param LoggerInterface $logger
     * @param string $exceptionClass
     * @param Phrase $message
     * @return mixed
     * @throws LocalizedException
     * @SuppressWarnings(PHPMD.ExcessiveParameterList)
     */
    public function execute(
        OrderMutexInterface $mutex,
        int $orderId,
        array $args,
        LoggerInterface $logger,
        string $exceptionClass,
        Phrase $message
    ) {
        $completed = false;
        try {
            $result = $mutex->execute($orderId, $this, $args);
            $completed = true;
            return $result;
        } catch (DeadlockException|LockWaitException $exception) {
            if ($this->nested && $this->canRetry()) {
                // Only the owner of the outer transaction may recover it.
                throw $exception;
            }
            $logger->critical($exception);
            throw new $exceptionClass($message, $exception);
        } finally {
            if (!$completed) {
                $this->clean();
            }
        }
    }

    /**
     * Online gateways do not provide a universal replay/idempotency contract.
     *
     * @return void
     */
    public function beforeOnlinePayment(): void
    {
        $this->disableRetry();
    }

    /**
     * Notify only after the owning transaction has committed.
     *
     * @param callable $callback
     * @return void
     */
    public function notify(callable $callback): void
    {
        if ($this->connection->getTransactionLevel() > 0) {
            // phpstan:ignore phpStaticMethodCalls (The framework commit callback pool exposes only a static API.)
            CallbackPool::attach(spl_object_hash($this->connection), $callback);
        } else {
            $callback();
        }
    }

    /**
     * Discard failed objects, including repository entries written before rollback.
     *
     * @return void
     */
    private function clean(): void
    {
        foreach ($this->entities as [$repository, $id]) {
            if ($repository instanceof EntityCacheInterface) {
                $repository->removeFromRegistry((int) $id);
            }
        }
    }
}
