<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Catalog\Test\Unit\Model\Product\ProductList;

use Magento\Catalog\Model\Config\Source\OutOfRangePageAction;
use Magento\Catalog\Model\Product\ProductList\OutOfRangePage;
use Magento\Catalog\Model\Product\ProductList\Toolbar;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\Data\Collection;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\ScopeInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

class OutOfRangePageTest extends TestCase
{
    /**
     * @var ScopeConfigInterface|Stub
     */
    private $scopeConfig;

    /**
     * @var UrlInterface|Stub
     */
    private $urlBuilder;

    /**
     * @var HttpResponse|Stub
     */
    private $response;

    /**
     * @var Toolbar|Stub
     */
    private $toolbar;

    /**
     * @var HttpRequest|Stub
     */
    private $request;

    protected function setUp(): void
    {
        $this->scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $this->urlBuilder = $this->createStub(UrlInterface::class);
        $this->response = $this->createStub(HttpResponse::class);
        $this->toolbar = $this->createStub(Toolbar::class);
        $this->request = $this->createStub(HttpRequest::class);
    }

    #[DataProvider('lastPageDataProvider')]
    public function testGetLastPage(
        bool $isLoaded,
        int $currentPage,
        int $pageSize,
        int $itemsOnPage,
        ?int $lastPageNumber,
        ?int $expected
    ): void {
        $collection = $this->createCollection($isLoaded, $currentPage, $pageSize, $itemsOnPage, $lastPageNumber);

        $this->assertSame($expected, $this->createModel()->getLastPage($collection));
    }

    /**
     * Last page number is null when it must not be read: a page with items needs no total.
     *
     * @return array
     */
    public static function lastPageDataProvider(): array
    {
        return [
            'collection not loaded by the listing' => [false, 5, 12, 0, null, null],
            'first page' => [true, 1, 12, 0, null, null],
            'page with items' => [true, 2, 12, 12, null, null],
            'page past the last page' => [true, 3, 12, 0, 2, 2],
            'very large page number' => [true, 650268685, 12, 0, 2, 2],
            'empty listing' => [true, 2, 12, 0, 1, 1],
            'all products on one page' => [true, 3, 0, 24, null, 1],
            'empty page within the total' => [true, 2, 12, 0, 2, null],
        ];
    }

    public function testHandleRedirectsToLastPageKeepingQuery(): void
    {
        $collection = $this->createCollection(true, 3, 12, 0, 2);
        $this->scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $this->scopeConfig->expects($this->once())
            ->method('getValue')
            ->with(OutOfRangePage::XML_PATH_ACTION, ScopeInterface::SCOPE_STORE)
            ->willReturn(OutOfRangePageAction::REDIRECT);
        $this->urlBuilder = $this->createMock(UrlInterface::class);
        $this->response = $this->createMock(HttpResponse::class);
        $this->urlBuilder->expects($this->once())
            ->method('getUrl')
            ->with(
                '*/*/*',
                [
                    '_current' => true,
                    '_escape' => false,
                    '_use_rewrite' => true,
                    'p' => null,
                    '_query' => ['p' => 2],
                ]
            )
            ->willReturn('https://example.com/shoes.html?product_list_limit=12&p=2');
        $this->response->expects($this->once())->method('setNoCacheHeaders');
        $this->response->expects($this->once())
            ->method('setRedirect')
            ->with('https://example.com/shoes.html?product_list_limit=12&p=2', 301);
        $this->response->expects($this->never())->method('setHttpResponseCode');

        $this->createModel()->handle($collection);
    }

    public function testHandleRedirectDropsPageParameterForFirstPage(): void
    {
        $collection = $this->createCollection(true, 2, 12, 0, 1);
        $this->scopeConfig->method('getValue')->willReturn(OutOfRangePageAction::REDIRECT);
        $this->urlBuilder = $this->createMock(UrlInterface::class);
        $this->response = $this->createMock(HttpResponse::class);
        $this->urlBuilder->expects($this->once())
            ->method('getUrl')
            ->with(
                '*/*/*',
                [
                    '_current' => true,
                    '_escape' => false,
                    '_use_rewrite' => true,
                    'p' => null,
                    '_query' => ['p' => null],
                ]
            )
            ->willReturn('https://example.com/shoes.html');
        $this->response->expects($this->once())
            ->method('setRedirect')
            ->with('https://example.com/shoes.html', 301);

        $this->createModel()->handle($collection);
    }

