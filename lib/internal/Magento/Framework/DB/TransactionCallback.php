<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\DB;

/**
 * Transaction callback with a retry veto for non-transactional side effects.
 */
class TransactionCallback
{
    /**
     * @var \Closure
     */
    private \Closure $callback;

    /**
     * @var \Closure|null
     */
    private ?\Closure $retryAllowed;

    /**
     * @var bool
     */
    private bool $retryEnabled = true;

    /**
     * @param callable $callback
     * @param callable|null $retryAllowed
     */
    public function __construct(callable $callback, ?callable $retryAllowed = null)
    {
        $this->callback = \Closure::fromCallable($callback);
        $this->retryAllowed = $retryAllowed === null ? null : \Closure::fromCallable($retryAllowed);
    }

    /**
     * Execute the transaction body.
     *
     * @param mixed $args
     * @return mixed
     */
    public function __invoke(...$args)
    {
        return ($this->callback)(...$args);
    }

    /**
     * Prevent replay after starting a non-idempotent operation.
     *
     * @return void
     */
    public function disableRetry(): void
    {
        $this->retryEnabled = false;
    }

    /**
     * Whether the entire transaction can still be replayed.
     *
     * @return bool
     */
    public function canRetry(): bool
    {
        return $this->retryEnabled && ($this->retryAllowed === null || ($this->retryAllowed)());
    }
}
