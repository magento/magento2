<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Data\Test\Unit\Form\Filter;

use Magento\Framework\Data\Form\Filter\Date;
use Magento\Framework\Locale\ResolverInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Test for the date filter of form values.
 */
class DateTest extends TestCase
{
    /**
     * The input filter returns the date in the internal format, written with Latin digits in every locale.
     *
     * @param string $locale
     * @param string $format
     * @param string $value
     * @return void
     */
    #[DataProvider('inputFilterDataProvider')]
    public function testInputFilterReturnsInternalFormat(string $locale, string $format, string $value): void
    {
        $this->assertSame('1990-05-17', $this->createFilter($locale, $format)->inputFilter($value));
    }

    /**
     * @return array
     */
    public static function inputFilterDataProvider(): array
    {
        return [
            'en_US' => ['en_US', 'M/d/yy', '05/17/1990'],
            'de_DE' => ['de_DE', 'dd.MM.yy', '17.05.1990'],
            'ar_EG, arabic-indic digits' => ['ar_EG', 'd/M/y', '17/05/1990'],
            'fa_IR, persian digits' => ['fa_IR', 'y/M/d', '1990/05/17'],
            'bn_BD, bengali digits' => ['bn_BD', 'd/M/yy', '17/05/1990'],
        ];
    }

    /**
     * The output filter keeps writing the date the way the locale does.
     *
     * @return void
     */
    public function testOutputFilterReturnsLocalizedDate(): void
    {
        $this->assertSame('17.05.90', $this->createFilter('de_DE', 'dd.MM.yy')->outputFilter('1990-05-17'));
    }

    /**
     * An empty value is returned as it is.
     *
     * @return void
     */
    public function testEmptyValueIsNotFiltered(): void
    {
        $filter = $this->createFilter('ar_EG', 'd/M/y');

        $this->assertSame('', $filter->inputFilter(''));
        $this->assertNull($filter->outputFilter(null));
    }

    /**
     * Create the filter for a locale and the date format of that locale
     *
     * @param string $locale
     * @param string $format
     * @return Date
     */
    private function createFilter(string $locale, string $format): Date
    {
        $localeResolver = $this->createMock(ResolverInterface::class);
        $localeResolver->method('getLocale')->willReturn($locale);

        return new Date($format, $localeResolver);
    }
}