    public function testHandleRedirectsToInternalPathWhenRouteHoldsPage(): void
    {
        $collection = $this->createCollection(true, 3, 12, 0, 2);
        $this->scopeConfig->method('getValue')->willReturn(OutOfRangePageAction::REDIRECT);
        $this->request->method('getUserParam')->willReturn('3');
        $this->urlBuilder = $this->createMock(UrlInterface::class);
        $this->urlBuilder->expects($this->once())
            ->method('getUrl')
            ->with(
                '*/*/*',
                [
                    '_current' => true,
                    '_escape' => false,
                    '_use_rewrite' => false,
                    'p' => null,
                    '_query' => ['p' => 2],
                ]
            )
            ->willReturn('https://example.com/catalog/category/view/id/7/?p=2');

        $this->createModel()->handle($collection);
    }

    public function testHandleRespondsGoneInGoneMode(): void
    {
        $collection = $this->createCollection(true, 3, 12, 0, 2);
        $this->scopeConfig->method('getValue')->willReturn(OutOfRangePageAction::GONE);
        $this->urlBuilder = $this->createMock(UrlInterface::class);
        $this->response = $this->createMock(HttpResponse::class);
        $this->response->expects($this->once())->method('setNoCacheHeaders');
        $this->response->expects($this->once())->method('setHttpResponseCode')->with(410);
        $this->response->expects($this->never())->method('setRedirect');
        $this->urlBuilder->expects($this->never())->method('getUrl');

        $this->createModel()->handle($collection);
    }

    public function testHandleLeavesInRangePageUntouched(): void
    {
        $collection = $this->createCollection(true, 2, 12, 12, null);
        $this->scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $this->response = $this->createMock(HttpResponse::class);
        $this->scopeConfig->expects($this->never())->method('getValue');
        $this->response->expects($this->never())->method('setNoCacheHeaders');
        $this->response->expects($this->never())->method('setRedirect');
        $this->response->expects($this->never())->method('setHttpResponseCode');

        $this->createModel()->handle($collection);
    }

    public function testHandleKeepsExistingRedirect(): void
    {
        $collection = $this->createCollection(true, 3, 12, 0, 2);
        $this->response = $this->createMock(HttpResponse::class);
        $this->response->method('isRedirect')->willReturn(true);
        $this->response->expects($this->never())->method('setRedirect');
        $this->response->expects($this->never())->method('setHttpResponseCode');

        $this->createModel()->handle($collection);
    }

    /**
     * Create a listing collection; a null last page number asserts that the total is never read.
     *
     * @param bool $isLoaded
     * @param int $currentPage
     * @param int $pageSize
     * @param int $itemsOnPage
     * @param int|null $lastPageNumber
     * @return Collection|Stub
     */
    private function createCollection(
        bool $isLoaded,
        int $currentPage,
        int $pageSize,
        int $itemsOnPage,
        ?int $lastPageNumber
    ): Collection {
        $collection = $lastPageNumber === null
            ? $this->createMock(Collection::class)
            : $this->createStub(Collection::class);
        $collection->method('isLoaded')->willReturn($isLoaded);
        $this->toolbar->method('getCurrentPage')->willReturn($currentPage);
        $collection->method('getCurPage')->willReturn(1);
        $collection->method('getPageSize')->willReturn($pageSize);
        $collection->method('count')->willReturn($itemsOnPage);
        if ($lastPageNumber === null) {
            $collection->expects($this->never())->method('getLastPageNumber');
        } else {
            $collection->method('getLastPageNumber')->willReturn($lastPageNumber);
        }

        return $collection;
    }

    /**
     * @return OutOfRangePage
     */
    private function createModel(): OutOfRangePage
    {
        return new OutOfRangePage(
            $this->scopeConfig,
            $this->urlBuilder,
            $this->response,
            $this->toolbar,
            $this->request
        );
    }
}
