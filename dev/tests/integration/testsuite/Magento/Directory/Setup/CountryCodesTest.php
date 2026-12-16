<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Directory\Setup;

use Magento\Directory\Model\AllowedCountries;
use Magento\Directory\Model\Country;
use Magento\Directory\Model\Region;
use Magento\Directory\Model\ResourceModel\Country\CollectionFactory;
use Magento\Directory\Setup\Patch\Data\AddPuertoRicoAndSouthSudan;
use Magento\Framework\App\ResourceConnection;
use Magento\Store\Model\ScopeInterface;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Verify country availability on installation and when upgrading an existing directory.
 */
class CountryCodesTest extends TestCase
{
    public function testCountryPairsAndDefaultDestinations(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        foreach (['PR' => 'PRI', 'SS' => 'SSD', 'XK' => 'XKX', 'AN' => 'ANT'] as $id => $iso3) {
            $country = $objectManager->create(Country::class)->loadByCode($iso3);
            self::assertSame($id, $country->getId());
            self::assertSame($id, $country->getData('iso2_code'));
        }

        $allowed = $objectManager->get(AllowedCountries::class)->getAllowedCountries();
        self::assertContains('SS', $allowed);
        self::assertContains('XK', $allowed);
        self::assertNotContains('AN', $allowed);
        self::assertNotContains('FX', $allowed);
        self::assertNotContains('PR', $allowed);
        $region = $objectManager->create(Region::class)->loadByCode('PR', 'US');
        self::assertSame('Puerto Rico', $region->getDefaultName());
    }

    #[Config(AllowedCountries::ALLOWED_COUNTRIES_PATH, 'PR', ScopeInterface::SCOPE_STORE, 'default')]
    public function testPuertoRicoCanBeEnabledIndependentlyOfTheUnitedStates(): void
    {
        $countries = Bootstrap::getObjectManager()->get(CollectionFactory::class)->create()->loadByStore('default');
        self::assertSame(['PR'], $countries->getAllIds());
    }

    #[DbIsolation(true)]
    public function testUpgradePreservesExistingCountries(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $resource = $objectManager->get(ResourceConnection::class);
        $table = $resource->getTableName('directory_country');
        $connection = $resource->getConnection();
        $connection->update($table, ['iso3_code' => 'ZZZ'], ['country_id = ?' => 'PR']);
        $connection->delete($table, ['country_id = ?' => 'SS']);

        $objectManager->create(AddPuertoRicoAndSouthSudan::class)->apply();

        self::assertSame('PR', $objectManager->create(Country::class)->loadByCode('ZZZ')->getId());
        self::assertSame('SS', $objectManager->create(Country::class)->loadByCode('SSD')->getId());
    }
}
