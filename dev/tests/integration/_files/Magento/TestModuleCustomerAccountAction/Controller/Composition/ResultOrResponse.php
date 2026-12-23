<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\TestModuleCustomerAccountAction\Controller\Composition;

use Magento\Customer\Controller\AccountInterface;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\View\Result\PageFactory;

/**
 * Customer account action that does not extend the deprecated AbstractAccount and returns a result or a response
 */
class ResultOrResponse implements HttpGetActionInterface, AccountInterface
{
    /**
     * @param PageFactory $pageFactory
     */
    public function __construct(private readonly PageFactory $pageFactory)
    {
    }

    /**
     * @inheritDoc
     */
    public function execute(): ResultInterface|ResponseInterface
    {
        return $this->pageFactory->create();
    }
}
