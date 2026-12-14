<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\DirectoryGraphQl\Test\Unit\Model\Resolver\Money;

use Magento\Directory\Model\Currency;
use Magento\Directory\Model\CurrencyFactory;
use Magento\DirectoryGraphQl\Model\Resolver\Money\Formatted;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\GraphQl\Model\Query\ContextExtensionInterface;
use Magento\GraphQl\Model\Query\ContextInterface;
use Magento\Store\Model\Store;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

class FormattedTest extends TestCase
{
    /** @var CurrencyFactory&MockObject */
    private CurrencyFactory $currencyFactory;

    /** @var Store&Stub */
    private Store $store;

    /** @var ContextInterface&Stub */
    private ContextInterface $context;

    /** @var Formatted */
    private Formatted $resolver;

    protected function setUp(): void
    {
        $this->currencyFactory = $this->createMock(CurrencyFactory::class);
        $this->store = $this->createStub(Store::class);

        $extension = $this->createStub(ContextExtensionInterface::class);
        $extension->method('getStore')->willReturn($this->store);
        $this->context = $this->createStub(ContextInterface::class);
        $this->context->method('getExtensionAttributes')->willReturn($extension);

        $this->resolver = new Formatted($this->currencyFactory);
    }

    public function testFormatsWithTheMoneyCurrency(): void
    {
        $this->store->method('getCurrentCurrencyCode')->willReturn('USD');
        $this->expectCurrencies(['EUR' => $this->createCurrency(1234.5, '€1,234.50')]);

        $this->assertSame('€1,234.50', $this->resolve(['value' => 1234.5, 'currency' => 'EUR']));
    }

    public function testFallsBackToTheStoreCurrentCurrency(): void
    {
        $this->store->method('getCurrentCurrencyCode')->willReturn('USD');
        $this->expectCurrencies(['USD' => $this->createCurrency(10.0, '$10.00')]);

        $this->assertSame('$10.00', $this->resolve(['value' => 10, 'currency' => null]));
    }

    public function testCastsNumericStringValues(): void
    {
        $this->expectCurrencies(['USD' => $this->createCurrency(10.0, '$10.00')]);

        $this->assertSame('$10.00', $this->resolve(['value' => '10.0000', 'currency' => 'USD']));
    }

    /**
     * @param array|null $value
     */
    #[DataProvider('emptyValueDataProvider')]
    public function testReturnsNullWithoutNumericValue(?array $value): void
    {
        $this->currencyFactory->expects($this->never())->method('create');

        $this->assertNull($this->resolve($value));
    }

    /**
     * @return array
     */
    public static function emptyValueDataProvider(): array
    {
        return [
            'no money' => [null],
            'no value' => [['currency' => 'USD']],
            'null value' => [['value' => null, 'currency' => 'USD']],
            'not numeric value' => [['value' => 'abc', 'currency' => 'USD']],
        ];
    }

    public function testLoadsEachCurrencyOnceUntilStateIsReset(): void
    {
        $currency = $this->createStub(Currency::class);
        $currency->method('formatPrecision')->willReturn('$1.00');
        $model = $this->createMock(Currency::class);
        $model->expects($this->exactly(2))->method('load')->with('USD')->willReturn($currency);
        $this->currencyFactory->expects($this->exactly(2))->method('create')->willReturn($model);

        $this->resolve(['value' => 1, 'currency' => 'USD']);
        $this->resolve(['value' => 2, 'currency' => 'USD']);
        $this->resolver->_resetState();
        $this->resolve(['value' => 3, 'currency' => 'USD']);
    }

    /**
     * Resolve the field for a Money value
     *
     * @param array|null $value
     * @return string|null
     */
    private function resolve(?array $value): ?string
    {
        return $this->resolver->resolve(
            $this->createStub(Field::class),
            $this->context,
            $this->createStub(ResolveInfo::class),
            $value
        );
    }

    /**
     * Currency model formatting the given amount without HTML container
     *
     * @param float $amount
     * @param string $formatted
     * @return Currency&MockObject
     */
    private function createCurrency(float $amount, string $formatted): Currency
    {
        $currency = $this->createMock(Currency::class);
        $currency->expects($this->once())
            ->method('formatPrecision')
            ->with($amount, 2, [], false)
            ->willReturn($formatted);

        return $currency;
    }

    /**
     * Expect each currency code to be created and loaded once
     *
     * @param Currency[] $currencies Loaded currency models by code
     */
    private function expectCurrencies(array $currencies): void
    {
        $models = [];
        foreach ($currencies as $code => $currency) {
            $model = $this->createMock(Currency::class);
            $model->expects($this->once())->method('load')->with($code)->willReturn($currency);
            $models[] = $model;
        }

        $this->currencyFactory->expects($this->exactly(count($models)))
            ->method('create')
            ->willReturnOnConsecutiveCalls(...$models);
    }
}
