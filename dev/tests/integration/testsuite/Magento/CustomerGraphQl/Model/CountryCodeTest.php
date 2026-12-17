<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\CustomerGraphQl\Model;

use Magento\Directory\Model\AllowedCountries;
use Magento\Framework\App\Area;
use Magento\Framework\GraphQl\Schema\Type\TypeRegistry;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Check that the GraphQL address contract supports Directory country codes.
 */
#[AppArea(Area::AREA_GRAPHQL)]
class CountryCodeTest extends TestCase
{
    public function testAddressCountryCodesRoundTrip(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $types = $objectManager->get(TypeRegistry::class);
        $input = $types->get('CustomerAddressInput')->getField('country_code')->getType();
        $output = $types->get('CustomerAddress')->getField('country_code')->getType();
        $countries = $objectManager->get(AllowedCountries::class)->getAllowedCountries();

        // Also cover opt-in Puerto Rico and historical Netherlands Antilles addresses.
        foreach (array_merge($countries, ['PR', 'AN']) as $code) {
            self::assertSame($code, $output->serialize($input->parseValue($code)));
        }
    }
}
