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
use Magento\Catalog\Model\Layer\Filter\Item;
use Magento\Catalog\Model\Layer\Search as SearchLayer;
use Magento\Catalog\Model\Layer\State;
use Magento\Catalog\Model\Product\ProductList\OutOfRangePage;
use Magento\Catalog\Model\ResourceModel\Product\Collection;
use Magento\Catalog\Plugin\Block\Product\HandleOutOfRangePage;
use Magento\Framework\App\Request\Http;
use PHPUnit\Framework\Attributes\DataProvider;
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
     * @var ListProduct|Stub
     */
    private $block;

    /**
     * @var Collection|Stub
     */
    private $collection;

    /**
     * @var Http|Stub
     */
    private $request;

    /**
     * @var HandleOutOfRangePage
     */
    private $plugin;

    protected function setUp(): void
    {
        $this->outOfRangePage = $this->createMock(OutOfRangePage::class);
        $this->collection = $this->createStub(Collection::class);
        $this->block = $this->createStub(ListProduct::class);
        $this->block->method('getLoadedProductCollection')->willReturn($this->collection);
        $this->request = $this->createStub(Http::class);
        $this->plugin = new HandleOutOfRangePage(
            $this->outOfRangePage,
            $this->request,
            [
                'catalog_category_view' => 'category.products.list',
                'catalogsearch_result_index' => 'search_result_list',
            ]
        );
    }

    /**
     * @param string $fullActionName
     * @param string $blockName
     * @return void
     */
    #[DataProvider('otherListingDataProvider')]
    public function testSkipsListingOtherThanMainOne(string $fullActionName, string $blockName): void
    {
        $this->setListing($fullActionName, $blockName);
        $this->block->method('getLayer')->willReturn($this->createCategoryLayer(Category::DM_PRODUCT));
        $this->outOfRangePage->expects($this->never())->method('handle');

        $this->assertSame('<ol></ol>', $this->plugin->afterToHtml($this->block, '<ol></ol>'));
    }

    /**
     * @return array
     */
    public static function otherListingDataProvider(): array
    {
        return [
            'second listing on a category page' => ['catalog_category_view', 'second.products.list'],
            'search listing name on a category page' => ['catalog_category_view', 'search_result_list'],
            'page without a main listing' => ['cms_index_index', 'category.products.list'],
        ];
    }

    public function testSkipsCategoryShowingStaticBlockOnly(): void
    {
        $this->setListing('catalog_category_view', 'category.products.list');
        $this->block->method('getLayer')->willReturn($this->createCategoryLayer(Category::DM_PAGE));
        $this->outOfRangePage->expects($this->never())->method('handle');

        $this->assertSame('', $this->plugin->afterToHtml($this->block, ''));
    }

    public function testSkipsUnfilteredAnchorShowingStaticBlockOnly(): void
    {
        $this->setListing('catalog_category_view', 'category.products.list');
        $this->block->method('getLayer')->willReturn($this->createCategoryLayer(Category::DM_PAGE, true));
        $this->outOfRangePage->expects($this->never())->method('handle');

        $this->assertSame('', $this->plugin->afterToHtml($this->block, ''));
    }

    public function testSkipsFilteredNonAnchorShowingStaticBlockOnly(): void
    {
        $filters = [$this->createStub(Item::class)];
        $this->setListing('catalog_category_view', 'category.products.list');
        $this->block->method('getLayer')->willReturn($this->createCategoryLayer(Category::DM_PAGE, false, $filters));
        $this->outOfRangePage->expects($this->never())->method('handle');

        $this->assertSame('', $this->plugin->afterToHtml($this->block, ''));
    }

    public function testHandlesFilteredAnchorInStaticBlockMode(): void
    {
        $filters = [$this->createStub(Item::class)];
        $this->setListing('catalog_category_view', 'category.products.list');
        $this->block->method('getLayer')->willReturn($this->createCategoryLayer(Category::DM_PAGE, true, $filters));
        $this->outOfRangePage->expects($this->once())->method('handle')->with($this->collection);

        $this->assertSame('<ol></ol>', $this->plugin->afterToHtml($this->block, '<ol></ol>'));
    }

    public function testHandlesCategoryProductListing(): void
    {
        $this->setListing('catalog_category_view', 'category.products.list');
        $this->block->method('getLayer')->willReturn($this->createCategoryLayer(Category::DM_PRODUCT));
        $this->outOfRangePage->expects($this->once())->method('handle')->with($this->collection);

        $this->assertSame('<ol></ol>', $this->plugin->afterToHtml($this->block, '<ol></ol>'));
    }

    public function testHandlesListingWhenUrlHasMixedCaseActionPath(): void
    {
        $this->setListing('catalog_Category_View', 'category.products.list');
        $this->block->method('getLayer')->willReturn($this->createCategoryLayer(Category::DM_PRODUCT));
        $this->outOfRangePage->expects($this->once())->method('handle')->with($this->collection);

        $this->assertSame('<ol></ol>', $this->plugin->afterToHtml($this->block, '<ol></ol>'));
    }

    public function testHandlesSearchResultListing(): void
    {
        $this->setListing('catalogsearch_result_index', 'search_result_list');
        $this->block->method('getLayer')->willReturn($this->createStub(SearchLayer::class));
        $this->outOfRangePage->expects($this->once())->method('handle')->with($this->collection);

        $this->assertSame('<ol></ol>', $this->plugin->afterToHtml($this->block, '<ol></ol>'));
    }

    /**
     * @param string $fullActionName
     * @param string $blockName
     * @return void
     */
    private function setListing(string $fullActionName, string $blockName): void
    {
        $this->request->method('getFullActionName')->willReturn($fullActionName);
        $this->block->method('getNameInLayout')->willReturn($blockName);
    }

    /**
     * @param string $displayMode
     * @param bool $isAnchor
     * @param Item[] $filters
     * @return CategoryLayer|Stub
     */
    private function createCategoryLayer(
        string $displayMode,
        bool $isAnchor = false,
        array $filters = []
    ): CategoryLayer {
        $category = $this->createStub(Category::class);
        $category->method('getDisplayMode')->willReturn($displayMode);
        $category->method('__call')->willReturnMap([['getIsAnchor', [], $isAnchor]]);
        $state = $this->createStub(State::class);
        $state->method('getFilters')->willReturn($filters);
        $layer = $this->createStub(CategoryLayer::class);
        $layer->method('getCurrentCategory')->willReturn($category);
        $layer->method('getState')->willReturn($state);

        return $layer;
    }
}
