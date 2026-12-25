<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Swatches\Test\Unit\Block\Product\Renderer\Listing;

use Laminas\Stdlib\Parameters;
use Magento\Catalog\Block\Product\Context;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ResourceModel\Product\Attribute\Collection;
use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory;
use Magento\Eav\Api\Data\AttributeInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Swatches\Block\Product\Renderer\Listing\Configurable;
use Magento\Swatches\Helper\Data;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ConfigurableCacheKeyTest extends TestCase
{
    /**
     * @var Data|MockObject
     */
    private $swatchHelper;

    /**
     * @var Collection|MockObject
     */
    private $attributeCollection;

    /**
     * @var CollectionFactory|MockObject
     */
    private $attributeCollectionFactory;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->swatchHelper = $this->createMock(Data::class);
        $this->attributeCollection = $this->createMock(Collection::class);
        $this->attributeCollectionFactory = $this->createMock(CollectionFactory::class);
    }

    /**
     * Test without params to check
     *
     * @return void
     */
    public function testNoParams(): void
    {
        $this->attributeCollectionFactory->expects($this->never())->method('create');
        $this->swatchHelper->expects($this->never())->method('getAttributesFromConfigurable');

        $this->assertStringEndsWith('key-1', $this->createBlock(['p' => '2'], [])->getCacheKey());
    }

    /**
     * Test non-configurable params
     *
     * @return void
     */
    public function testNoConfigurableParams(): void
    {
        $this->expectCodeFilter(['mycx', '7'], 0);
        $this->swatchHelper->expects($this->never())->method('getAttributesFromConfigurable');

        $block = $this->createBlock(['p' => '2', 'mycx' => '1', '7' => '1'], ['mycx' => '1', '7' => '1']);
        $this->assertStringEndsWith('key-1', $block->getCacheKey());
        $this->assertStringEndsWith('key-2', $block->setProduct($this->createProduct(2))->getCacheKey());
    }

    /**
     * Test configurable params
     *
     * @return void
     */
    public function testConfigurableParams(): void
    {
        $this->expectCodeFilter(['color', 'size'], 2);
        $color = $this->createMock(AttributeInterface::class);
        $color->method('getAttributeCode')->willReturn('color');
        $fit = $this->createMock(AttributeInterface::class);
        $fit->method('getAttributeCode')->willReturn('fit');
        $this->swatchHelper->expects($this->once())
            ->method('getAttributesFromConfigurable')
            ->willReturn([$color, $fit]);

        $this->assertStringEndsWith(
            'key-1-' . sha1(json_encode(['color' => '59'])),
            $this->createBlock(
                ['color' => '59', 'size' => '7', 'fit' => '', 'p' => '2'],
                ['color' => '59', 'size' => '7']
            )->getCacheKey()
        );
    }

    /**
     * Expect one attribute search by given codes
     *
     * @param string[] $codes
     * @param int $size
     * @return void
     */
    private function expectCodeFilter(array $codes, int $size): void
    {
        $this->attributeCollectionFactory->expects($this->once())
            ->method('create')
            ->willReturn($this->attributeCollection);
        $this->attributeCollection->expects($this->once())
            ->method('setCodeFilter')
            ->with($this->identicalTo($codes))
            ->willReturnSelf();
        $filters = [];
        $this->attributeCollection->method('addFieldToFilter')->willReturnCallback(
            function ($field, $condition) use (&$filters) {
                $filters[$field] = $condition;
                return $this->attributeCollection;
            }
        );
        $this->attributeCollection->method('getSize')->willReturnCallback(
            function () use (&$filters, $size) {
                $this->assertSame(
                    ['is_user_defined' => 1, 'is_global' => 1, 'frontend_input' => ['neq' => 'multiselect']],
                    $filters
                );
                return $size;
            }
        );
    }

    /**
     * Create block with given query params
     *
     * @param array $queryParams
     * @param array $filteredParams
     * @return Configurable
     */
    private function createBlock(array $queryParams, array $filteredParams): Configurable
    {
        $this->swatchHelper->method('filterAdditionalAttributes')->with($queryParams)->willReturn($filteredParams);
        $request = $this->createMock(Http::class);
        $request->method('getQuery')->willReturn(new Parameters($queryParams));
        $context = $this->createMock(Context::class);
        $context->method('getRequest')->willReturn($request);

        $objectManager = new ObjectManager($this);
        $objectManager->prepareObjectManager();
        $block = $objectManager->getObject(
            Configurable::class,
            [
                'context' => $context,
                'swatchHelper' => $this->swatchHelper,
                'attributeCollectionFactory' => $this->attributeCollectionFactory,
                'data' => ['cache_key' => 'key'],
            ]
        );

        return $block->setProduct($this->createProduct(1));
    }

    /**
     * Create product with given ID
     *
     * @param int $id
     * @return Product|MockObject
     */
    private function createProduct(int $id): Product
    {
        $product = $this->createMock(Product::class);
        $product->method('getId')->willReturn($id);

        return $product;
    }
}
