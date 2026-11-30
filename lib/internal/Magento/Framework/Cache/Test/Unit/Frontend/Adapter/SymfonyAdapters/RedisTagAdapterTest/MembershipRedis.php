<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Cache\Test\Unit\Frontend\Adapter\SymfonyAdapters\RedisTagAdapterTest;

use Magento\Framework\Cache\Frontend\Adapter\OptimizedPredisClient;
use stdClass;

/**
 * Redis stub whose SMISMEMBER answers membership without returning the large set.
 */
class MembershipRedis extends OptimizedPredisClient
{
    /**
     * @var object
     */
    public object $pipe;

    /**
     * @var stdClass
     */
    public stdClass $st;

    /**
     * @var string[]
     */
    public array $smallMembers;

    /**
     * @var array<string, true>
     */
    public array $present;

    /**
     * @var array<string, array<string, true>>
     */
    public array $presentByKey;

    /**
     * Predis requires this signature. The stub ignores the arguments.
     *
     * @param mixed ...$arguments
     * @return object
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function pipeline(...$arguments)
    {
        return $this->pipe;
    }

    /**
     * @param string $commandID
     * @param array $arguments
     * @return array|null
     */
    public function __call($commandID, $arguments)
    {
        $lower = strtolower((string)$commandID);

        if ($lower === 'sinter') {
            $this->st->sinterCalled = true;
            return [];
        }

        if ($lower === 'smembers') {
            $key = (string)($arguments[0] ?? '');
            $this->st->sMembersKeys[] = $key;
            return $key === 'cache:tags:tagA' ? $this->smallMembers : [];
        }

        if ($lower === 'smismember') {
            $key = (string)($arguments[0] ?? '');
            $members = array_slice($arguments, 1);
            $allowed = $this->presentByKey[$key] ?? $this->present;
            $flags = [];
            foreach ($members as $member) {
                $flags[] = isset($allowed[$member]) ? 1 : 0;
            }
            return $flags;
        }

        return null;
    }
}
