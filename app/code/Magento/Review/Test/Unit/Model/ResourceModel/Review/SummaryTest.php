<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Review\Test\Unit\Model\ResourceModel\Review;

use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\Model\ResourceModel\Db\Context;
use Magento\Review\Model\ResourceModel\Review\Summary;
use PHPUnit\Framework\TestCase;

class SummaryTest extends TestCase
{
    public function testAppendSummaryFieldsUsesIfNullHelper(): void
    {
        $subSelect = $this->createMock(Select::class);
        $subSelect->method('from')->willReturnSelf();
        $subSelect->method('where')->willReturnSelf();

        $productSelect = $this->createMock(Select::class);
        $productSelect->expects($this->once())
            ->method('joinLeft')
            ->with(
                ['review_summary' => 'review_entity_summary'],
                $this->anything(),
                [
                    'reviews_count' => 'IFNULL(review_summary.reviews_count, 0)',
                    'rating_summary' => 'IFNULL(review_summary.rating_summary, 0)',
                ]
            )
            ->willReturnSelf();

        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($subSelect);
        $connection->expects($this->exactly(2))
            ->method('getIfNullSql')
            ->willReturnCallback(
                static fn ($expression, $value) => 'IFNULL(' . $expression . ', ' . $value . ')'
            );

        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        $context = $this->createMock(Context::class);
        $context->method('getResources')->willReturn($resource);

        $collection = $this->createMock(Collection::class);
        $collection->method('isLoaded')->willReturn(false);
        $collection->method('getSelect')->willReturn($productSelect);

        $summary = new Summary($context);
        $summary->appendSummaryFieldsToCollection($collection, 1, 'product');
    }
}
