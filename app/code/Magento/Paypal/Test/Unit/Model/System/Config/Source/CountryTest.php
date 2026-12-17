<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Paypal\Test\Unit\Model\System\Config\Source;

use Magento\Directory\Model\ResourceModel\Country\Collection;
use Magento\Directory\Model\ResourceModel\Country\CollectionFactory;
use Magento\Paypal\Model\Config;
use Magento\Paypal\Model\ConfigFactory;
use Magento\Paypal\Model\System\Config\Source\BuyerCountry;
use Magento\Paypal\Model\System\Config\Source\MerchantCountry;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CountryTest extends TestCase
{
    #[DataProvider('sources')]
    public function testReusesRowsButRebuildsOptionsForCurrentLocaleScopeAndShape(string $class, string $method): void
    {
        $config = $this->createStub(Config::class);
        $config->method($method)->willReturn(['US', 'FR']);
        $configs = $this->createStub(ConfigFactory::class);
        $configs->method('create')->willReturn($config);
        $collection = $this->createMock(Collection::class);
        $collection->expects($this->once())->method('addCountryCodeFilter')->with(['US', 'FR'], 'iso2')
            ->willReturnSelf();
        $collection->expects($this->once())->method('loadData')->willReturnSelf();
        $labels = [];
        $collection->expects($this->exactly(3))->method('toOptionArray')
            ->willReturnCallback(static function ($label) use (&$labels) {
                $labels[] = $label === false ? false : (string)$label;
                return [['value' => 'US', 'label' => count($labels), 'is_default' => count($labels) === 3]];
            });
        $collections = $this->createMock(CollectionFactory::class);
        $collections->expects($this->once())->method('create')->willReturn($collection);
        $source = new $class($configs, $collections);

        $first = $source->toOptionArray();
        $first[0]['label'] = 'changed by caller';
        self::assertSame([['value' => 'US', 'label' => 2, 'is_default' => false]], $source->toOptionArray(true));
        self::assertSame([['value' => 'US', 'label' => 3, 'is_default' => true]], $source->toOptionArray());
        self::assertSame(['--Please Select--', false, '--Please Select--'], $labels);
    }

    #[DataProvider('sources')]
    public function testChangedFiltersAndRequestResetReloadEvenEmptyCollections(string $class, string $method): void
    {
        $config = $this->createStub(Config::class);
        $config->method($method)->willReturnOnConsecutiveCalls([], [], ['FR'], ['FR']);
        $configs = $this->createStub(ConfigFactory::class);
        $configs->method('create')->willReturn($config);
        $collections = $this->createMock(CollectionFactory::class);
        $collection = $this->createMock(Collection::class);
        $collection->expects($this->exactly(3))->method('addCountryCodeFilter')->willReturnSelf();
        $collection->expects($this->exactly(3))->method('loadData')->willReturnSelf();
        $collection->expects($this->exactly(4))->method('toOptionArray')->willReturn([]);
        $collections->expects($this->exactly(3))->method('create')->willReturn($collection);
        $source = new $class($configs, $collections);

        self::assertSame([], $source->toOptionArray());
        self::assertSame([], $source->toOptionArray());
        self::assertSame([], $source->toOptionArray());
        $source->_resetState();
        self::assertSame([], $source->toOptionArray());
    }

    public static function sources(): array
    {
        return [
            'merchant' => [MerchantCountry::class, 'getSupportedMerchantCountryCodes'],
            'buyer' => [BuyerCountry::class, 'getSupportedBuyerCountryCodes']
        ];
    }
}
