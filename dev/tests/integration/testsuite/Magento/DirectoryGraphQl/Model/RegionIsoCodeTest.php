<?php
/**
 * Copyright © Mage-OS. All rights reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\DirectoryGraphQl\Model;

use Magento\Framework\App\Area;
use Magento\Framework\GraphQl\Query\Fields;
use Magento\Framework\GraphQl\Query\QueryParser;
use Magento\Framework\GraphQl\Query\QueryProcessor;
use Magento\Framework\GraphQl\Schema\SchemaGeneratorInterface;
use Magento\GraphQl\Model\Query\ContextFactoryInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Clients can request ISO suffixes without losing the stored region code.
 */
#[AppArea(Area::AREA_GRAPHQL)]
class RegionIsoCodeTest extends TestCase
{
    public function testAvailableRegionsIncludeNullableIsoCode(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $query = $objectManager->get(QueryParser::class)->parse(
            '{ de: country(id: "DE") { available_regions { code iso_code } }
               ua: country(id: "UA") { available_regions { code iso_code } }
               us: country(id: "US") { available_regions { code iso_code } } }'
        );
        $objectManager->get(Fields::class)->setQuery($query);
        $result = $objectManager->get(QueryProcessor::class)->process(
            $objectManager->get(SchemaGeneratorInterface::class)->generate(),
            $query,
            $objectManager->get(ContextFactoryInterface::class)->create()
        );

        self::assertArrayNotHasKey('errors', $result);
        $germany = array_column($result['data']['de']['available_regions'], 'iso_code', 'code');
        self::assertSame('BY', $germany['BY']);
        self::assertSame('BW', $germany['BW']);
        self::assertSame('NW', $germany['NW']);
        $ukraine = array_column($result['data']['ua']['available_regions'], 'iso_code', 'code');
        self::assertSame('71', $ukraine['UA-71']);
        $us = array_column($result['data']['us']['available_regions'], 'iso_code', 'code');
        self::assertSame('CA', $us['CA']);
        self::assertNull($us['AE']);
    }
}
