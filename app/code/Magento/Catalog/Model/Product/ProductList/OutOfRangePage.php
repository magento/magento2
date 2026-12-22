<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Catalog\Model\Product\ProductList;

use Magento\Catalog\Model\Config\Source\OutOfRangePageAction;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\Data\Collection;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Answers a product listing page requested past its last page with a redirect to the last page or 410 Gone
 */
class OutOfRangePage
{
    public const XML_PATH_ACTION = 'catalog/seo/out_of_range_page_action';

    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param UrlInterface $urlBuilder
     * @param HttpResponse $response
     * @param Toolbar $toolbar
     * @param HttpRequest $request
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly UrlInterface $urlBuilder,
        private readonly HttpResponse $response,
        private readonly Toolbar $toolbar,
        private readonly HttpRequest $request
    ) {
    }

    /**
     * Get the last page number when the requested page of a loaded listing collection lies past it
     *
     * The requested page comes from the toolbar, not from the collection: the currentPageDetection plugin
     * of Magento_Theme makes getCurPage() return 1 for any page past the last one. A page that holds
     * items is in range, so no total is read for it.
     *
     * @param Collection $collection
     * @return int|null
     */
    public function getLastPage(Collection $collection): ?int
    {
        if (!$collection->isLoaded()) {
            return null;
        }
        $currentPage = $this->toolbar->getCurrentPage();
        if ($currentPage <= 1) {
            return null;
        }
        if (!$collection->getPageSize()) {
            return 1;
        }
        if ($collection->count() > 0) {
            return null;
        }
        $lastPage = $collection->getLastPageNumber();

        return $currentPage > $lastPage ? $lastPage : null;
    }

    /**
     * Apply the configured response when the listing collection is on a page past its last page
     *
     * @param Collection $collection
     * @return void
     */
    public function handle(Collection $collection): void
    {
        $lastPage = $this->getLastPage($collection);
        if ($lastPage === null || $this->response->isRedirect()) {
            return;
        }

        $this->response->setNoCacheHeaders();
        $action = $this->scopeConfig->getValue(self::XML_PATH_ACTION, ScopeInterface::SCOPE_STORE);
        if ($action === OutOfRangePageAction::GONE) {
            $this->response->setHttpResponseCode(410);
            return;
        }

        $this->response->setRedirect($this->getRedirectUrl($lastPage), 301);
    }

    /**
     * Build the current URL with the page parameter set to the given page, or removed for the first page
     *
     * A URL rewrite whose target path holds the page number would restore that number on every request to its alias,
     * so the redirect then goes to the internal path instead.
     *
     * @param int $page
     * @return string
     */
    private function getRedirectUrl(int $page): string
    {
        return $this->urlBuilder->getUrl(
            '*/*/*',
            [
                '_current' => true,
                '_escape' => false,
                '_use_rewrite' => $this->request->getUserParam(Toolbar::PAGE_PARM_NAME) === null,
                Toolbar::PAGE_PARM_NAME => null,
                '_query' => [Toolbar::PAGE_PARM_NAME => $page > 1 ? $page : null],
            ]
        );
    }
}
