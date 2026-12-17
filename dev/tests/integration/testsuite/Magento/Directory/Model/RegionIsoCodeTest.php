<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Directory\Model;

use Magento\Directory\Api\CountryInformationAcquirerInterface;
use Magento\Directory\Api\Data\CountryInformationInterface;
use Magento\Directory\Model\ResourceModel\Region as RegionResource;
use Magento\Directory\Model\ResourceModel\Region\CollectionFactory;
use Magento\Framework\Reflection\DataObjectProcessor;
use Magento\Quote\Model\Quote\Address\RateRequest;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\Ups\Model\Carrier as UpsCarrier;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Verify that ISO aliases resolve existing regions without changing stored codes.
 */
class RegionIsoCodeTest extends TestCase
{
    /**
     * @var RegionFactory
     */
    private RegionFactory $regionFactory;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->regionFactory = Bootstrap::getObjectManager()->get(RegionFactory::class);
    }

    /**
     * @param string $country
     * @param string $storedCode
     * @param string $alias
     */
    #[DataProvider('regionAliases')]
    public function testAliasResolvesToExistingRegion(string $country, string $storedCode, string $alias): void
    {
        $stored = $this->regionFactory->create()->loadByCode($storedCode, $country);
        $region = $this->regionFactory->create()->loadByCode($alias, $country);

        self::assertNotNull($stored->getId());
        self::assertSame($stored->getId(), $region->getId());
        self::assertSame($storedCode, $region->getCode());
        self::assertSame($stored->getName(), $region->getName());
    }

    /**
     * @return string[][]
     */
    public static function regionAliases(): array
    {
        return [
            'legacy code' => ['DE', 'BY', 'BAY'],
            'full code' => ['DE', 'BY', 'DE-BY'],
            'leading zero' => ['FR', '01', '1'],
            'prefixed numeric code' => ['FR', '01', 'FR-01'],
            'former territory code' => ['IN', 'DH', 'DN'],
            'Madrid community' => ['ES', 'ES-MD', 'Madrid'],
            'Madrid province' => ['ES', 'ES-M', 'M'],
            'Bizkaia' => ['ES', 'ES-BI', 'BI'],
            'Colombian capital' => ['CO', 'CO-DC', 'DC'],
            'French region' => ['FR', 'IDF', 'FR-IDF'],
            'Italian region' => ['IT', '23', 'IT-23'],
            'Latvian municipality' => ['LV', 'LV-111', '111'],
            'stored full code' => ['UA', 'UA-71', '71'],
            'stored suffix' => ['US', 'CA', 'US-CA'],
        ];
    }

    public function testConflictingCountryPrefixDoesNotResolveToLocalSuffix(): void
    {
        self::assertSame('Cagliari', $this->regionFactory->create()->loadByCode('CA', 'IT')->getDefaultName());
        self::assertNull($this->regionFactory->create()->loadByCode('US-CA', 'IT')->getId());
    }

    public function testAddressAndPaymentFiltersUseTheCountryForCodeAliases(): void
    {
        $country = Bootstrap::getObjectManager()->create(Country::class)->loadByCode('DE');
        $id = $this->regionFactory->create()->loadByCode('BW', 'DE')->getId();
        $codes = $country->getRegionCollection()->addRegionCodeFilter('BAW');
        self::assertSame('BW', $codes->getItemById($id)->getCode());
        self::assertSame(1, $codes->getSize());
        foreach (['DE-BW', 'BW', 'BAW', 'Baden-Württemberg'] as $input) {
            $regions = $country->getRegionCollection()->addRegionCodeOrNameFilter($input)->setPageSize(1);
            self::assertSame($id, $regions->getFirstItem()->getId());
        }
        self::assertSame(0, $country->getRegionCollection()->addRegionCodeFilter('AT-BW')->getSize());

        $unscoped = Bootstrap::getObjectManager()->get(CollectionFactory::class)->create();
        self::assertNull($unscoped->addRegionCodeFilter('BAW')->getItemById($id));
    }

    public function testCountryInformationPreservesStoredCodeAndExposesIsoSuffix(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $country = $objectManager->get(CountryInformationAcquirerInterface::class)->getCountryInfo('FR');
        $result = $objectManager->get(DataObjectProcessor::class)->buildOutputDataArray(
            $country,
            CountryInformationInterface::class
        );
        $regions = array_column($result['available_regions'], null, 'code');
        self::assertSame('01', $regions['01']['extension_attributes']['iso_code']);
        self::assertSame('75C', $regions['75C']['extension_attributes']['iso_code']);
    }

    public function testExactNameWinsOverAnAliasInCombinedFilters(): void
    {
        $country = Bootstrap::getObjectManager()->create(Country::class)->loadByCode('ES');
        $regions = $country->getRegionCollection()->addRegionCodeOrNameFilter('Madrid');
        self::assertSame(1, $regions->getSize());
        self::assertSame('ES-M', $regions->getFirstItem()->getCode());
        self::assertSame('ES-MD', $this->regionFactory->create()->loadByCode('Madrid', 'ES')->getCode());
    }

    #[DbIsolation(true)]
    public function testOlderStoresCanResolveIsoCodesBeforeMigratingRegionData(): void
    {
        $region = $this->regionFactory->create()->loadByCode('BY', 'DE');
        $region->setCode('BAY');
        Bootstrap::getObjectManager()->get(RegionResource::class)->save($region);

        $alias = $this->regionFactory->create()->loadByCode('BY', 'DE');
        self::assertSame($region->getId(), $alias->getId());
        self::assertSame('BAY', $alias->getCode());
    }

    #[DbIsolation(true)]
    public function testExactMerchantCodeWinsButAmbiguousAliasDoesNotResolve(): void
    {
        $custom = $this->regionFactory->create();
        $custom->setCountryId('DE')->setCode('BAY')->setDefaultName('Custom region');
        Bootstrap::getObjectManager()->get(RegionResource::class)->save($custom);

        $exact = $this->regionFactory->create()->loadByCode('BAY', 'DE');
        self::assertSame((int)$custom->getId(), (int)$exact->getId());
        self::assertSame('Bayern', $this->regionFactory->create()->loadByCode('BY', 'DE')->getDefaultName());
        self::assertNull($this->regionFactory->create()->loadByCode('DE-BY', 'DE')->getId());

        $country = Bootstrap::getObjectManager()->create(Country::class)->loadByCode('DE');
        $regions = $country->getRegionCollection()->addRegionCodeFilter('BAY');
        self::assertSame([(string)$custom->getId()], $regions->getAllIds());
        $ambiguous = $country->getRegionCollection()->addRegionCodeOrNameFilter('DE-BY')->setPageSize(1);
        self::assertSame(0, $ambiguous->getSize());

        $service = Bootstrap::getObjectManager()->get(CountryInformationAcquirerInterface::class);
        foreach ($service->getCountryInfo('DE')->getAvailableRegions() as $region) {
            if (in_array($region->getCode(), ['BY', 'BAY'], true)) {
                self::assertNull($region->getExtensionAttributes()->getIsoCode());
            }
        }
    }

    public function testLasPalmasAliasPreservesUpsCanaryIslandsDestination(): void
    {
        $region = $this->regionFactory->create()->loadByCode('Las Palmas', 'ES');
        self::assertSame('ES-GC', $region->getCode());

        $request = new RateRequest([
            'orig_country' => 'US',
            'orig_region_code' => 'CA',
            'dest_country_id' => 'ES',
            'dest_region_code' => $region->getCode(),
            'dest_postcode' => '35001',
            'package_weight' => 1,
        ]);
        $carrier = Bootstrap::getObjectManager()->create(UpsCarrier::class);
        $carrier->setRequest($request);
        $rawRequest = (new \ReflectionProperty($carrier, '_rawRequest'))->getValue($carrier);
        self::assertSame('IC', $rawRequest->getDestCountry());
    }
}
