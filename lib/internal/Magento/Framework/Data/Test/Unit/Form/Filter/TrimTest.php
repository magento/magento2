<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Data\Test\Unit\Form\Filter;

use Magento\Framework\Data\Form\Filter\Trim;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;
use Stringable;

class TrimTest extends TestCase
{
    /**
     * @param array $value
     * @return void
     */
    #[DataProvider('arrayValueDataProvider')]
    public function testInputFilterWithArrayValue(array $value): void
    {
        $filter = new Trim();

        self::assertSame('', $filter->inputFilter($value));
        self::assertSame('', $filter->inputFilter(null));
        self::assertSame('a', $filter->inputFilter(' a '));
        self::assertSame('', $filter->inputFilter(''));
        self::assertSame("\ta\t", $filter->inputFilter(" \ta\t "));
        self::assertSame('42', $filter->inputFilter(42));
        self::assertSame('1.5', $filter->inputFilter(1.5));
        self::assertSame('1', $filter->inputFilter(true));
        self::assertSame('', $filter->inputFilter(false));
    }

    /**
     * @return void
     */
    public function testInputFilterWithObjectValue(): void
    {
        $filter = new Trim();

        self::assertSame('', $filter->inputFilter(new stdClass()));
        $stringable = new class implements Stringable {
            /**
             * @return string
             */
            public function __toString(): string
            {
                return ' a ';
            }
        };
        self::assertSame('a', $filter->inputFilter($stringable));
    }

    /**
     * @return array
     */
    public static function arrayValueDataProvider(): array
    {
        return [
            'empty' => [[]],
            'indexed' => [['x']],
            'associative' => [['name' => 'x']],
            'nested' => [[['x']]],
        ];
    }
}
