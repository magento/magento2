<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Catalog\Test\Unit\Plugin\Block\Product;

use Magento\Catalog\Block\Product\ListProduct;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Layer\Category as CategoryLayer;
use Magento\Catalog\Model\Layer\Search as SearchLayer;
use Magento\Catalog\Model\Product\ProductList\OutOfRangePage;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Plugin\Block\Product\HandleOutOfRangePage;
use Magento\Framework\App\Request\Http as HttpRequest;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

class HandleOutOfRangePageTest extends TestCase
{
    /**
     * @var OutOfRangePage|MockObject
     */
    private $outOfRangePage;

    /**
     * @var HttpRequest|Stub
     */
    private $request;

    /**
     * @var ListProduct|Stub
     */
    private $block;

    /**
     * @var Collection|Stub
     */
    private $collection;

    /**
     * @var HandleOutOfRangePage
     */
    private $plugin;

    protected function setUp(): void
    {
        $this->outOfRangePage = $this->createMock(OutOfRangePage::class);
        $this->request = $this->createStub(HttpRequest::class);
        $this->collection = $this->createStub(Collection::class);
        $this->block = $this->createStub(ListProduct::class);
        $this->block->method('getLoadedProductCollection')->willReturn($this->collection);
        $this->plugin = new HandleOutOfRangePage(
            $this->outOfRangePage,
            $this->request,
            ['catalog_category_view' => 'catalog_category_view', 'search' => 'catalogsearch_result_index']
        );
    }

    public function testSkipsPagesThatAreNotConfigured(): void
    {
        $this->request->method('getFullActionName')->willReturn('cms_page_view');
        $this->outOfRangePage->expects($this->never())->method('handle');

        $this->assertSame('<ol></ol>', $this->plugin->afterToHtml($this->block, '<ol></ol>'));
    }

    public function testSkipsCategoryShowingStaticBlockOnly(): void
    {
        $this->request->method('getFullActionName')->willReturn('catalog_category_view');
        $this->block->method('getLayer')->willReturn($this->createCategoryLayer(Category::DM_PAGE));
        $this->outOfRangePage->expects($this->never())->method('handle');

        $this->assertSame('', $this->plugin->afterToHtml($this->block, ''));
    }

    public function testHandlesCategoryProductListing(): void
    {
        $this->request->method('getFullActionName')->willReturn('catalog_category_view');
        $this->block->method('getLayer')->willReturn($this->createCategoryLayer(Category::DM_PRODUCT));
        $this->outOfRangePage->expects($this->once())->method('handle')->with($this->collection);

        $this->assertSame('<ol></ol>', $this->plugin->afterToHtml($this->block, '<ol></ol>'));
    }

    public function testHandlesSearchResultListing(): void
    {
        $this->request->method('getFullActionName')->willReturn('catalogsearch_result_index');
        $this->block->method('getLayer')->willReturn($this->createStub(SearchLayer::class));
        $this->outOfRangePage->expects($this->once())->method('handle')->with($this->collection);

        $this->assertSame('<ol></ol>', $this->plugin->afterToHtml($this->block, '<ol></ol>'));
    }

    /**
     * @param string $displayMode
     * @return CategoryLayer|Stub
     */
    private function createCategoryLayer(string $displayMode): CategoryLayer
    {
        $category = $this->createStub(Category::class);
        $category->method('getDisplayMode')->willReturn($displayMode);
        $layer = $this->createStub(CategoryLayer::class);
        $layer->method('getCurrentCategory')->willReturn($category);

        return $layer;
    }
}
