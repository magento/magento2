<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Customer\ViewModel;

use HTMLPurifier;
use HTMLPurifier_Config;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Supplies merchant-authored registration copy on explicitly supported storefront pages.
 */
class RegistrationBenefits implements ArgumentInterface
{
    private const PAGES = [
        'customer_account_login',
        'customer_account_create',
        'checkout_cart_index',
        'catalog_product_view',
        'catalog_category_view',
        'catalogsearch_result_index',
        'cms_index_index',
        'cms_page_view',
    ];

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param Http $request
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly Http $request
    ) {
    }

    /**
     * Return formatting-only HTML, or an empty string to use the theme's default.
     */
    public function getHtml(): string
    {
        if (!in_array($this->request->getFullActionName(), self::PAGES, true)) {
            return '';
        }

        $value = trim((string) $this->scopeConfig->getValue(
            'customer/create_account/registration_benefits',
            ScopeInterface::SCOPE_STORE
        ));
        if ($value === '') {
            return '';
        }

        $config = HTMLPurifier_Config::createDefault();
        $config->set('HTML.Allowed', 'p,br,ul,ol,li,strong,em');
        $config->set('Cache.DefinitionImpl', null);

        return trim((new HTMLPurifier($config))->purify($value));
    }
}
