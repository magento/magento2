<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Checkout\Controller\Cart\Index;

use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Checkout\Test\Fixture\SetBillingAddress;
use Magento\Checkout\Test\Fixture\SetDeliveryMethod;
use Magento\Checkout\Test\Fixture\SetShippingAddress;
use Magento\Framework\View\LayoutInterface;
use Magento\Quote\Test\Fixture\AddProductToCart;
use Magento\Quote\Test\Fixture\GuestCart;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractController;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Checks that the shopping cart page defines window.checkoutConfig, which the cart totals components depend on.
 */
#[
    AppArea('frontend'),
    DbIsolation(true),
]
class CheckoutConfigTest extends AbstractController
{
    private const CHECKOUT_CONFIG_DEFINITION = 'window.checkoutConfig = ';
    private const SHIPPING_METHOD_RESTORE = 'Magento_Checkout/js/cart/restore-shipping-method';

    /**
     * The "Estimate Shipping and Tax" block defines the checkout configuration on a default cart page.
     *
     * @return void
     */
    #[
        DataFixture(ProductFixture::class, as: 'product'),
        DataFixture(GuestCart::class, as: 'cart'),
        DataFixture(AddProductToCart::class, ['cart_id' => '$cart.id$', 'product_id' => '$product.id$']),
    ]
    public function testCheckoutConfigIsDefinedOnce(): void
    {
        $body = $this->dispatchCartPage();

        $this->assertStringContainsString('id="block-shipping"', $body);
        $this->assertStringContainsString('id="cart-totals"', $body);
        $this->assertSame(1, substr_count($body, self::CHECKOUT_CONFIG_DEFINITION));
        $this->assertStringNotContainsString(self::SHIPPING_METHOD_RESTORE, $body);
    }

    /**
     * The checkout configuration is still defined when a theme removes or hides the "Estimate Shipping and Tax" block.
     *
     * @param string $layoutUpdate
     * @return void
     */
    #[
        DataProvider('layoutUpdateWithoutShippingBlockDataProvider'),
        DataFixture(ProductFixture::class, as: 'product'),
        DataFixture(GuestCart::class, as: 'cart'),
        DataFixture(AddProductToCart::class, ['cart_id' => '$cart.id$', 'product_id' => '$product.id$']),
    ]
    public function testCheckoutConfigIsDefinedWithoutShippingBlock(string $layoutUpdate): void
    {
        $this->addLayoutUpdate($layoutUpdate);

        $body = $this->dispatchCartPage();

        $this->assertStringNotContainsString('id="block-shipping"', $body);
        $this->assertStringContainsString('id="cart-totals"', $body);
        $this->assertSame(1, substr_count($body, self::CHECKOUT_CONFIG_DEFINITION));
    }

    /**
     * A shipping method selected at checkout is passed to the totals of a cart page without the shipping block.
     *
     * @param string $layoutUpdate
     * @return void
     */
    #[
        DataProvider('layoutUpdateWithoutShippingBlockDataProvider'),
        DataFixture(ProductFixture::class, as: 'product'),
        DataFixture(GuestCart::class, as: 'cart'),
        DataFixture(AddProductToCart::class, ['cart_id' => '$cart.id$', 'product_id' => '$product.id$']),
        DataFixture(SetBillingAddress::class, ['cart_id' => '$cart.id$']),
        DataFixture(SetShippingAddress::class, ['cart_id' => '$cart.id$']),
        DataFixture(SetDeliveryMethod::class, ['cart_id' => '$cart.id$']),
    ]
    public function testSelectedShippingMethodIsRestoredWithoutShippingBlock(string $layoutUpdate): void
    {
        $this->addLayoutUpdate($layoutUpdate);

        $body = $this->dispatchCartPage();

        $this->assertStringNotContainsString('id="block-shipping"', $body);
        $this->assertMatchesRegularExpression(
            '/"selectedShippingMethod":\{[^}]*"carrier_code":"flatrate"/',
            $body
        );
        $this->assertSame(1, substr_count($body, self::SHIPPING_METHOD_RESTORE));
    }

    /**
     * Layout updates that take the "Estimate Shipping and Tax" block off the cart page.
     *
     * @return array
     */
    public static function layoutUpdateWithoutShippingBlockDataProvider(): array
    {
        return [
            'removed' => ['<body><referenceBlock name="checkout.cart.shipping" remove="true"/></body>'],
            'hidden' => ['<body><referenceBlock name="checkout.cart.shipping" display="false"/></body>'],
        ];
    }

    /**
     * Changes the layout of the cart page the way a theme does.
     *
     * @param string $layoutUpdate
     * @return void
     */
    private function addLayoutUpdate(string $layoutUpdate): void
    {
        $update = $this->_objectManager->get(LayoutInterface::class)->getUpdate();
        // A handle of its own keeps the modified layout out of the cache entries of the default cart page.
        $update->addHandle('checkout_cart_index_' . hash('crc32b', $layoutUpdate));
        $update->addUpdate($layoutUpdate);
    }

    /**
     * Opens the shopping cart page for the cart created by the fixtures.
     *
     * @return string
     */
    private function dispatchCartPage(): string
    {
        $cartId = (int)DataFixtureStorageManager::getStorage()->get('cart')->getId();
        $this->_objectManager->get(CheckoutSession::class)->setQuoteId($cartId);

        $this->dispatch('checkout/cart');

        return $this->getResponse()->getBody();
    }
}
