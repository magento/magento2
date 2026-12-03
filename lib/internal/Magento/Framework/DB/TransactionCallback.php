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
     * Callbacks currently executing, outermost first.
     *
     * @var TransactionCallback[]
     */
    private static array $running = [];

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
        self::$running[] = $this;
        try {
            return ($this->callback)(...$args);
        } finally {
            array_pop(self::$running);
        }
    }

    /**
     * Prevent replay after starting a non-idempotent operation.
     *
     * Replaying any enclosing transaction would repeat this one, so the veto applies to all of them.
     *
     * @return void
     */
    public function disableRetry(): void
    {
        $this->retryEnabled = false;
        self::preventReplay();
    }

    /**
     * Prevent replay of every running transaction, e.g. before calling an external service.
     *
     * @return void
     */
    public static function preventReplay(): void
    {
        foreach (self::$running as $callback) {
            $callback->retryEnabled = false;
        }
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
