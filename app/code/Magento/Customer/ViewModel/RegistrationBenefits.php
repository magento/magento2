<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Customer\ViewModel;

use Magento\Customer\Model\RegistrationBenefits\Sanitizer;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Supplies merchant-authored registration copy on every storefront page except checkout.
 */
class RegistrationBenefits implements ArgumentInterface
{
    private const XML_PATH = 'customer/create_account/registration_benefits';

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param Http $request
     * @param Sanitizer $sanitizer
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly Http $request,
        private readonly Sanitizer $sanitizer
    ) {
    }

    /**
     * Return formatting-only HTML, or an empty string to use the theme's default.
     *
     * @return string
     */
    public function getHtml(): string
    {
        if ($this->isCheckout()) {
            return '';
        }

        $value = (string) $this->scopeConfig->getValue(self::XML_PATH, ScopeInterface::SCOPE_STORE);

        return $this->sanitizer->ensureSafe($value);
    }

    /**
     * Checkout pages of any module (one-page, multishipping, third-party), but not the cart.
     *
     * @return bool
     */
    private function isCheckout(): bool
    {
        $action = strtolower((string) $this->request->getFullActionName());

        return str_contains($action, 'checkout') && !str_starts_with($action, 'checkout_cart_');
    }
}
