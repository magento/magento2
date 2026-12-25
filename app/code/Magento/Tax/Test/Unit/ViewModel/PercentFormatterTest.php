<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Tax\Test\Unit\ViewModel;

use Magento\Framework\Locale\ResolverInterface;
use Magento\Tax\ViewModel\PercentFormatter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Test for the formatter of a tax rate percent.
 */
class PercentFormatterTest extends TestCase
{
    /**
     * @param string $locale
     * @param float|string|null $percent
     * @param string $expected
     * @return void
     */
    #[DataProvider('formatDataProvider')]
    public function testFormat(string $locale, $percent, string $expected): void
    {
        $localeResolver = $this->createMock(ResolverInterface::class);
        $localeResolver->method('getLocale')->willReturn($locale);

        $this->assertSame($expected, (new PercentFormatter($localeResolver))->format($percent));
    }

    /**
     * @return array
     */
    public static function formatDataProvider(): array
    {
        return [
            'decimal comma' => ['de_DE', '50.1000', '50,1'],
            'decimal comma, float' => ['de_DE', 50.1, '50,1'],
            'decimal point' => ['en_US', '8.2500', '8.25'],
            'four decimals' => ['de_DE', '7.1234', '7,1234'],
            'whole number' => ['de_DE', '19.0000', '19'],
            'zero' => ['de_DE', 0, '0'],
        ];
    }
}
