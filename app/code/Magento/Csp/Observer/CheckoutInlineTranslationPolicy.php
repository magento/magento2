<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Csp\Observer;

use Magento\Csp\Model\Collector\DynamicCollector;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Translate\InlineInterface;

/**
 * Allow inline scripts on the checkout page when inline translation is enabled.
 *
 * Lives in Magento_Csp so that the checkout keeps working when Magento_Csp is disabled.
 */
class CheckoutInlineTranslationPolicy implements ObserverInterface
{
    /**
     * @param InlineInterface $inlineTranslate
     * @param DynamicCollector $dynamicCollector
     */
    public function __construct(
        private readonly InlineInterface $inlineTranslate,
        private readonly DynamicCollector $dynamicCollector
    ) {
    }

    /**
     * Add an unsafe-inline script-src policy for the checkout page when inline translation is allowed
     *
     * @param Observer $observer
     * @return void
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function execute(Observer $observer): void
    {
        if (!$this->inlineTranslate->isAllowed()) {
            return;
        }

        $this->dynamicCollector->add(
            new FetchPolicy('script-src', false, [], [], true, true, false, [], [])
        );
    }
}
