<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Sales\Test\Unit\Helper;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Sales\Helper\SalesEntityCommentValidator;
use Magento\Sales\Model\Order\Status\History;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class OrderHistoryCommentValidatorTest extends TestCase
{
    #[DataProvider('authors')]
    public function testAuthorPolicy(
        ?int $authorId,
        int $authorType,
        ?int $currentId,
        int $currentType,
        bool $allowed
    ): void {
        $context = $this->createStub(UserContextInterface::class);
        $context->method('getUserId')->willReturn($currentId);
        $context->method('getUserType')->willReturn($currentType);
        $helper = (new \ReflectionClass(SalesEntityCommentValidator::class))->newInstanceWithoutConstructor();
        (new \ReflectionProperty(SalesEntityCommentValidator::class, 'userContext'))->setValue($helper, $context);
        $history = (new \ReflectionClass(History::class))->newInstanceWithoutConstructor();
        $history->setId(10)->setData('user_id', $authorId)->setData('user_type', $authorType);
        self::assertSame($allowed, $helper->isEditCommentAllowed($history));
    }

    public static function authors(): array
    {
        return [
            'own admin' => [7, 2, 7, 2, true],
            'another admin' => [7, 2, 8, 2, false],
            'same ID different actor type' => [7, 1, 7, 2, false],
            'unknown historical author' => [null, 0, null, 0, false],
            'missing deleted admin' => [null, 2, 7, 2, false]
        ];
    }
}
