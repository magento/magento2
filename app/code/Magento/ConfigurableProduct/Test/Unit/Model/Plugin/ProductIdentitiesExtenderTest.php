<?php
/**
 * Copyright 2018 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\ConfigurableProduct\Test\Unit\Model\Plugin;

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Type;
use Magento\Catalog\Model\ResourceModel\Product\Website\Link as ProductWebsiteLink;
use Magento\ConfigurableProduct\Model\Plugin\ProductIdentitiesExtender;
use Magento\ConfigurableProduct\Model\Product\Type\Configurable;
use Magento\Store\Model\Store;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

/**
 * Unit test for Magento\ConfigurableProduct\Model\Plugin\ProductIdentitiesExtender class.
 */
class ProductIdentitiesExtenderTest extends TestCase
{
    /**
     * @var MockObject|Configurable
     */
    private $configurableTypeMock;

    /**
     * @var MockObject|ProductRepositoryInterface
     */
    private $productRepositoryMock;

    /**
     * @var ProductWebsiteLink|MockObject
     */
    private $productWebsiteLinkMock;

    /**
     * @var ProductIdentitiesExtender
     */
    private $plugin;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->configurableTypeMock = $this->createMock(Configurable::class);
        $this->productRepositoryMock = $this->createMock(ProductRepositoryInterface::class);
        $this->productWebsiteLinkMock = $this->createMock(ProductWebsiteLink::class);

        $this->plugin = new ProductIdentitiesExtender(
            $this->configurableTypeMock,
            $this->productRepositoryMock,
            $this->productWebsiteLinkMock
        );
    }

    /**
     * Verify the parent cache tag is added without loading the parent, and parent ids are cached
     *
     * @return void
     */
    public function testAfterGetIdentities()
    {
        $productId = 1;
        $productIdentity = 'cat_p_1';
        $productMock = $this->createMock(Product::class);
        $parentProductId = 2;

        $productMock->expects($this->exactly(2))
            ->method('getId')
            ->willReturn($productId);
        $productMock->expects($this->exactly(2))
            ->method('getTypeId')
            ->willReturn(Type::TYPE_SIMPLE);
        $storeMock = $this->createMock(Store::class);
        $productMock->expects($this->atLeastOnce())
            ->method('getStore')
            ->willReturn($storeMock);
        $storeMock->expects($this->atLeastOnce())
            ->method('getId')
            ->willReturn(Store::DEFAULT_STORE_ID);
        $this->configurableTypeMock->expects($this->once())
            ->method('getParentIdsByChild')
            ->with($productId)
            ->willReturn([$parentProductId]);
        $this->productWebsiteLinkMock->expects($this->never())
            ->method('getWebsiteIdsByProductId');
        $this->productRepositoryMock->expects($this->never())
            ->method('getById');

        $expected = [$productIdentity, Product::CACHE_TAG . '_' . $parentProductId];
        $this->assertEquals($expected, $this->plugin->afterGetIdentities($productMock, [$productIdentity]));
        $this->assertEquals($expected, $this->plugin->afterGetIdentities($productMock, [$productIdentity]));
    }

    /**
     * Verify the parent cache tag is added when the parent is in the store's website
     *
     * The website lookup of a parent runs once for all of its children.
     *
     * @return void
     */
    public function testAfterGetIdentitiesWhenWebsitesMatched()
    {
        $websiteId = 1;
        $parentProductId = 2;
        $storeMock = $this->createMock(Store::class);
        $storeMock->expects($this->atLeastOnce())
            ->method('getId')
            ->willReturn(1);
        $storeMock->expects($this->atLeastOnce())
            ->method('getWebsiteId')
            ->willReturn($websiteId);
        $firstChild = $this->createChildMock(11, $storeMock);
        $secondChild = $this->createChildMock(12, $storeMock);
        $this->configurableTypeMock->expects($this->exactly(2))
            ->method('getParentIdsByChild')
            ->willReturn([$parentProductId]);
        $this->productWebsiteLinkMock->expects($this->once())
            ->method('getWebsiteIdsByProductId')
            ->with($parentProductId)
            ->willReturn([$websiteId]);
        $this->productRepositoryMock->expects($this->never())
            ->method('getById');

        $this->assertEquals(
            ['cat_p_11', Product::CACHE_TAG . '_' . $parentProductId],
            $this->plugin->afterGetIdentities($firstChild, ['cat_p_11'])
        );
        $this->assertEquals(
            ['cat_p_12', Product::CACHE_TAG . '_' . $parentProductId],
            $this->plugin->afterGetIdentities($secondChild, ['cat_p_12'])
        );
    }

    /**
     * Verify no parent cache tag is added when the parent is not in the store's website
     *
     * @return void
     */
    public function testAfterGetIdentitiesWhenWebsitesNotMatched()
    {
        $productId = 1;
        $productIdentity = 'cat_p_1';
        $parentProductId = 2;
        $storeMock = $this->createMock(Store::class);
        $storeMock->expects($this->atLeastOnce())
            ->method('getId')
            ->willReturn(1);
        $storeMock->expects($this->atLeastOnce())
            ->method('getWebsiteId')
            ->willReturn(1);
        $productMock = $this->createChildMock($productId, $storeMock);
        $this->configurableTypeMock->expects($this->once())
            ->method('getParentIdsByChild')
            ->with($productId)
            ->willReturn([$parentProductId]);
        $this->productWebsiteLinkMock->expects($this->once())
            ->method('getWebsiteIdsByProductId')
            ->with($parentProductId)
            ->willReturn([2]);
        $this->productRepositoryMock->expects($this->never())
            ->method('getById');

        $productIdentities = $this->plugin->afterGetIdentities($productMock, [$productIdentity]);
        $this->assertEquals([$productIdentity], $productIdentities);
    }

    /**
     * Verify products other than simple products are left alone
     *
     * @return void
     */
    public function testAfterGetIdentitiesSkipsNonSimpleProducts()
    {
        $productMock = $this->createMock(Product::class);
        $productMock->expects($this->once())
            ->method('getTypeId')
            ->willReturn(Configurable::TYPE_CODE);
        $this->configurableTypeMock->expects($this->never())
            ->method('getParentIdsByChild');
        $this->productWebsiteLinkMock->expects($this->never())
            ->method('getWebsiteIdsByProductId');
        $this->productRepositoryMock->expects($this->never())
            ->method('getById');

        $this->assertEquals(['cat_p_5'], $this->plugin->afterGetIdentities($productMock, ['cat_p_5']));
    }

    /**
     * Create a simple child product stub in the given store
     *
     * @param int $productId
     * @param Store|MockObject $storeMock
     * @return Product|Stub
     */
    private function createChildMock(int $productId, $storeMock)
    {
        $productMock = $this->createStub(Product::class);
        $productMock->method('getId')->willReturn($productId);
        $productMock->method('getTypeId')->willReturn(Type::TYPE_SIMPLE);
        $productMock->method('getStore')->willReturn($storeMock);

        return $productMock;
    }
}
