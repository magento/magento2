<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\GraphQl\Cms;

use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Cms\Test\Fixture\Block as BlockFixture;
use Magento\Customer\Test\Fixture\Customer as CustomerFixture;
use Magento\Integration\Api\CustomerTokenServiceInterface;
use Magento\Tax\Test\Fixture\TaxRate as TaxRateFixture;
use Magento\Tax\Test\Fixture\TaxRule as TaxRuleFixture;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\TestCase\GraphQlAbstract;

/**
 * Each shopper gets their own price in a products list widget, whoever asked for the CMS block before
 */
class CmsBlockProductsListWidgetPriceTest extends GraphQlAbstract
{
    private const WIDGET_START = '{{widget type="Magento\CatalogWidget\Block\Product\ProductsList" show_pager="0"'
        . ' products_count="1" template="Magento_CatalogWidget::product/widget/content/grid.phtml"'
        . ' conditions_encoded="^[`1`:^[`type`:`Magento||CatalogWidget||Model||Rule||Condition||Combine`,'
        . '`aggregator`:`all`,`value`:`1`,`new_child`:``^],`1--1`:^[`type`:'
        . '`Magento||CatalogWidget||Model||Rule||Condition||Product`,`attribute`:`sku`,`operator`:`==`,`value`:`';

    private const WIDGET_END = '`^]^]"}}';

    /**
     * Two widgets: the design is loaded while the first one is rendered, and is part of the cache key of the second
     */
    private const CONTENT = self::WIDGET_START . 'widget-first-product' . self::WIDGET_END
        . self::WIDGET_START . 'widget-price-product' . self::WIDGET_END;

    private const PRODUCT_NAME = 'Widget price product';

    #[
        DataFixture(ProductFixture::class, ['sku' => 'widget-first-product']),
        DataFixture(ProductFixture::class, [
            'sku' => 'widget-price-product',
            'name' => self::PRODUCT_NAME,
            'price' => 10,
            'tier_prices' => [['customer_group_id' => 2, 'qty' => 1, 'value' => 6]],
        ]),
        DataFixture(BlockFixture::class, ['content' => self::CONTENT], 'block'),
        DataFixture(CustomerFixture::class, ['group_id' => 2], 'wholesale'),
    ]
    public function testPriceOfCustomerGroup(): void
    {
        $wholesale = $this->customerHeaders('wholesale');

        self::assertSame(
            ['$6.00', '$10.00', '$6.00'],
            [$this->getPrice($wholesale), $this->getPrice(), $this->getPrice($wholesale)]
        );
    }

    #[
        Config('currency/options/allow', 'USD,EUR'),
        DataFixture(ProductFixture::class, ['sku' => 'widget-first-product']),
        DataFixture(ProductFixture::class, [
            'sku' => 'widget-price-product',
            'name' => self::PRODUCT_NAME,
            'price' => 10,
        ]),
        DataFixture(BlockFixture::class, ['content' => self::CONTENT], 'block'),
    ]
    public function testPriceInCurrency(): void
    {
        self::assertSame(
            ['$10.00', '€7.07', '$10.00'],
            [
                $this->getPrice(['Content-Currency' => 'USD']),
                $this->getPrice(['Content-Currency' => 'EUR']),
                $this->getPrice(['Content-Currency' => 'USD']),
            ]
        );
    }

    #[
        Config('tax/display/type', 2),
        DataFixture(TaxRateFixture::class, ['tax_region_id' => 12, 'rate' => 10], 'rate'),
        DataFixture(TaxRuleFixture::class, [
            'customer_tax_class_ids' => [3],
            'product_tax_class_ids' => [2],
            'tax_rate_ids' => ['$rate.id$'],
        ]),
        DataFixture(ProductFixture::class, ['sku' => 'widget-first-product']),
        DataFixture(ProductFixture::class, [
            'sku' => 'widget-price-product',
            'name' => self::PRODUCT_NAME,
            'price' => 10,
            'custom_attributes' => ['tax_class_id' => 2],
        ]),
        DataFixture(BlockFixture::class, ['content' => self::CONTENT], 'block'),
        DataFixture(
            CustomerFixture::class,
            ['addresses' => [['region_id' => 12, 'region' => 'California', 'postcode' => '90001']]],
            'california'
        ),
        DataFixture(
            CustomerFixture::class,
            ['addresses' => [['region_id' => 43, 'region' => 'New York', 'postcode' => '10001']]],
            'newYork'
        ),
    ]
    public function testPriceWithTaxOfCustomerAddress(): void
    {
        $california = $this->customerHeaders('california');
        $newYork = $this->customerHeaders('newYork');

        self::assertSame(
            ['$11.00', '$10.00', '$11.00'],
            [$this->getPrice($california), $this->getPrice($newYork), $this->getPrice($california)]
        );
    }

    /**
     * The first price that is shown for the product of the second widget
     *
     * Sent as a POST request, so that the full page cache does not answer it.
     *
     * @param array $headers
     * @return string
     */
    private function getPrice(array $headers = []): string
    {
        $block = DataFixtureStorageManager::getStorage()->get('block');
        $response = $this->graphQlMutation(
            sprintf('{ cmsBlocks(identifiers: ["%s"]) { items { content } } }', $block->getIdentifier()),
            [],
            '',
            $headers
        );
        $content = strstr($response['cmsBlocks']['items'][0]['content'], self::PRODUCT_NAME);
        self::assertNotFalse($content, 'The widget does not show the product');
        self::assertSame(1, preg_match('/[$€]\d+\.\d\d/u', $content, $price), 'The widget shows no price');

        return $price[0];
    }

    /**
     * @param string $fixture
     * @return array
     */
    private function customerHeaders(string $fixture): array
    {
        $customer = DataFixtureStorageManager::getStorage()->get($fixture);
        $token = Bootstrap::getObjectManager()->get(CustomerTokenServiceInterface::class)
            ->createCustomerAccessToken($customer->getEmail(), 'password');

        return ['Authorization' => 'Bearer ' . $token];
    }
}
