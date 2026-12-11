<?php

/**
 * Copyright 2023 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Test\Unit\Currency\Data;

use Magento\Framework\Currency\Data\Currency;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Test for Magento\Framework\Currency\Data\Currency
 */
class CurrencyTest extends TestCase
{
    /**
     * @param float|int|null $value
     * @param array $options
     * @param string $expectedResult
     * @return void
     * @throws \Magento\Framework\Currency\Exception\CurrencyException
     */
    #[DataProvider('optionsDataProvider')]
    public function testToCurrencyWithOptions(float|int|null $value, array $options, string $expectedResult): void
    {
        $currency = new Currency();
        $result = $currency->toCurrency($value, $options);

        $this->assertEquals($expectedResult, $result);
    }

    /**
     * @return array[]
     */
    public static function optionsDataProvider(): array
    {
        return [
            'rightPosition_en_AU' => [
                'value' => 3,
                'options' => [
                    'position' => Currency::RIGHT,
                    'locale' => 'en_AU',
                    'currency' => 'AUD',
                ],
                'expectedResult' => '3.00$',
            ],
            'leftPosition_en_AU' => [
                'value' => 3,
                'options' => [
                    'position' => Currency::LEFT,
                    'locale' => 'en_AU',
                    'currency' => 'AUD',
                ],
                'expectedResult' => '$3.00',
            ],
            'defaultPosition_en_AU' => [
                'value' => 22,
                'options' => [
                    'locale' => 'en_AU',
                    'currency' => 'AUD',
                ],
                'expectedResult' => '$22.00',
            ],

            'rightPosition_CUST_en_US' => [
                'value' => 12,
                'options' => [
                    'position' => Currency::RIGHT,
                    'locale' => 'en_US',
                    'symbol' => 'CUST',
                ],
                'expectedResult' => '12.00CUST',
            ],
            'leftPosition_CUST_en_US' => [
                'value' => 12,
                'options' => [
                    'position' => Currency::LEFT,
                    'locale' => 'en_US',
                    'symbol' => 'CUST',
                ],
                'expectedResult' => 'CUST12.00',
            ],
            'rightPosition_CUST_with_space_zu_ZA' => [
                'value' => 12,
                'options' => [
                    'position' => Currency::RIGHT,
                    'locale' => 'zu_ZA',
                    'symbol' => 'CUST',
                ],
                'expectedResult' => '12.00 CUST',
            ],
            'leftPosition_CUST_with_space_zu_ZA' => [
                'value' => 12,
                'options' => [
                    'position' => Currency::LEFT,
                    'locale' => 'zu_ZA',
                    'symbol' => 'CUST',
                ],
                'expectedResult' => 'CUST 12.00',
            ],
            'precisionIsGreaterThanZero' => [
                'value' => 12.16,
                'options' => [
                    'locale' => 'en_US',
                    'currency' => 'USD',
                    'precision'=> 1,
                ],
                'expectedResult' => '$12.2',
            ],
            'precisionIsZero' => [
                'value' => 12.16,
                'options' => [
                    'locale' => 'en_US',
                    'currency' => 'USD',
                    'precision'=> 0,
                ],
                'expectedResult' => '$12',
            ],
            'arMaMad' => [
                'value' => 3,
                'options' => [
                    'locale' => 'ar_MA',
                    'currency' => 'MAD',
                ],
                'expectedResult' => "\u{200F}3,00\u{00A0}\u{062F}.\u{0645}.\u{200F}",
            ],
        ];
    }

    /**
     * MAD must resolve its display symbol from the Moroccan locale.
     *
     * @return void
     * @throws \Magento\Framework\Currency\Exception\CurrencyException
     */
    public function testGetSymbolForMad(): void
    {
        $currency = new Currency();

        $this->assertSame("\u{062F}.\u{0645}.\u{200F}", $currency->getSymbol('MAD', 'ar_MA'));
    }
}
