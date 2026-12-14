<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Bundle\Test\Unit\Plugin\Tax;

use Magento\Bundle\Model\Product\Type as BundleProductType;
use Magento\Bundle\Model\Quote\Item\Option as BundleQuoteItemOption;
use Magento\Bundle\Plugin\Tax\BlockItemPriceRenderer;
use Magento\Framework\Serialize\Serializer\Json as JsonSerializer;
use Magento\Sales\Model\Order\Item as OrderItem;
use Magento\Tax\Block\Item\Price\Renderer as ItemPriceRenderer;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class BlockItemPriceRendererTest extends TestCase
{
    /**
     * @var BundleQuoteItemOption|MockObject
     */
    private $bundleQuoteItemOption;

    /**
     * @var BlockItemPriceRenderer
     */
    private BlockItemPriceRenderer $plugin;

    protected function setUp(): void
    {
        $this->bundleQuoteItemOption = $this->createMock(BundleQuoteItemOption::class);
        $this->plugin = new BlockItemPriceRenderer(
            $this->bundleQuoteItemOption,
            $this->createStub(JsonSerializer::class)
        );
    }

    /**
     * Order item of a bundle product that was deleted after the order was placed has no product.
     *
     * @return void
     */
    public function testAfterGetItemDisplayPriceExclTaxKeepsPriceWhenBundleProductIsDeleted(): void
    {
        $orderItem = $this->createStub(OrderItem::class);
        $orderItem->method('getProductType')->willReturn(BundleProductType::TYPE_CODE);
        $orderItem->method('getProduct')->willReturn(null);
        $renderer = $this->createStub(ItemPriceRenderer::class);
        $renderer->method('getItem')->willReturn($orderItem);
        $this->bundleQuoteItemOption->expects($this->never())->method('getSelectionOptions');

        $this->assertSame(25.5, $this->plugin->afterGetItemDisplayPriceExclTax($renderer, 25.5));
    }
}
