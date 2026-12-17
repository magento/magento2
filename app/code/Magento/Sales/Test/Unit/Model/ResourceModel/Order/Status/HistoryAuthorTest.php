<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Sales\Test\Unit\Model\ResourceModel\Order\Status;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Sales\Model\Order\Status\History as StatusHistory;
use Magento\Sales\Model\Order\Status\History\Validator;
use Magento\Sales\Model\ResourceModel\Order\Status\History;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class HistoryAuthorTest extends TestCase
{
    #[DataProvider('newHistoryContexts')]
    public function testNewHistoryUsesActualContextInsteadOfInput(?int $userId, ?int $userType): void
    {
        $history = $this->history();
        $history->setData('user_id', 99)->setData('user_type', 99);
        $this->beforeSave($history, $userId, $userType);
        self::assertSame($userId, $history->getData('user_id'));
        self::assertSame($userType ?? 0, $history->getData('user_type'));
    }

    public static function newHistoryContexts(): array
    {
        return ['integration actor' => [7, 1], 'automatic without actor' => [null, null]];
    }

    public function testExistingHistoryKeepsAuthorAndProtectedValues(): void
    {
        $history = $this->history();
        $history->setId(10)->setData('user_id', 3)->setData('user_type', 2);
        $before = $history->getData();
        $this->beforeSave($history);
        self::assertSame($before, $history->getData());
    }

    private function history(): StatusHistory
    {
        $history = (new \ReflectionClass(StatusHistory::class))->newInstanceWithoutConstructor();
        return $history->setData([
            'parent_id' => 2, 'comment' => 'Note', 'created_at' => '2026-01-01 00:00:00',
            'status' => 'pending', 'is_visible_on_front' => 1, 'is_customer_notified' => 1
        ]);
    }

    private function beforeSave(StatusHistory $history, ?int $userId = 7, ?int $userType = 1): void
    {
        $context = $this->createStub(UserContextInterface::class);
        $context->method('getUserId')->willReturn($userId);
        $context->method('getUserType')->willReturn($userType);
        $resource = (new \ReflectionClass(History::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(History::class, 'userContext'))->setValue($resource, $context);
        (new \ReflectionProperty(History::class, 'validator'))->setValue($resource, new Validator());
        (new \ReflectionMethod(History::class, '_beforeSave'))->invoke($resource, $history);
    }
}
