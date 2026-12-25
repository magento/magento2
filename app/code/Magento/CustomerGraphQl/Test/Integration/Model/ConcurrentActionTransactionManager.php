<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CustomerGraphQl\Test\Integration\Model;

use Magento\Framework\DB\Adapter\AdapterInterface as Connection;
use Magento\Framework\Model\ResourceModel\Db\TransactionManager;
use Magento\Framework\Model\ResourceModel\Db\TransactionManagerInterface;

/**
 * Test-only transaction manager decorator that runs a one-shot callback right before the next commit
 *
 * Used to inject the action of a concurrent request at the window between a model's pre-commit lifecycle
 * steps (e.g. cache invalidation in afterDelete) and the actual commit. All real behavior is delegated.
 */
class ConcurrentActionTransactionManager implements TransactionManagerInterface
{
    /**
     * @var callable|null
     */
    private static $callback;

    /**
     * @param TransactionManager $delegate
     */
    public function __construct(private readonly TransactionManager $delegate)
    {
    }

    /**
     * Arm (or disarm with null) the one-shot callback
     *
     * @param callable|null $callback
     * @return void
     */
    public static function arm(?callable $callback): void
    {
        self::$callback = $callback;
    }

    /**
     * Whether a callback is still waiting to be run
     *
     * @return bool
     */
    public static function isArmed(): bool
    {
        return self::$callback !== null;
    }

    /**
     * @inheritdoc
     */
    public function start(Connection $connection)
    {
        return $this->delegate->start($connection);
    }

    /**
     * @inheritdoc
     */
    public function commit()
    {
        if (self::$callback !== null) {
            $callback = self::$callback;
            self::$callback = null;
            $callback();
        }
        return $this->delegate->commit();
    }

    /**
     * @inheritdoc
     */
    public function rollBack()
    {
        return $this->delegate->rollBack();
    }
}
