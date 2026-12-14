<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\GraphQl\Directory;

use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Store\Model\ScopeInterface;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\TestCase\GraphQlAbstract;

/**
 * Test the Money.formatted field
 */
class MoneyFormattedTest extends GraphQlAbstract
{
    private const SKU = 'money-formatted-simple';

    #[DataFixture(ProductFixture::class, ['sku' => self::SKU, 'price' => 1234.5])]
    public function testFormatsWithTheStoreCurrency(): void
    {
        $this->assertSame(
            ['value' => 1234.5, 'currency' => 'USD', 'formatted' => '$1,234.50'],
            $this->getFinalPrice()
        );
    }

    #[
        Config('currency/options/customsymbol', '{"USD":"US$"}', ScopeInterface::SCOPE_STORE, 'default'),
        DataFixture(ProductFixture::class, ['sku' => self::SKU, 'price' => 1234.5]),
    ]
    public function testAppliesTheCustomCurrencySymbol(): void
    {
        $this->assertSame('US$1,234.50', $this->getFinalPrice()['formatted']);
    }

    #[
        Config('currency/options/allow', 'CNY,USD', ScopeInterface::SCOPE_STORE, 'default'),
        DataFixture('Magento/Directory/_files/usd_cny_rate.php'),
        DataFixture(ProductFixture::class, ['sku' => self::SKU, 'price' => 1234.5]),
    ]
    public function testFormatsWithTheRequestedCurrency(): void
    {
        $price = $this->getFinalPrice(['Content-Currency' => 'CNY']);

        $this->assertSame('CNY', $price['currency']);
        $this->assertSame(8641.5, $price['value']);
        $this->assertStringContainsString('8,641.50', $price['formatted']);
        $this->assertStringNotContainsString('$', $price['formatted']);
    }

    /**
     * Get the minimum final price of the fixture product
     *
     * @param array $headers
     * @return array
     */
    private function getFinalPrice(array $headers = []): array
    {
        $query = <<<QUERY
{
  products(filter: { sku: { eq: "%s" } }) {
    items {
      price_range {
        minimum_price {
          final_price {
            value
            currency
            formatted
          }
        }
      }
    }
  }
}
QUERY;
        $result = $this->graphQlQuery(sprintf($query, self::SKU), [], '', $headers);

        $this->assertArrayNotHasKey('errors', $result);
        $this->assertCount(1, $result['products']['items']);

        return $result['products']['items'][0]['price_range']['minimum_price']['final_price'];
    }
}
