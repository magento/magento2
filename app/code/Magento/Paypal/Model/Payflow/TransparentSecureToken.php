<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Paypal\Model\Payflow;

use Magento\Framework\Session\SessionManager;
use Magento\Paypal\Model\Payflow\Service\Request\SecureToken;
use Magento\Quote\Model\Quote;

/**
 * Requests a Payflow Pro secure token for a quote and builds the data returned to the payment form.
 */
class TransparentSecureToken
{
    /**
     * @param SecureToken $secureTokenService
     * @param Transparent $transparent
     */
    public function __construct(
        private readonly SecureToken $secureTokenService,
        private readonly Transparent $transparent
    ) {
    }

    /**
     * Request a secure token for the quote and keep the quote ID for the gateway response
     *
     * @param mixed $quote
     * @param SessionManager $transparentSession
     * @return array
     */
    public function request(mixed $quote, SessionManager $transparentSession): array
    {
        if (!$quote instanceof Quote || !$this->transparent->isActive($quote->getStoreId())) {
            return $this->getErrorData();
        }

        $transparentSession->setQuoteId($quote->getId());
        try {
            $token = $this->secureTokenService->requestToken($quote);
            if (!$token->getData('securetoken')) {
                return $this->getErrorData();
            }

            return [
                $this->transparent->getCode() => ['fields' => $token->getData()],
                'success' => true,
                'error' => false
            ];
        } catch (\Exception) {
            return $this->getErrorData();
        }
    }

    /**
     * Get the data returned when no secure token can be issued
     *
     * @return array
     */
    private function getErrorData(): array
    {
        return [
            'success' => false,
            'error' => true,
            'error_messages' => __('Your payment has been declined. Please try again.')
        ];
    }
}
