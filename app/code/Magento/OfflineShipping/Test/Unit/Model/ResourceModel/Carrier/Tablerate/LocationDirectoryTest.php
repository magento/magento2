<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\OfflineShipping\Test\Unit\Model\ResourceModel\Carrier\Tablerate;

use Magento\Directory\Model\Region\IsoCode;
use Magento\Directory\Model\ResourceModel\Country\Collection as CountryCollection;
use Magento\Directory\Model\ResourceModel\Country\CollectionFactory as CountryCollectionFactory;
use Magento\Directory\Model\ResourceModel\Region\Collection as RegionCollection;
use Magento\Directory\Model\ResourceModel\Region\CollectionFactory as RegionCollectionFactory;
use Magento\OfflineShipping\Model\ResourceModel\Carrier\Tablerate\CSV\ColumnResolver;
use Magento\OfflineShipping\Model\ResourceModel\Carrier\Tablerate\CSV\RowParser;
use Magento\OfflineShipping\Model\ResourceModel\Carrier\Tablerate\LocationDirectory;
use PHPUnit\Framework\TestCase;

/**
 * Exercise region resolution with the same cached data used by the table rate row parser.
 */
class LocationDirectoryTest extends TestCase
{
    /**
     * All forms of a region code import the same destination without reloading the directory.
     */
    public function testImportRegionAliases(): void
    {
        $directory = $this->createDirectory([
            ['country_id' => 'DE', 'code' => 'BY', 'region_id' => '81'],
        ]);
        $parser = new RowParser($directory);
        $columns = new ColumnResolver([]);
        foreach (['BAY', 'BY', 'DE-BY'] as $code) {
            $rates = $parser->parse(
                ['DE', $code, '*', '0', '5.00'],
                2,
                1,
                'package_weight',
                ColumnResolver::COLUMN_WEIGHT,
                $columns
            );
            self::assertSame([81], array_column($rates, 'dest_region_id'));
            self::assertSame(81, $directory->getRegionId('DE', $code));
        }
        self::assertFalse($directory->hasRegionId('DE', 'AT-BY'));
    }

    /**
     * Preserve merchant codes and postal groups, rejecting an alias that would be ambiguous.
     */
    public function testExactCodesTakePrecedence(): void
    {
        $directory = $this->createDirectory([
            ['country_id' => 'DE', 'code' => 'BAY', 'region_id' => '81'],
            ['country_id' => 'DE', 'code' => 'BY', 'region_id' => '99'],
            ['country_id' => 'US', 'code' => 'AE', 'region_id' => '6'],
            ['country_id' => 'US', 'code' => 'AE', 'region_id' => '8'],
        ]);
        self::assertSame([99], $directory->getRegionIds('DE', 'BY'));
        self::assertSame([81], $directory->getRegionIds('DE', 'BAY'));
        self::assertFalse($directory->hasRegionId('DE', 'DE-BY'));
        self::assertSame([6, 8], $directory->getRegionIds('US', 'AE'));
    }

    /**
     * Create a directory with a fixed set of stored regions.
     *
     * @param array $rows
     * @return LocationDirectory
     */
    private function createDirectory(array $rows): LocationDirectory
    {
        $countries = $this->createStub(CountryCollection::class);
        $countries->method('getData')->willReturn([
            ['country_id' => 'DE', 'iso2_code' => 'DE', 'iso3_code' => 'DEU'],
        ]);
        $countryFactory = $this->createStub(CountryCollectionFactory::class);
        $countryFactory->method('create')->willReturn($countries);
        $regions = $this->createStub(RegionCollection::class);
        $regions->method('getData')->willReturn($rows);
        $regionFactory = $this->createMock(RegionCollectionFactory::class);
        $regionFactory->expects(self::once())->method('create')->willReturn($regions);
        return new LocationDirectory($countryFactory, $regionFactory, new IsoCode());
    }
}
