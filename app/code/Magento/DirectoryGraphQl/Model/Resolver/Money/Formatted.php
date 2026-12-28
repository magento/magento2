<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\DirectoryGraphQl\Model\Resolver\Money;

use Magento\Directory\Model\Currency;
use Magento\Directory\Model\CurrencyFactory;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\GraphQl\Model\Query\ContextInterface;

/**
 * Resolves Money.formatted: the value formatted with the rules of the Money currency and the store locale
 *
 * The currency of the Money object is used as is, even without exchange rate from the base currency, so that amounts
 * stored in another currency (orders, base amounts) keep their own symbol. The store current currency is used only
 * when the Money object has no currency. The locale is the one set for the requested store by the GraphQL request.
 */
class Formatted implements ResolverInterface, ResetAfterRequestInterface
{
    /**
     * @var Currency[] Currency models by currency code
     */
    private array $currencies = [];

    /**
     * @param CurrencyFactory $currencyFactory
     */
    public function __construct(
        private readonly CurrencyFactory $currencyFactory
    ) {
    }

    /**
     * @inheritdoc
     *
     * @param Field $field
     * @param ContextInterface $context
     * @param ResolveInfo $info
     * @param array|null $value
     * @param array|null $args
     * @return string|null
     */
    public function resolve(
        Field $field,
        $context,
        ResolveInfo $info,
        ?array $value = null,
        ?array $args = null
    ): ?string {
        if (!isset($value['value']) || !is_numeric($value['value'])) {
            return null;
        }

        $currencyCode = $value['currency'] ?? null;
        if (!is_string($currencyCode) || $currencyCode === '') {
            $currencyCode = (string) $context->getExtensionAttributes()->getStore()->getCurrentCurrencyCode();
        }

        return $this->getCurrency($currencyCode)->formatPrecision(
            (float) $value['value'],
            PriceCurrencyInterface::DEFAULT_PRECISION,
            [],
            false
        );
    }

    /**
     * @inheritdoc
     */
    public function _resetState(): void
    {
        $this->currencies = [];
    }

    /**
     * Get the currency model of a currency code
     *
     * @param string $currencyCode
     * @return Currency
     */
    private function getCurrency(string $currencyCode): Currency
    {
        if (!isset($this->currencies[$currencyCode])) {
            $this->currencies[$currencyCode] = $this->currencyFactory->create()->load($currencyCode);
        }

        return $this->currencies[$currencyCode];
    }
}
