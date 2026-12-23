<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\TestModuleCustomerAccountAction\Controller\Composition;

use Magento\Customer\Controller\AccountInterface;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;

/**
 * Customer account action that does not extend the deprecated AbstractAccount and may return a page or null
 */
class NullablePage implements HttpGetActionInterface, AccountInterface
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
    public function execute(): ?Page
    {
        return $this->pageFactory->create();
    }
}
