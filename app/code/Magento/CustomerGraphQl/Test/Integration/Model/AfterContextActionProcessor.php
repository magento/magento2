<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CustomerGraphQl\Test\Integration\Model;

use Magento\GraphQl\Model\Query\ContextParametersInterface;
use Magento\GraphQl\Model\Query\ContextParametersProcessorInterface;

/**
 * Test-only context parameters processor that runs a one-shot callback once the rest of the context is built
 *
 * Registered after the user info processor, it injects the action of a concurrent request at the window between
 * the GraphQL context build and the resolver execution. It does not change the context parameters.
 */
class AfterContextActionProcessor implements ContextParametersProcessorInterface
{
    /**
     * @var callable|null
     */
    private static $callback;

    /**
     * Arm (or disarm with null) the callback to run during the next context build
     *
     * @param callable|null $callback
     * @return void
     */
    public static function arm(?callable $callback): void
    {
        self::$callback = $callback;
    }

    /**
     * Whether the callback is still waiting to run
     *
     * @return bool
     */
    public static function isArmed(): bool
    {
        return self::$callback !== null;
    }

    /**
     * @inheritDoc
     */
    public function execute(ContextParametersInterface $contextParameters): ContextParametersInterface
    {
        $callback = self::$callback;
        if ($callback !== null) {
            self::$callback = null;
            $callback();
        }
        return $contextParameters;
    }
}
