<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Customer\Test\Unit\ViewModel;

use Magento\Customer\Model\RegistrationBenefits\Sanitizer;
use Magento\Customer\ViewModel\RegistrationBenefits;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class RegistrationBenefitsTest extends TestCase
{
    #[DataProvider('storefrontContent')]
    public function testStoreContent(string $route, string $input, string $expected): void
    {
        $request = $this->createStub(Http::class);
        $request->method('getFullActionName')->willReturn($route);
        $config = $this->createMock(ScopeConfigInterface::class);
        $config->expects(self::once())->method('getValue')
            ->with('customer/create_account/registration_benefits', ScopeInterface::SCOPE_STORE)
            ->willReturn($input);

        self::assertSame($expected, (new RegistrationBenefits($config, $request, new Sanitizer()))->getHtml());
    }

    public static function storefrontContent(): array
    {
        return [
            'login formatting' => [
                'customer_account_login',
                '<p class="notice">Benefits</p><ul><li><strong>Order history</strong></li></ul>',
                '<p>Benefits</p><ul><li><strong>Order history</strong></li></ul>',
            ],
            'registration formatting' => [
                'customer_account_create',
                '<ol><li><em>Faster checkout</em></li></ol>',
                '<ol><li><em>Faster checkout</em></li></ol>',
            ],
            'cart popup' => [
                'checkout_cart_index',
                '<p data-bind="unused" style="color:red">A<img src="https://example.test/image"></p>',
                '<p>A</p>',
            ],
            'contact page popup' => ['contact_index_index', '<p>Benefits</p>', '<p>Benefits</p>'],
            'customer account popup' => ['customer_account_index', '<p>Benefits</p>', '<p>Benefits</p>'],
            'custom module popup' => ['blog_post_view', '<p>Benefits</p>', '<p>Benefits</p>'],
            'theme fallback' => ['catalog_product_view', '  ', ''],
            'unset' => ['catalog_product_view', '', ''],
        ];
    }

    #[DataProvider('excludedRoutes')]
    public function testCheckoutDoesNotReadMerchantContent(string $route): void
    {
        $request = $this->createStub(Http::class);
        $request->method('getFullActionName')->willReturn($route);
        $config = $this->createMock(ScopeConfigInterface::class);
        $config->expects(self::never())->method('getValue');

        self::assertSame('', (new RegistrationBenefits($config, $request, new Sanitizer()))->getHtml());
    }

    public static function excludedRoutes(): array
    {
        return [
            ['checkout_index_index'],
            ['checkout_onepage_success'],
            ['multishipping_checkout_billing'],
            ['custom_checkout_index'],
            ['onestepcheckout_index_index'],
        ];
    }
}
