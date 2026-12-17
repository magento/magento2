<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CatalogSearch\Test\Unit\Model\Search;

use Magento\CatalogSearch\Model\ResourceModel\Advanced\Collection;
use Magento\CatalogSearch\Model\ResourceModel\Advanced\CollectionFactory;
use Magento\CatalogSearch\Model\Search\ItemCollectionProvider;
use Magento\Framework\Search\EngineResolverInterface;
use PHPUnit\Framework\TestCase;

class ItemCollectionProviderTest extends TestCase
{
    public function testGetCollectionUsesFactoryOfCurrentEngine(): void
    {
        $engineCollection = $this->createMock(Collection::class);
        $defaultCollection = $this->createMock(Collection::class);

        $engineFactory = $this->createPartialMock(CollectionFactory::class, ['create']);
        $engineFactory->expects($this->once())->method('create')->willReturn($engineCollection);

        $defaultFactory = $this->createPartialMock(CollectionFactory::class, ['create']);
        $defaultFactory->expects($this->never())->method('create')->willReturn($defaultCollection);

        $engineResolver = $this->createMock(EngineResolverInterface::class);
        $engineResolver->method('getCurrentSearchEngine')->willReturn('opensearch');

        $provider = new ItemCollectionProvider(
            $engineResolver,
            [
                'opensearch' => $engineFactory,
                'default' => $defaultFactory,
            ]
        );

        $this->assertSame($engineCollection, $provider->getCollection());
    }

    public function testGetCollectionFallsBackToDefaultFactoryForUnknownEngine(): void
    {
        $defaultCollection = $this->createMock(Collection::class);

        $defaultFactory = $this->createPartialMock(CollectionFactory::class, ['create']);
        $defaultFactory->expects($this->once())->method('create')->willReturn($defaultCollection);

        $engineResolver = $this->createMock(EngineResolverInterface::class);
        $engineResolver->method('getCurrentSearchEngine')->willReturn('custom');

        $provider = new ItemCollectionProvider(
            $engineResolver,
            ['default' => $defaultFactory]
        );

        $this->assertSame($defaultCollection, $provider->getCollection());
    }
}
