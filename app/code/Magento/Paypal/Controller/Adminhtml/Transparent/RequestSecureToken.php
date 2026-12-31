<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Paypal\Controller\Adminhtml\Transparent;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\Session\Quote as QuoteSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\Session\Generic;
use Magento\Paypal\Model\Payflow\TransparentSecureToken;

/**
 * Requests a Payflow Pro secure token for the order that is created in the admin.
 */
class RequestSecureToken extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Sales::create';

    /**
     * @param Context $context
     * @param JsonFactory $resultJsonFactory
     * @param Generic $sessionTransparent
     * @param QuoteSession $quoteSession
     * @param TransparentSecureToken $transparentSecureToken
     */
    public function __construct(
        Context $context,
        private readonly JsonFactory $resultJsonFactory,
        private readonly Generic $sessionTransparent,
        private readonly QuoteSession $quoteSession,
        private readonly TransparentSecureToken $transparentSecureToken
    ) {
        parent::__construct($context);
    }

    /**
     * Send a request to the Payflow Pro gateway to get a secure token
     *
     * @return ResultInterface
     */
    public function execute()
    {
        return $this->resultJsonFactory->create()->setData(
            $this->transparentSecureToken->request($this->quoteSession->getQuote(), $this->sessionTransparent)
        );
    }

    /**
     * Check the resource that the order create controllers require for the order in the admin quote session
     *
     * @return bool
     */
    protected function _isAllowed()
    {
        $resource = match (true) {
            (bool)$this->quoteSession->getReordered() => 'Magento_Sales::reorder',
            (bool)$this->quoteSession->getOrderId() => 'Magento_Sales::actions_edit',
            default => static::ADMIN_RESOURCE,
        };

        return $this->_authorization->isAllowed($resource);
    }
}
