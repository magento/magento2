<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */

declare(strict_types=1);

namespace Magento\SalesRule\Test\Unit\Model\Data\FreeShipping;

use InvalidArgumentException;
use Magento\Framework\Phrase;
use Magento\SalesRule\Api\Data\RuleInterface;
use Magento\SalesRule\Model\Data\FreeShipping\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class ValidatorTest extends TestCase
{
    /**
     * @var Validator
     */
    private Validator $validator;

    protected function setUp(): void
    {
        $this->validator = new Validator();
    }

    #[DataProvider('validValueProvider')]
    public function testIsValidAcceptsValue(string|int|null $value): void
    {
        $this->assertTrue($this->validator->isValid($this->createRule($value)));
        $this->assertSame([], $this->validator->getMessages());
    }

    /**
     * @return array
     */
    public static function validValueProvider(): array
    {
        return [
            'not set' => [null],
            'empty' => [''],
            'numeric string' => ['2'],
            'integer' => [1],
            'none' => [RuleInterface::FREE_SHIPPING_NONE],
            'matching items only' => [RuleInterface::FREE_SHIPPING_MATCHING_ITEMS_ONLY],
            'free with matching items' => [RuleInterface::FREE_SHIPPING_WITH_MATCHING_ITEMS],
        ];
    }

    #[DataProvider('invalidValueProvider')]
    public function testIsValidRejectsValue(string $value): void
    {
        $this->assertFalse($this->validator->isValid($this->createRule($value)));
        $messages = $this->validator->getMessages();
        $this->assertCount(1, $messages);
        $this->assertInstanceOf(Phrase::class, $messages[0]);
        $this->assertSame('Invalid value of "%value" provided for the %fieldName field.', $messages[0]->getText());
        $this->assertSame(
            ['fieldName' => 'simple_free_shipping', 'value' => $value],
            $messages[0]->getArguments()
        );
    }

    /**
     * @return array
     */
    public static function invalidValueProvider(): array
    {
        return [
            'unknown constant' => ['BOGUS'],
            'lower case constant' => ['free_with_matching_items'],
        ];
    }

    public function testIsValidRequiresRule(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->validator->isValid(new \stdClass());
    }

    /**
     * Create a rule that returns the given free shipping value
     *
     * @param string|int|null $value
     * @return RuleInterface
     */
    private function createRule(string|int|null $value): RuleInterface
    {
        $rule = $this->createStub(RuleInterface::class);
        $rule->method('getSimpleFreeShipping')->willReturn($value);
        return $rule;
    }
}
