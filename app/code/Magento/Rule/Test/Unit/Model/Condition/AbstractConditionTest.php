<?php
/**
 * Copyright 2013 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Rule\Test\Unit\Model\Condition;

use Magento\Framework\Model\AbstractModel;
use Magento\Rule\Model\Condition\AbstractCondition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;

class AbstractConditionTest extends TestCase
{
    /**
     * @var AbstractCondition|MockObject
     */
    protected $_condition;

    protected function setUp(): void
    {
        $this->_condition = $this->createPartialMock(AbstractCondition::class, ['getInputType']);
    }

    public function testGetjointTables()
    {
        $this->_condition->setAttribute('category_ids');
        $this->assertEquals([], $this->_condition->getTablesToJoin());
        $this->_condition->setAttribute('gdsjkfghksldjfg');
        $this->assertEmpty($this->_condition->getTablesToJoin());
    }

    public function testGetMappedSqlField()
    {
        $this->_condition->setAttribute('category_ids');
        $this->assertEquals('category_ids', $this->_condition->getMappedSqlField());
    }

    /**
     * @return array
     */
    public static function validateAttributeDataProvider()
    {
        return [
            // value, operator, valueForValidate, expectedResult
            [1, '==', new \stdClass(), false],
            [new \stdClass(), '==', new \stdClass(), false],

            [1, '==', 1, true],
            [0, '==', 1, false],
            ['0', '==', 1, false],
            ['1', '==', 1, true],
            ['x', '==', 'x', true],
            ['x', '==', 0, false],
            [null, '==', 0, false],
            [null, '==', 0.00, false],

            // Test cases for strict equality with leading zeros
            ['0123', '===', '123', false],
            ['000123', '===', '123', false],
            ['123', '===', '0123', false],
            ['123', '===', '000123', false],
            ['0123', '===', '0123', true],

            // Test cases for strict equality with different numeric types
            [0123, '===', '0123', false],
            ['123', '===', 0123, false],
            [0123, '===', 0123, true],

            [1, '!=', 1, false],
            [0, '!=', 1, true],
            ['0', '!=', 1, true],
            ['1', '!=', 1, false],
            ['x', '!=', 'x', false],
            ['x', '!=', 0, true],

            [1, '==', [1], true],
            [1, '!=', [1], false],
            [1, '==', [3, 1, 5], false],
            [1, '!=', [1, 5], true],

            [[1,2,3], '==', '1,2,3', false],
            [[1], '==', 1, false],

            // Note: validated value is on the right, so read expression in the array from right to left
            // e.g.: 1, <=, 0 actually is 0 <= 1.
            [1, '>', 1, false],
            [1, '<=', 1, true],
            [1, '<=', '1', true],
            [1, '<=', 0, true],
            [0, '>', [1], false],

            [1, '<', 1, false],
            [1, '>=', 1, true],
            [1, '>=', '1', true],
            [1, '>=', 0, false],
            [0, '<', [1], false],

            [[1], '!{}', [], false],
            [[1], '!{}', [1], false],
            [[1], '!{}', [0], false],
        ];
    }

    /**
     * @param $existingValue
     * @param $operator
     * @param $valueForValidate
     * @param $expectedResult
     */
    #[DataProvider('validateAttributeDataProvider')]
    public function testValidateAttribute($existingValue, $operator, $valueForValidate, $expectedResult)
    {
        $this->_condition->setOperator($operator);
        $this->_condition->setData('value_parsed', $existingValue);
        $this->assertEquals(
            $expectedResult,
            $this->_condition->validateAttribute($valueForValidate),
            "Failed asserting that "
            . var_export($existingValue, true)
            . $operator
            . var_export($valueForValidate, true)
        );
    }

    /**
     * @param $existingValue
     * @param $operator
     * @param $valueForValidate
     * @param $expectedResult
     */
    #[DataProvider('validateAttributeDataProvider')]
    public function testValidate($existingValue, $operator, $valueForValidate, $expectedResult)
    {
        $objectMock = $this->createPartialMock(
            AbstractModel::class,
            ['hasData', 'load', 'getId', 'getData']
        );
        $objectMock->expects($this->once())
            ->method('hasData')
            ->willReturn(false);
        $objectMock->expects($this->once())
            ->method('getId')
            ->willReturn(7);
        $objectMock->expects($this->once())
            ->method('load')
            ->with(7);
        $objectMock->expects($this->once())
            ->method('getData')
            ->willReturn($valueForValidate);

        $this->_condition->setOperator($operator);
        $this->_condition->setData('value_parsed', $existingValue);
        $this->assertEquals(
            $expectedResult,
            $this->_condition->validate($objectMock),
            "Failed asserting that "
            . var_export($existingValue, true)
            . $operator
            . var_export($valueForValidate, true)
        );
    }

    /**
     * @return array
     */
    public static function validateAttributeArrayInputTypeDataProvider()
    {
        return [
            // value, operator, valueForValidate, expectedResult, inputType
            [[1, 2, 3], '==', [2, 1, 3], true, 'multiselect'],
            [[1, 2], '==', [2, 3], true, 'multiselect'],
            [[1, 1, 3], '==', [2, 4], false, 'multiselect'],
            [[1, 2], '!=', [2, 3], false, 'multiselect'],
            [[1, 2], '!=', 1, false, 'multiselect'],

            [[1, 2, 3], '{}', '1', true, 'grid'],
            [[1, 2, 3], '{}', '8', false, 'grid'],
            [[1, 2, 3], '{}', 5, false, 'grid'],
            [[1, 2, 3], '{}', [2, 3, 4], true, 'grid'],
            [[1, 2, 3], '{}', [4], false, 'grid'],
            [[3], '{}', [], false, 'grid'],
            [1, '{}', 1, false, 'grid'],
            [1, '!{}', [1, 2, 3], false, 'grid'],
            [1, '!{}', [], false, 'grid'],
            [[1], '!{}', [], false, 'grid'],
            [[1], '{}', null, false, 'grid'],
            [null, '{}', null, true, 'input'],
            [null, '!{}', null, false, 'input'],
            [null, '{}', [1], false, 'input'],

            [[1, 2, 3], '()', 1, true, 'select'],
            [[1, 2, 3], '!()', 1, false, 'select'],
            [[1], '()', 3, false, 'select'],
            [[1], '!()', 3, true, 'select'],
            [3, '()', 3, false, 'select'],
            [[3], '()', [3], true, 'select'],
            [3, '()', [3], false, 'select'],

        ];
    }

    /**
     * @param $existingValue
     * @param $operator
     * @param $valueForValidate
     * @param $expectedResult
     * @param $inputType
     */
    #[DataProvider('validateAttributeArrayInputTypeDataProvider')]
    public function testValidateArrayOperatorType(
        $existingValue,
        $operator,
        $valueForValidate,
        $expectedResult,
        $inputType
    ) {
        $this->_condition->setOperator($operator);
        $this->_condition->setData('value_parsed', $existingValue);
        $this->_condition->getDefaultOperatorInputByType();
        $this->_condition
            ->expects($this->any())
            ->method('getInputType')
            ->willReturn($inputType);

        $this->assertEquals(
            $expectedResult,
            $this->_condition->validateAttribute($valueForValidate),
            "Failed asserting that "
            . var_export($existingValue, true)
            . $operator
            . var_export($valueForValidate, true)
        );
    }

    public function testGetValueParsed()
    {
        $value = [1, 2, 3, 4, 5, 6, 7, 8, 9];
        $this->_condition->setValue(['1,2,3,4,5,6,7,8,9']);
        $this->_condition->setOperator('()');
        $this->assertEquals($value, $this->_condition->getValueParsed());
    }

    #[DataProvider('membershipDataProvider')]
    public function testMembershipValues(array $values, $validatedValue, string $operator, bool $expected): void
    {
        $this->_condition->method('getInputType')->willReturn('grid');
        $this->_condition->setOperator($operator);
        $this->_condition->setData('value_parsed', $values);

        // Invalid UTF-8 patterns also warn in the existing per-value comparison.
        set_error_handler(static fn (): bool => true, E_WARNING);
        try {
            self::assertSame($expected, $this->_condition->validateAttribute($validatedValue));
        } finally {
            restore_error_handler();
        }
    }

    public static function membershipDataProvider(): iterable
    {
        $cases = [
            'empty list' => [[], 'sku', false],
            'empty list invalid UTF-8' => [[], "\xff", false],
            'text miss' => [['other', 'another'], 'sku', false],
            'numeric miss' => [['1', '2'], '3', false],
            'different case text hit' => [['other', 'sKu'], 'SKU', true],
            'case' => [['other', 'SKU'], 'sku', true],
            'unicode case' => [['ÄBC'], 'äbc', true],
            'quoted pattern' => [['a.b~c'], 'a.b~c', true],
            'empty string' => [[''], '', true],
            'empty string last' => [['other', ''], '', true],
            'empty string first' => [['', 'other'], '', true],
            'null with empty string last' => [['other', ''], null, true],
            'null with empty string first' => [['', 'other'], null, true],
            'false with empty string last' => [['other', ''], false, true],
            'false with empty string first' => [['', 'other'], false, true],
            'empty string with false last' => [['other', false], '', true],
            'empty string with false first' => [[false, 'other'], '', true],
            'null with false last' => [['other', false], null, true],
            'null with false first' => [[false, 'other'], null, true],
            'false last' => [['other', false], false, true],
            'false first' => [[false, 'other'], false, true],
            'null validated' => [[''], null, true],
            'null listed' => [[null], '', true],
            'boolean true' => [['1'], true, true],
            'boolean false' => [[''], false, true],
            'boolean false versus zero' => [[0], false, false],
            'boolean listed' => [[true], 7, false],
            'integer' => [['7'], 7, true],
            'float' => [['7.5'], 7.5, true],
            'positive infinity' => [['inf'], INF, true],
            'negative infinity' => [['-inf'], -INF, true],
            'not a number' => [['NAN'], NAN, true],
            'zero' => [['0'], 0, true],
            'leading zeros validated' => [['7'], '007', false],
            'leading zeros listed' => [['007'], '7', false],
            'leading zeros later exact match' => [['7', '007'], '007', true],
            'leading zeros equal' => [['007'], '007', true],
            'exponent validated' => [['10'], '1e1', true],
            'exponent listed' => [['1e1'], '10', true],
            'numeric whitespace' => [['10'], ' 10 ', true],
            'numeric line break' => [['10'], "\n10", true],
            'numeric carriage return' => [['10'], "10\r", true],
            'validated line break' => [["a\nb"], "a\nb", true],
            'validated carriage return' => [["a\rb"], "a\rb", true],
            'listed line break' => [["sku\nother"], 'sku', false],
            'listed line break later match' => [["sku\nother", 'SKU'], 'sku', true],
            'listed carriage return' => [["sku\rother"], 'sku', false],
            'listed carriage return later match' => [["sku\rother", 'SKU'], 'sku', true],
            'listed trailing newline' => [["sku\n"], 'sku', true],
            'invalid UTF-8 before match' => [["\xff", 'SKU'], 'sku', true],
            'invalid UTF-8 validated' => [['sku'], "\xff", false],
            'array validated match' => [['sku', 'other'], ['sku'], true],
            'array validated miss' => [['sku'], ['other'], false],
        ];
        foreach ($cases as $name => [$values, $validatedValue, $matches]) {
            yield $name . ' in' => [$values, $validatedValue, '()', $matches];
            yield $name . ' not in' => [$values, $validatedValue, '!()', !$matches];
        }
    }

    #[DataProvider('membershipOperatorDataProvider')]
    public function testNumericMissSkipsPerValueRegularExpressions(string $operator, bool $expected): void
    {
        $this->_condition->method('getInputType')->willReturn('grid');
        $this->_condition->setOperator($operator);
        $this->_condition->setData('value_parsed', ['other', "\xff"]);
        preg_match('//u', '');

        self::assertSame($expected, $this->_condition->validateAttribute(42));
        self::assertSame(PREG_NO_ERROR, preg_last_error());
    }

    #[DataProvider('membershipOperatorDataProvider')]
    public function testMembershipHonorsComparisonOverride(string $operator, bool $expected): void
    {
        $condition = $this->createPartialMock(AbstractCondition::class, ['getInputType', '_compareValues']);
        $condition->method('getInputType')->willReturn('grid');
        $condition->setOperator($operator);
        $condition->setData('value_parsed', ['other']);
        $condition->expects($this->exactly(2))->method('_compareValues')->with('sku', 'other')->willReturn(true);

        self::assertSame(!$expected, $condition->validateAttribute('sku'));
        self::assertSame(!$expected, $condition->validateAttribute('sku'));
    }

    #[DataProvider('membershipOperatorDataProvider')]
    public function testTextMissSkipsPerValueComparison(string $operator, bool $expected): void
    {
        $condition = $this->createPartialMock(AbstractCondition::class, ['_compareValues']);
        $condition->setOperator($operator);
        $condition->setData('value_parsed', ['other', 'another']);
        // Enable the base-comparison path so the mock can observe calls without disabling the precheck.
        $guard = new ReflectionProperty(AbstractCondition::class, 'usesDefaultValueComparison');
        $guard->setValue($condition, true);
        $condition->expects($this->never())->method('_compareValues');

        self::assertSame($expected, $condition->validateAttribute('sku'));
    }

    #[DataProvider('membershipOperatorDataProvider')]
    public function testLateTextHitSkipsPerValueComparison(string $operator, bool $expectedOnMiss): void
    {
        $condition = $this->createPartialMock(AbstractCondition::class, ['_compareValues']);
        $condition->setOperator($operator);
        $condition->setData('value_parsed', array_merge(array_fill(0, 499, 'other'), ['SKU']));
        // Enable the base-comparison path so the mock can observe calls without disabling the precheck.
        $guard = new ReflectionProperty(AbstractCondition::class, 'usesDefaultValueComparison');
        $guard->setValue($condition, true);
        $condition->expects($this->never())->method('_compareValues');

        self::assertSame(!$expectedOnMiss, $condition->validateAttribute('sku'));
    }

    #[DataProvider('membershipOperatorDataProvider')]
    public function testLateNumericHitSkipsPerValueComparison(string $operator, bool $expectedOnMiss): void
    {
        $condition = $this->createPartialMock(AbstractCondition::class, ['_compareValues']);
        $condition->setOperator($operator);
        $condition->setData('value_parsed', range(1, 500));
        // Enable the base-comparison path so the mock can observe calls without disabling the precheck.
        $guard = new ReflectionProperty(AbstractCondition::class, 'usesDefaultValueComparison');
        $guard->setValue($condition, true);
        $condition->expects($this->once())->method('_compareValues')->with(500, 500)->willReturn(true);

        self::assertSame(!$expectedOnMiss, $condition->validateAttribute(500));
    }

    #[DataProvider('membershipOperatorDataProvider')]
    public function testMembershipFollowsChangedValues(string $operator, bool $expectedOnMiss): void
    {
        $this->_condition->method('getInputType')->willReturn('grid');
        $this->_condition->setOperator($operator);
        $lists = [
            [['other', 'another'], false],
            [['other', 'sku'], true],
            [['other', 'another'], false],
            [[null, 'sku'], true],
            [['other'], false],
        ];
        foreach ($lists as [$values, $matches]) {
            $this->_condition->setData('value_parsed', $values);
            $expected = $matches ? !$expectedOnMiss : $expectedOnMiss;
            self::assertSame($expected, $this->_condition->validateAttribute('sku'));
            self::assertSame($expected, $this->_condition->validateAttribute('SKU'));
        }
    }

    #[DataProvider('membershipOperatorDataProvider')]
    public function testEmptyMembershipDoesNotEvaluateInvalidPattern(string $operator, bool $expected): void
    {
        $this->_condition->setOperator($operator);
        $this->_condition->setData('value_parsed', []);
        preg_match('//u', '');

        self::assertSame($expected, $this->_condition->validateAttribute("\xff"));
        self::assertSame(PREG_NO_ERROR, preg_last_error());
    }

    public static function membershipOperatorDataProvider(): array
    {
        return [
            'in' => ['()', false],
            'not in' => ['!()', true],
        ];
    }
}
