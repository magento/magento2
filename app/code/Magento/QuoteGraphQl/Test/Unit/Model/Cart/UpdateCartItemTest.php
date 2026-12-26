<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\QuoteGraphQl\Test\Unit\Model\Cart;

use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\Phrase;
use Magento\Quote\Api\CartItemRepositoryInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Item;
use Magento\QuoteGraphQl\Model\Cart\CreateBuyRequest;
use Magento\QuoteGraphQl\Model\Cart\UpdateCartItem;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class UpdateCartItemTest extends TestCase
{
    /**
     * The messages of a cart item are translated phrases as well as text
     *
     * @param Phrase|string $message
     * @param string $expected
     * @return void
     */
    #[DataProvider('messages')]
    public function testMessageOfTheItemIsReported(Phrase|string $message, string $expected): void
    {
        $item = $this->createMock(Item::class);
        $item->method('__call')->willReturnCallback(
            static fn (string $method) => $method === 'getHasError' ? true : 'simple'
        );
        $item->method('getMessage')->with(false)->willReturn([$message]);
        $cart = $this->createMock(Quote::class);
        $cart->method('getItemById')->willReturn($item);
        $model = new UpdateCartItem(
            $this->createMock(CartItemRepositoryInterface::class),
            $this->createMock(CartRepositoryInterface::class),
            $this->createMock(CreateBuyRequest::class)
        );

        $this->expectException(GraphQlInputException::class);
        $this->expectExceptionMessage($expected);
        $model->execute($cart, 1, 2.5, []);
    }

    /**
     * @return array
     */
    public static function messages(): array
    {
        return [
            'phrase' => [new Phrase('You cannot use decimal quantity for this product.'), 'decimal quantity'],
            'text' => ['You cannot use decimal quantity for this product.', 'decimal quantity'],
            'unavailable quantity' => [
                new Phrase('The requested qty is not available'),
                'The requested qty. is not available',
            ],
        ];
    }
}
