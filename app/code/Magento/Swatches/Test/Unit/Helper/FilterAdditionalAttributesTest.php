<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Swatches\Test\Unit\Helper;

use Magento\Framework\App\PageCache\Identifier;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Swatches\Helper\Data;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FilterAdditionalAttributesTest extends TestCase
{
    /**
     * Test params filter
     *
     * @param array $params
     * @param array $expected
     * @return void
     */
    #[DataProvider('paramsDataProvider')]
    public function testFilterAdditionalAttributes(array $params, array $expected): void
    {
        $objectManager = new ObjectManager($this);
        $objectManager->prepareObjectManager();
        $helper = $objectManager->getObject(
            Data::class,
            ['pageIdentifier' => $this->createPartialMock(Identifier::class, [])]
        );

        $this->assertSame($expected, $helper->filterAdditionalAttributes($params));
    }

    /**
     * @return array
     */
    public static function paramsDataProvider(): array
    {
        $toolbarParams = [
            'p' => '2',
            'product_list_limit' => '24',
            'product_list_order' => 'price',
            'product_list_dir' => 'desc',
            'product_list_mode' => 'list',
        ];

        return [
            'no params' => [[], []],
            'category ID' => [['id' => '21'], []],
            'empty params' => [['color' => '', 'foo' => ''], []],
            'toolbar params' => [$toolbarParams, []],
            'marketing params' => [['gclid' => 'abc', 'utm_source' => 'x'], []],
            'other params' => [
                $toolbarParams + ['color' => '50', 'size' => ['5'], 'zero' => '0', 'mycx' => '1', 7 => '1'],
                ['color' => '50', 'size' => ['5'], 'zero' => '0', 'mycx' => '1', 7 => '1'],
            ],
        ];
    }
}
