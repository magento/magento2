<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\GraphQl\PageCache;

use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Customer\Test\Fixture\Customer as CustomerFixture;
use Magento\Directory\Test\Fixture\CurrencyRate as CurrencyRateFixture;
use Magento\GraphQlCache\Model\CacheId\CacheIdCalculator;
use Magento\Integration\Api\CustomerTokenServiceInterface;
use Magento\PageCache\Model\Config;
use Magento\TestFramework\Fixture\Config as ConfigFixture;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Helper\Bootstrap;

/**
 * Test that the built-in page cache gives a customer with a token no response of another customer group
 */
#[
    ConfigFixture(Config::XML_PAGECACHE_TYPE, Config::BUILT_IN),
    DataFixture(ProductFixture::class, [
        'price' => 10,
        'tier_prices' => [['customer_group_id' => 2, 'qty' => 1, 'value' => 6]],
    ], 'product'),
    DataFixture(CustomerFixture::class, ['group_id' => 2], 'wholesale'),
    DataFixture(CurrencyRateFixture::class, ['USD' => ['EUR' => '0.5']]),
]
class BuiltInCacheTest extends GraphQLPageCacheAbstract
{
    public function testCustomerGetsNoResponseOfGuest(): void
    {
        $token = $this->getTokenHeader();

        self::assertSame([10, 'MISS'], $this->ask([]));
        self::assertSame([10, 'HIT'], $this->ask([]));
        self::assertSame([6, 'MISS'], $this->ask($token, $cacheId));
        self::assertSame([6, 'MISS'], $this->ask($token + [CacheIdCalculator::CACHE_ID_HEADER => $cacheId]));
    }

    public function testResponseIsKeptForCacheId(): void
    {
        $token = $this->getTokenHeader();
        $this->ask($token, $cacheId);
        $withId = $token + [CacheIdCalculator::CACHE_ID_HEADER => $cacheId];

        self::assertSame([6, 'MISS'], $this->ask($withId));
        self::assertSame([6, 'HIT'], $this->ask($withId));
        self::assertSame([10, 'MISS'], $this->ask([]));
    }

    /**
     * A client can still send the cache ID of its former session
     */
    public function testGuestGetsNoResponseOfCustomerWithFormerCacheId(): void
    {
        $token = $this->getTokenHeader();
        $this->ask($token, $cacheId);
        $withId = [CacheIdCalculator::CACHE_ID_HEADER => $cacheId];
        $this->ask($token + $withId);

        self::assertSame([6, 'HIT'], $this->ask($token + $withId));
        self::assertSame([10, 'MISS'], $this->ask($withId));
        self::assertSame([10, 'MISS'], $this->ask($withId), 'The response is not for this ID');
        self::assertSame([6, 'HIT'], $this->ask($token + $withId));
    }

    #[ConfigFixture('currency/options/allow', 'USD,EUR')]
    public function testCurrencyIsChangedWithFormerCacheId(): void
    {
        $this->ask([], $cacheId);
        $withId = [CacheIdCalculator::CACHE_ID_HEADER => $cacheId];
        $this->ask($withId);

        self::assertSame([10, 'HIT'], $this->ask($withId));
        self::assertSame([5, 'MISS'], $this->ask($withId + ['Content-Currency' => 'EUR']));
    }

    public function testStoreCookieIsUsedWithFormerCacheId(): void
    {
        $this->ask([], $cacheId);
        $withId = [CacheIdCalculator::CACHE_ID_HEADER => $cacheId];
        $this->ask($withId);

        self::assertSame([10, 'HIT'], $this->ask($withId));
        self::assertSame([10, 'MISS'], $this->ask($withId + ['Cookie' => 'store=default']));
    }

    /**
     * Get the price of the product, and whether it came from the cache
     *
     * @param array $headers
     * @param string|null $cacheId is set to the cache ID of the response
     * @return array
     */
    private function ask(array $headers, ?string &$cacheId = null): array
    {
        $sku = DataFixtureStorageManager::getStorage()->get('product')->getSku();
        $response = $this->graphQlQueryWithResponseHeaders(
            sprintf(
                '{ products(filter: {sku: {eq: "%s"}}) {'
                . ' items { price_range { minimum_price { final_price { value } } } } } }',
                $sku
            ),
            [],
            '',
            $headers
        );
        $cacheId = $response['headers'][CacheIdCalculator::CACHE_ID_HEADER];
        $price = $response['body']['products']['items'][0]['price_range']['minimum_price']['final_price']['value'];

        return [$price, $response['headers']['X-Magento-Cache-Debug']];
    }

    /**
     * @return array
     */
    private function getTokenHeader(): array
    {
        $customer = DataFixtureStorageManager::getStorage()->get('wholesale');
        $token = Bootstrap::getObjectManager()->get(CustomerTokenServiceInterface::class)
            ->createCustomerAccessToken($customer->getEmail(), 'password');

        return ['Authorization' => 'Bearer ' . $token];
    }
}
