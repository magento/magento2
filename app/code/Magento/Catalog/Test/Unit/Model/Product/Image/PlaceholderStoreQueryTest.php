<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Catalog\Test\Unit\Model\Product\Image;

use Magento\Catalog\Model\Product\Image\PlaceholderStoreQuery;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\Website;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PlaceholderStoreQueryTest extends TestCase
{
    /**
     * Compare resolved store placeholders and reuse the result for the store id.
     *
     * @param string|null $storeValue
     * @param string|null $defaultValue
     * @param string $expected
     * @return void
     */
    #[DataProvider('placeholderDataProvider')]
    public function testGet(?string $storeValue, ?string $defaultValue, string $expected): void
    {
        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn(2);
        $store->method('getCode')->willReturn('secondview');
        $defaultStore = $this->createStub(StoreInterface::class);
        $defaultStore->method('getId')->willReturn(1);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->expects(self::once())->method('getDefaultStoreView')->willReturn($defaultStore);
        $store->method('getWebsiteId')->willReturn(7);
        $website = $this->createConfiguredStub(Website::class, ['getDefaultStore' => $defaultStore]);
        $storeManager->expects(self::once())->method('getWebsite')->with(7)->willReturn($website);
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects(self::once())->method('isSetFlag')
            ->with(Store::XML_PATH_STORE_IN_URL)->willReturn(true);
        $scopeConfig->expects(self::exactly(2))->method('getValue')->willReturnMap([
            ['catalog/placeholder/image_placeholder', ScopeInterface::SCOPE_STORE, 2, $storeValue],
            ['catalog/placeholder/image_placeholder', ScopeInterface::SCOPE_STORE, 1, $defaultValue]
        ]);
        $query = new PlaceholderStoreQuery($scopeConfig, $storeManager);

        self::assertSame($expected, $query->get($store));
        $sameStore = $this->createStub(StoreInterface::class);
        $sameStore->method('getId')->willReturn(2);
        self::assertSame($expected, $query->get($sameStore));
    }

    /**
     * Supply placeholder values resolved at store scope.
     *
     * @return array
     */
    public static function placeholderDataProvider(): array
    {
        return [
            'equal' => ['default.jpg', 'default.jpg', ''],
            'different' => ['store.jpg', 'default.jpg', '?___store=secondview'],
            'both null' => [null, null, ''],
            'store unset' => [null, 'default.jpg', '?___store=secondview'],
            'default unset' => ['store.jpg', null, '?___store=secondview'],
            'both empty' => ['', '', ''],
            'null and empty' => [null, '', ''],
            'empty and null' => ['', null, '']
        ];
    }

    /**
     * Keep memoized decisions separate for different store ids.
     *
     * @return void
     */
    public function testGetForDifferentStores(): void
    {
        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn(2);
        $store->method('getCode')->willReturn('secondview');
        $otherStore = $this->createStub(StoreInterface::class);
        $otherStore->method('getId')->willReturn(3);
        $otherStore->method('getCode')->willReturn('thirdview');
        $defaultStore = $this->createStub(StoreInterface::class);
        $defaultStore->method('getId')->willReturn(1);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->expects(self::exactly(2))->method('getDefaultStoreView')->willReturn($defaultStore);
        $store->method('getWebsiteId')->willReturn(7);
        $otherStore->method('getWebsiteId')->willReturn(7);
        $website = $this->createConfiguredStub(Website::class, ['getDefaultStore' => $defaultStore]);
        $storeManager->expects(self::exactly(2))->method('getWebsite')->with(7)->willReturn($website);
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects(self::exactly(2))->method('isSetFlag')
            ->with(Store::XML_PATH_STORE_IN_URL)->willReturn(true);
        $scopeConfig->expects(self::exactly(4))->method('getValue')->willReturnMap([
            ['catalog/placeholder/image_placeholder', ScopeInterface::SCOPE_STORE, 1, 'default.jpg'],
            ['catalog/placeholder/image_placeholder', ScopeInterface::SCOPE_STORE, 2, 'default.jpg'],
            ['catalog/placeholder/image_placeholder', ScopeInterface::SCOPE_STORE, 3, 'store.jpg']
        ]);
        $query = new PlaceholderStoreQuery($scopeConfig, $storeManager);

        self::assertSame('', $query->get($store));
        self::assertSame('?___store=thirdview', $query->get($otherStore));
        self::assertSame('', $query->get($store));
    }

    /**
     * Skip placeholder configuration when store codes are disabled.
     *
     * @return void
     */
    public function testGetWhenStoreInUrlDisabled(): void
    {
        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn(2);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->expects(self::never())->method('getDefaultStoreView');
        $storeManager->expects(self::never())->method('getWebsite');
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects(self::once())->method('isSetFlag')
            ->with(Store::XML_PATH_STORE_IN_URL)->willReturn(false);
        $scopeConfig->expects(self::never())->method('getValue');
        $query = new PlaceholderStoreQuery($scopeConfig, $storeManager);

        self::assertSame('', $query->get($store));
        self::assertSame('', $query->get($store));
    }

    /**
     * Preserve store resolution when no default store view exists.
     *
     * @return void
     */
    public function testGetWhenDefaultStoreViewMissing(): void
    {
        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn(2);
        $store->method('getCode')->willReturn('secondview');
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->expects(self::once())->method('getDefaultStoreView')->willReturn(null);
        $storeManager->expects(self::never())->method('getWebsite');
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects(self::once())->method('isSetFlag')
            ->with(Store::XML_PATH_STORE_IN_URL)->willReturn(true);
        $scopeConfig->expects(self::never())->method('getValue');
        $query = new PlaceholderStoreQuery($scopeConfig, $storeManager);

        self::assertSame('?___store=secondview', $query->get($store));
        self::assertSame('?___store=secondview', $query->get($store));
    }

    /**
     * Compare against both fallback stores without duplicate configuration reads.
     *
     * @param int $defaultId
     * @param int|null $websiteDefaultId
     * @param array $values
     * @param string $expected
     * @return void
     */
    #[DataProvider('fallbackStoreDataProvider')]
    public function testGetForFallbackStores(
        int $defaultId,
        ?int $websiteDefaultId,
        array $values,
        string $expected
    ): void {
        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn(2);
        $store->method('getCode')->willReturn('secondview');
        $store->method('getWebsiteId')->willReturn(7);
        $defaultStore = $this->createStub(StoreInterface::class);
        $defaultStore->method('getId')->willReturn($defaultId);
        $websiteDefaultStore = null;
        if ($websiteDefaultId !== null) {
            $websiteDefaultStore = $this->createStub(StoreInterface::class);
            $websiteDefaultStore->method('getId')->willReturn($websiteDefaultId);
        }
        $website = $this->createConfiguredStub(Website::class, ['getDefaultStore' => $websiteDefaultStore]);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->expects(self::once())->method('getDefaultStoreView')->willReturn($defaultStore);
        $storeManager->expects(self::once())->method('getWebsite')->with(7)->willReturn($website);
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects(self::once())->method('isSetFlag')
            ->with(Store::XML_PATH_STORE_IN_URL)->willReturn(true);
        $scopeConfig->expects(self::exactly(count($values)))->method('getValue')
            ->with('catalog/placeholder/image_placeholder', ScopeInterface::SCOPE_STORE, self::anything())
            ->willReturnCallback(static fn (...$arguments) => $values[$arguments[2]]);
        $query = new PlaceholderStoreQuery($scopeConfig, $storeManager);

        self::assertSame($expected, $query->get($store));
        self::assertSame($expected, $query->get($store));
    }

    /**
     * Supply fallback stores, resolved values, and expected suffixes.
     *
     * @return array
     */
    public static function fallbackStoreDataProvider(): array
    {
        return [
            'different website default' => [
                1, 3, [1 => 'default.jpg', 2 => 'default.jpg', 3 => 'website.jpg'], '?___store=secondview'
            ],
            'equal to both defaults' => [
                1, 3, [1 => 'default.jpg', 2 => 'default.jpg', 3 => 'default.jpg'], ''
            ],
            'different global default' => [
                1, 3, [1 => 'global.jpg', 2 => 'website.jpg', 3 => 'website.jpg'], '?___store=secondview'
            ],
            'rendered store is website default' => [
                1, 2, [1 => 'default.jpg', 2 => 'default.jpg'], ''
            ],
            'all stores coincide' => [2, 2, [2 => 'default.jpg'], ''],
            'missing website default' => [1, null, [], '?___store=secondview']
        ];
    }

    /**
     * Reread configuration after a request reset instead of returning a stale suffix.
     *
     * @return void
     */
    public function testResetState(): void
    {
        $store = $this->createStub(StoreInterface::class);
        $store->method('getId')->willReturn(2);
        $store->method('getCode')->willReturn('secondview');
        $store->method('getWebsiteId')->willReturn(7);
        $defaultStore = $this->createStub(StoreInterface::class);
        $defaultStore->method('getId')->willReturn(1);
        $website = $this->createConfiguredStub(Website::class, ['getDefaultStore' => $defaultStore]);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->expects(self::exactly(2))->method('getDefaultStoreView')->willReturn($defaultStore);
        $storeManager->expects(self::exactly(2))->method('getWebsite')->with(7)->willReturn($website);
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects(self::exactly(2))->method('isSetFlag')
            ->with(Store::XML_PATH_STORE_IN_URL)->willReturn(true);
        $values = [1 => 'default.jpg', 2 => 'default.jpg'];
        $scopeConfig->expects(self::exactly(4))->method('getValue')
            ->with('catalog/placeholder/image_placeholder', ScopeInterface::SCOPE_STORE, self::anything())
            ->willReturnCallback(static function (...$arguments) use (&$values) {
                return $values[$arguments[2]];
            });
        $query = new PlaceholderStoreQuery($scopeConfig, $storeManager);

        self::assertSame('', $query->get($store));
        $values[2] = 'store.jpg';
        self::assertSame('', $query->get($store));
        $query->_resetState();
        self::assertSame('?___store=secondview', $query->get($store));
    }
}
