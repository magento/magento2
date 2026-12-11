<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Api\Test\Unit\Search;

use Magento\Framework\Api\ObjectFactory;
use Magento\Framework\Api\Search\FilterGroupBuilder;
use Magento\Framework\Api\Search\SearchCriteria;
use Magento\Framework\Api\Search\SearchCriteriaBuilder;
use Magento\Framework\Api\SortOrder;
use Magento\Framework\Api\SortOrderBuilder;
use PHPUnit\Framework\TestCase;

class SearchCriteriaBuilderTest extends TestCase
{
    /**
     * @var ObjectFactory
     */
    private $objectFactory;

    /**
     * @var FilterGroupBuilder
     */
    private $filterGroupBuilder;

    /**
     * @var SortOrderBuilder
     */
    private $sortOrderBuilder;

    /**
     * @var SearchCriteriaBuilder
     */
    private $builder;

    protected function setUp(): void
    {
        $this->objectFactory = $this->createStub(ObjectFactory::class);
        $this->objectFactory->method('create')->willReturnCallback(
            fn ($type, $args) => new $type($args['data'])
        );

        $this->filterGroupBuilder = $this->createStub(FilterGroupBuilder::class);

        $this->sortOrderBuilder = $this->createMock(SortOrderBuilder::class);
        $this->sortOrderBuilder->method('setField')->willReturnSelf();
        $this->sortOrderBuilder->method('setDirection')->willReturnSelf();

        $this->builder = new SearchCriteriaBuilder(
            $this->objectFactory,
            $this->filterGroupBuilder,
            $this->sortOrderBuilder
        );
    }

    public function testCreateWithoutSortOrderHasNoSortOrders(): void
    {
        $this->sortOrderBuilder->expects($this->never())->method('create');

        $this->assertSame([], $this->builder->create()->getSortOrders());
    }

    public function testCreateWithSortOrderUsesIt(): void
    {
        $sortOrder = $this->createStub(SortOrder::class);

        $this->sortOrderBuilder->expects($this->once())->method('setDirection')->with('DESC')->willReturnSelf();
        $this->sortOrderBuilder->expects($this->once())->method('setField')->with('relevance')->willReturnSelf();
        $this->sortOrderBuilder->expects($this->once())->method('create')->willReturn($sortOrder);

        $this->builder->addSortOrder('relevance', 'DESC');

        $this->assertSame([$sortOrder], $this->builder->create()->getSortOrders());
    }

    public function testSortOrderIsNotReusedOnNextCreate(): void
    {
        $this->sortOrderBuilder->expects($this->once())->method('create')->willReturn(
            $this->createStub(SortOrder::class)
        );

        $this->builder->addSortOrder('relevance', 'DESC');
        $this->builder->create();

        $this->assertSame([], $this->builder->create()->getSortOrders());
    }
}
