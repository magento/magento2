<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\TaxImportExport\Test\Unit\Model\Rate;

use Magento\Directory\Model\Country;
use Magento\Directory\Model\CountryFactory;
use Magento\Directory\Model\Region\IsoCode;
use Magento\Directory\Model\ResourceModel\Region\Collection as RegionCollection;
use Magento\Framework\DataObject;
use Magento\Framework\File\Csv;
use Magento\Store\Model\ResourceModel\Store\Collection as StoreCollection;
use Magento\Tax\Model\Calculation\Rate;
use Magento\Tax\Model\Calculation\RateFactory;
use Magento\TaxImportExport\Model\Rate\CsvImportHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Verify which region receives the imported tax rate.
 */
class CsvImportHandlerTest extends TestCase
{
    /**
     * Exercise the import with the stored region codes for a country.
     *
     * @param string $countryCode
     * @param array $storedCodes
     * @param string $input
     * @param int|null $expectedId
     */
    #[DataProvider('regionCodeProvider')]
    public function testRegionCode(string $countryCode, array $storedCodes, string $input, ?int $expectedId): void
    {
        $stores = $this->createStub(StoreCollection::class);
        $stores->method('setLoadDefault')->willReturnSelf();
        $country = $this->createStub(Country::class);
        $country->method('loadByCode')->willReturnSelf();
        $country->method('getId')->willReturn($countryCode);
        $countryFactory = $this->createStub(CountryFactory::class);
        $countryFactory->method('create')->willReturn($country);
        $regions = $this->createStub(RegionCollection::class);
        $items = [];
        foreach ($storedCodes as $id => $code) {
            $items[] = new DataObject(['region_id' => $id, 'code' => $code]);
        }
        $regions->method('getSize')->willReturn(count($items));
        $regions->method('getIterator')->willReturn(new \ArrayIterator($items));
        $csv = $this->createStub(Csv::class);
        $csv->method('getData')->willReturn([
            ['Code', 'Country', 'State', 'Zip/Post Code', 'Rate', 'Zip/Post is Range', 'Range From', 'Range To'],
            ['Test rate', $countryCode, $input, '*', '10', '0', '', ''],
        ]);
        $rateFactory = $this->createMock(RateFactory::class);
        if ($expectedId === null) {
            $rateFactory->expects(self::never())->method('create');
        } else {
            $rate = $this->createMock(Rate::class);
            $rate->method('loadByCode')->willReturnSelf();
            $rate->expects(self::once())->method('addData')->with(self::callback(
                static fn (array $data): bool => $data['tax_region_id'] === $expectedId
            ));
            $rate->expects(self::once())->method('save');
            $rateFactory->expects(self::once())->method('create')->willReturn($rate);
        }
        $handler = new CsvImportHandler($stores, $regions, $countryFactory, $rateFactory, $csv, new IsoCode());
        $handler->importFromCsvFile(['tmp_name' => 'rates.csv']);
    }

    /**
     * Provide exact, alternate and conflicting region codes.
     *
     * @return array
     */
    public static function regionCodeProvider(): array
    {
        return [
            'legacy' => ['DE', [81 => 'BY'], 'BAY', 81],
            'suffix' => ['DE', [81 => 'BAY'], 'BY', 81],
            'full code' => ['DE', [81 => 'BY'], 'DE-BY', 81],
            'previous French code' => ['FR', [182 => '01'], '1', 182],
            'leading zero' => ['FR', [182 => '1'], '01', 182],
            'already prefixed' => ['UA', [1085 => 'UA-71'], '71', 1085],
            'all regions' => ['DE', [81 => 'BAY'], '*', 0],
            'merchant code' => ['DE', [81 => 'BAY', 99 => 'BY'], 'BY', 99],
            'conflicting aliases' => ['DE', [81 => 'BAY', 99 => 'BY'], 'DE-BY', null],
            'duplicate legacy codes' => ['DE', [81 => 'BAY', 99 => 'BAY'], 'BY', null],
            'wrong country' => ['DE', [81 => 'BAY'], 'AT-BY', null],
        ];
    }
}
