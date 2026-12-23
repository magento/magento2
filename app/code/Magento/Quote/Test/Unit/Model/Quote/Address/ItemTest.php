<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Quote\Test\Unit\Model\Quote\Address;

use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Quote\Model\Quote\Address\Item as AddressItem;
use Magento\Quote\Model\Quote\Item as QuoteItem;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ItemTest extends TestCase
{
    /**
     * Multishipping orders are built from address items, so the flag has to follow the quote item.
     *
     * @param int|null $isVirtual
     */
    #[DataProvider('isVirtualDataProvider')]
    public function testImportQuoteItemCopiesIsVirtual(?int $isVirtual): void
    {
        $quoteItem = $this->getMockBuilder(QuoteItem::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getQuote', 'getProduct', 'getQty', 'getPrice'])
            ->getMock();
        $quoteItem->setData('is_virtual', $isVirtual);

        /** @var AddressItem $addressItem */
        $addressItem = (new ObjectManager($this))->getObject(AddressItem::class);
        $addressItem->setData('qty', 1);
        $addressItem->importQuoteItem($quoteItem);

        $this->assertTrue($addressItem->hasData('is_virtual'));
        $this->assertSame($isVirtual, $addressItem->getData('is_virtual'));
    }

    /**
     * @return array
     */
    public static function isVirtualDataProvider(): array
    {
        return [
            'virtual product' => [1],
            'physical product' => [0],
            'quote item that was not saved yet' => [null],
        ];
    }
}
