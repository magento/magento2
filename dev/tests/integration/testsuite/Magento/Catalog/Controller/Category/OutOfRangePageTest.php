<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Catalog\Controller\Category;

use Magento\Catalog\Block\Product\ListProduct;
use Magento\Catalog\Test\Fixture\Category as CategoryFixture;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Framework\App\Area;
use Magento\Framework\View\Layout\LayoutCacheKeyInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\TestCase\AbstractController;
use Magento\UrlRewrite\Test\Fixture\UrlRewrite as UrlRewriteFixture;

/**
 * Checks the response to a category or search results page requested with a page number past the last page
 */
#[
    AppArea('frontend'),
    DbIsolation(false),
    AppIsolation(true),
]
class OutOfRangePageTest extends AbstractController
{
    private const EMPTY_LISTING_MESSAGE = 'find products matching the selection';

    #[
        Config('catalog/frontend/grid_per_page_values', '2,4', ScopeInterface::SCOPE_STORE, 'default'),
        Config('catalog/frontend/grid_per_page', '2', ScopeInterface::SCOPE_STORE, 'default'),
        DataFixture(CategoryFixture::class, as: 'category'),
        DataFixture(ProductFixture::class, ['category_ids' => ['$category.id$']], count: 3),
        DataFixture('Magento/CatalogSearch/_files/full_reindex.php'),
    ]
    public function testRedirectsToLastPageKeepingQuery(): void
    {
        $this->dispatchCategory('category', ['p' => 5, 'product_list_limit' => 2, 'product_list_order' => 'name']);

        $location = $this->getRedirectLocation();
        $this->assertMatchesRegularExpression('/[?&]p=2(&|$)/', $location);
        $this->assertStringContainsString('product_list_limit=2', $location);
        $this->assertStringContainsString('product_list_order=name', $location);
    }

    #[
        Config('catalog/frontend/grid_per_page_values', '2,4', ScopeInterface::SCOPE_STORE, 'default'),
        Config('catalog/frontend/grid_per_page', '2', ScopeInterface::SCOPE_STORE, 'default'),
        Config('catalog/seo/out_of_range_page_action', 'gone', ScopeInterface::SCOPE_STORE, 'default'),
        DataFixture(CategoryFixture::class, as: 'category'),
        DataFixture(ProductFixture::class, ['category_ids' => ['$category.id$']], count: 3),
        DataFixture('Magento/CatalogSearch/_files/full_reindex.php'),
    ]
    public function testRespondsGoneInGoneMode(): void
    {
        $this->dispatchCategory('category', ['p' => 5]);

        $this->assertSame(410, $this->getResponse()->getHttpResponseCode());
        $this->assertFalse($this->getResponse()->isRedirect());
    }

    #[
        Config('catalog/frontend/grid_per_page_values', '2,4', ScopeInterface::SCOPE_STORE, 'default'),
        Config('catalog/frontend/grid_per_page', '2', ScopeInterface::SCOPE_STORE, 'default'),
        DataFixture(CategoryFixture::class, as: 'category'),
        DataFixture(ProductFixture::class, ['category_ids' => ['$category.id$']], count: 3),
        DataFixture('Magento/CatalogSearch/_files/full_reindex.php'),
    ]
    public function testLastPageRendersListing(): void
    {
        $this->dispatchCategory('category', ['p' => 2]);

        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());
        $this->assertStringNotContainsString(self::EMPTY_LISTING_MESSAGE, $this->getResponse()->getBody());
    }

    #[
        Config('catalog/frontend/grid_per_page_values', '2,4', ScopeInterface::SCOPE_STORE, 'default'),
        Config('catalog/frontend/grid_per_page', '2', ScopeInterface::SCOPE_STORE, 'default'),
        Config('catalog/frontend/list_allow_all', '1', ScopeInterface::SCOPE_STORE, 'default'),
        DataFixture(CategoryFixture::class, as: 'category'),
        DataFixture(ProductFixture::class, ['category_ids' => ['$category.id$']], count: 3),
        DataFixture('Magento/CatalogSearch/_files/full_reindex.php'),
    ]
    public function testAllProductsLimitHasOnePage(): void
    {
        $this->dispatchCategory('category', ['p' => 2, 'product_list_limit' => 'all']);

        $location = $this->getRedirectLocation();
        $this->assertDoesNotMatchRegularExpression('/[?&]p=/', $location);
        $this->assertStringContainsString('product_list_limit=all', $location);
    }

    #[
        Config('catalog/frontend/grid_per_page_values', '2,4', ScopeInterface::SCOPE_STORE, 'default'),
        Config('catalog/frontend/grid_per_page', '2', ScopeInterface::SCOPE_STORE, 'default'),
        DataFixture(CategoryFixture::class, as: 'category'),
        DataFixture('Magento/CatalogSearch/_files/full_reindex.php'),
    ]
    public function testEmptyCategoryPastFirstPageRedirectsWithoutPageParameter(): void
    {
        $this->dispatchCategory('category', ['p' => 2]);

        $this->assertDoesNotMatchRegularExpression('/[?&]p=/', $this->getRedirectLocation());
    }

    #[
        Config('catalog/frontend/grid_per_page_values', '2,4', ScopeInterface::SCOPE_STORE, 'default'),
        Config('catalog/frontend/grid_per_page', '2', ScopeInterface::SCOPE_STORE, 'default'),
        DataFixture(CategoryFixture::class, as: 'category'),
        DataFixture('Magento/CatalogSearch/_files/full_reindex.php'),
    ]
    public function testEmptyCategoryFirstPageRenders(): void
    {
        $this->dispatchCategory('category', []);

        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());
        $this->assertStringContainsString(self::EMPTY_LISTING_MESSAGE, $this->getResponse()->getBody());
    }

    #[
        Config('catalog/frontend/grid_per_page_values', '2,4', ScopeInterface::SCOPE_STORE, 'default'),
        Config('catalog/frontend/grid_per_page', '2', ScopeInterface::SCOPE_STORE, 'default'),
        DataFixture(CategoryFixture::class, ['display_mode' => 'PAGE'], 'category'),
        DataFixture(ProductFixture::class, ['category_ids' => ['$category.id$']], count: 3),
        DataFixture('Magento/CatalogSearch/_files/full_reindex.php'),
    ]
    public function testStaticBlockCategoryIsNotAffected(): void
    {
        $this->dispatchCategory('category', ['p' => 5]);

        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());
        $this->assertFalse($this->getResponse()->isRedirect());
    }

    #[
        Config('catalog/frontend/grid_per_page_values', '2,4', ScopeInterface::SCOPE_STORE, 'default'),
        Config('catalog/frontend/grid_per_page', '2', ScopeInterface::SCOPE_STORE, 'default'),
        DataFixture(ProductFixture::class, ['name' => 'Pagination Lamp One']),
        DataFixture(ProductFixture::class, ['name' => 'Pagination Lamp Two']),
        DataFixture(ProductFixture::class, ['name' => 'Pagination Lamp Three']),
        DataFixture('Magento/CatalogSearch/_files/full_reindex.php'),
    ]
    public function testSearchResultsRedirectToLastPageKeepingQuery(): void
    {
        $this->getRequest()->setQueryValue(['q' => 'Pagination Lamp', 'p' => 5, 'product_list_limit' => 2]);
        $this->dispatch('catalogsearch/result/index');

        $location = $this->getRedirectLocation();
        $this->assertMatchesRegularExpression('/[?&]p=2(&|$)/', $location);
        $this->assertStringContainsString('q=Pagination', $location);
        $this->assertStringContainsString('product_list_limit=2', $location);
    }

    #[
        DataFixture(CategoryFixture::class, as: 'category'),
        DataFixture(ProductFixture::class, ['category_ids' => ['$category.id$']], count: 13),
        DataFixture(CategoryFixture::class, as: 'other_category'),
        DataFixture(ProductFixture::class, ['category_ids' => ['$other_category.id$']]),
        DataFixture('Magento/CatalogSearch/_files/full_reindex.php'),
    ]
    public function testSecondListingKeepsValidPageInRedirectMode(): void
    {
        $this->addSecondListing('other_category');
        $this->dispatchCategory('category', ['p' => 2]);

        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());
        $this->assertFalse($this->getResponse()->isRedirect());
    }

    #[
        Config('catalog/seo/out_of_range_page_action', 'gone', ScopeInterface::SCOPE_STORE, 'default'),
        DataFixture(CategoryFixture::class, as: 'category'),
        DataFixture(ProductFixture::class, ['category_ids' => ['$category.id$']], count: 13),
        DataFixture(CategoryFixture::class, as: 'other_category'),
        DataFixture(ProductFixture::class, ['category_ids' => ['$other_category.id$']]),
        DataFixture('Magento/CatalogSearch/_files/full_reindex.php'),
    ]
    public function testSecondListingKeepsValidPageInGoneMode(): void
    {
        $this->addSecondListing('other_category');
        $this->dispatchCategory('category', ['p' => 2]);

        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());
    }

    #[
        DataFixture(CategoryFixture::class, as: 'category'),
        DataFixture(ProductFixture::class, ['category_ids' => ['$category.id$']], count: 13),
        DataFixture('Magento/CatalogSearch/_files/full_reindex.php'),
    ]
    public function testPageInRouteRedirectsOnceToLastPage(): void
    {
        $categoryId = DataFixtureStorageManager::getStorage()->get('category')->getId();
        $this->dispatch('catalog/category/view/id/' . $categoryId . '/p/5');

        $location = $this->getRedirectLocation();
        $this->assertStringNotContainsString('/p/5', $location);
        $this->assertMatchesRegularExpression('/[?&]p=2(&|$)/', $location);
        $this->followRedirect($location);
        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());
    }

    #[
        DataFixture(CategoryFixture::class, as: 'category'),
        DataFixture(ProductFixture::class, ['category_ids' => ['$category.id$']], count: 13),
        DataFixture('Magento/CatalogSearch/_files/full_reindex.php'),
    ]
    public function testMixedCaseActionPathRedirectsToLastPage(): void
    {
        $categoryId = DataFixtureStorageManager::getStorage()->get('category')->getId();
        $this->getRequest()->setQueryValue(['p' => 5]);
        $this->dispatch('catalog/Category/View/id/' . $categoryId);

        $this->assertMatchesRegularExpression('/[?&]p=2(&|$)/', $this->getRedirectLocation());
    }

    #[
        DataFixture(CategoryFixture::class, as: 'category'),
        DataFixture(ProductFixture::class, ['category_ids' => ['$category.id$']]),
        DataFixture('Magento/CatalogSearch/_files/full_reindex.php'),
    ]
    public function testPageInRouteRedirectsOnceToSinglePage(): void
    {
        $categoryId = DataFixtureStorageManager::getStorage()->get('category')->getId();
        $this->dispatch('catalog/category/view/id/' . $categoryId . '/p/3');

        $location = $this->getRedirectLocation();
        $this->assertStringNotContainsString('/p/3', $location);
        $this->assertDoesNotMatchRegularExpression('/[?&]p=/', $location);
        $this->followRedirect($location);
        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());
    }

    #[
        DataFixture(ProductFixture::class, ['name' => 'Pagination Route Lamp %uniqid%'], count: 13),
        DataFixture('Magento/CatalogSearch/_files/full_reindex.php'),
    ]
    public function testSearchPageInRouteRedirectsOnceToLastPage(): void
    {
        $this->getRequest()->setQueryValue(['q' => 'Pagination Route Lamp']);
        $this->dispatch('catalogsearch/result/index/p/5');

        $location = $this->getRedirectLocation();
        $this->assertStringNotContainsString('/p/5', $location);
        $this->assertMatchesRegularExpression('/[?&]p=2(&|$)/', $location);
        $this->assertStringContainsString('q=Pagination', $location);
        $this->followRedirect($location);
        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());
    }

    #[
        DataFixture(CategoryFixture::class, as: 'category'),
        DataFixture(ProductFixture::class, ['category_ids' => ['$category.id$']], count: 13),
        DataFixture(UrlRewriteFixture::class, ['request_path' => 'lamp-page-three.html'], 'rewrite'),
        DataFixture('Magento/CatalogSearch/_files/full_reindex.php'),
    ]
    public function testPageInCustomRewriteRedirectsOnceToLastPage(): void
    {
        $categoryId = DataFixtureStorageManager::getStorage()->get('category')->getId();
        $this->pointRewriteTo('catalog/category/view/id/' . $categoryId . '/p/3');
        $this->dispatch('/lamp-page-three.html');

        $location = $this->getRedirectLocation();
        $this->assertMatchesRegularExpression('/[?&]p=2(&|$)/', $location);
        $this->followRedirect($location);
        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());
    }

    #[
        DataFixture(CategoryFixture::class, as: 'category'),
        DataFixture(ProductFixture::class, ['category_ids' => ['$category.id$']]),
        DataFixture(UrlRewriteFixture::class, ['request_path' => 'lamp-page-three.html'], 'rewrite'),
        DataFixture('Magento/CatalogSearch/_files/full_reindex.php'),
    ]
    public function testPageInCustomRewriteRedirectsOnceToSinglePage(): void
    {
        $categoryId = DataFixtureStorageManager::getStorage()->get('category')->getId();
        $this->pointRewriteTo('catalog/category/view/id/' . $categoryId . '/p/3');
        $this->dispatch('/lamp-page-three.html');

        $location = $this->getRedirectLocation();
        $this->assertDoesNotMatchRegularExpression('/[?&]p=/', $location);
        $this->followRedirect($location);
        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());
    }

    #[
        DataFixture(ProductFixture::class, ['name' => 'Pagination Rewrite Lamp %uniqid%'], count: 13),
        DataFixture(UrlRewriteFixture::class, ['request_path' => 'lamp-search.html'], 'rewrite'),
        DataFixture('Magento/CatalogSearch/_files/full_reindex.php'),
    ]
    public function testSearchPageInCustomRewriteRedirectsOnceToLastPage(): void
    {
        $this->pointRewriteTo('catalogsearch/result/index/p/3');
        $this->getRequest()->setQueryValue(['q' => 'Pagination Rewrite Lamp']);
        $this->dispatch('/lamp-search.html');

        $location = $this->getRedirectLocation();
        $this->assertMatchesRegularExpression('/[?&]p=2(&|$)/', $location);
        $this->assertStringContainsString('q=Pagination', $location);
        $this->followRedirect($location);
        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());
    }

    #[
        DataFixture(CategoryFixture::class, as: 'category'),
        DataFixture(ProductFixture::class, ['category_ids' => ['$category.id$']], count: 13),
        DataFixture(UrlRewriteFixture::class, ['request_path' => 'lamps.html'], 'rewrite'),
        DataFixture('Magento/CatalogSearch/_files/full_reindex.php'),
    ]
    public function testRewriteWithoutPageIsKeptInRedirect(): void
    {
        $categoryId = DataFixtureStorageManager::getStorage()->get('category')->getId();
        $this->pointRewriteTo('catalog/category/view/id/' . $categoryId);
        $this->getRequest()->setQueryValue(['p' => 3]);
        $this->dispatch('/lamps.html');

        $this->assertStringEndsWith('/lamps.html?p=2', $this->getRedirectLocation());
    }

    #[
        DataFixture(CategoryFixture::class, ['display_mode' => 'PAGE', 'is_anchor' => 1], 'category'),
        DataFixture(ProductFixture::class, ['category_ids' => ['$category.id$']], count: 13),
        DataFixture('Magento/CatalogSearch/_files/full_reindex.php'),
    ]
    public function testFilteredStaticBlockAnchorRedirectsToLastPage(): void
    {
        $this->dispatchCategory('category', ['price' => '0-1000', 'p' => 3]);

        $location = $this->getRedirectLocation();
        $this->assertMatchesRegularExpression('/[?&]p=2(&|$)/', $location);
        $this->assertStringContainsString('price=0-1000', $location);
    }

    #[
        Config('catalog/seo/out_of_range_page_action', 'gone', ScopeInterface::SCOPE_STORE, 'default'),
        DataFixture(CategoryFixture::class, ['display_mode' => 'PAGE', 'is_anchor' => 1], 'category'),
        DataFixture(ProductFixture::class, ['category_ids' => ['$category.id$']], count: 13),
        DataFixture('Magento/CatalogSearch/_files/full_reindex.php'),
    ]
    public function testFilteredStaticBlockAnchorRespondsGoneInGoneMode(): void
    {
        $this->dispatchCategory('category', ['price' => '0-1000', 'p' => 3]);

        $this->assertSame(410, $this->getResponse()->getHttpResponseCode());
    }

    #[
        DataFixture(CategoryFixture::class, ['display_mode' => 'PAGE', 'is_anchor' => 1], 'category'),
        DataFixture(ProductFixture::class, ['category_ids' => ['$category.id$']], count: 13),
        DataFixture('Magento/CatalogSearch/_files/full_reindex.php'),
    ]
    public function testUnfilteredStaticBlockAnchorIsNotAffected(): void
    {
        $this->dispatchCategory('category', ['p' => 3]);

        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());
        $this->assertFalse($this->getResponse()->isRedirect());
    }

    /**
     * Point the fixture URL rewrite to the given internal path
     *
     * @param string $targetPath
     * @return void
     */
    private function pointRewriteTo(string $targetPath): void
    {
        DataFixtureStorageManager::getStorage()->get('rewrite')->setTargetPath($targetPath)->save();
    }

    /**
     * Render a second product listing of another category, without a toolbar, below the main listing
     *
     * @param string $categoryAlias
     * @return void
     */
    private function addSecondListing(string $categoryAlias): void
    {
        $category = DataFixtureStorageManager::getStorage()->get($categoryAlias);
        $this->_objectManager->get(LayoutCacheKeyInterface::class)->addCacheKeys('out_of_range_second_listing');
        $this->_objectManager->get(LayoutInterface::class)->getUpdate()->addUpdate(
            '<referenceContainer name="content">'
            . '<block class="' . ListProduct::class . '" name="out_of_range.second.list" after="-">'
            . '<arguments><argument name="category_id" xsi:type="string">' . $category->getId() . '</argument>'
            . '</arguments></block></referenceContainer>'
        );
    }

    /**
     * Dispatch the target of a redirect in a fresh application, as a browser following it would
     *
     * @param string $location
     * @return void
     */
    private function followRedirect(string $location): void
    {
        $url = parse_url($location);
        parse_str($url['query'] ?? '', $query);
        Bootstrap::getInstance()->reinitialize();
        Bootstrap::getInstance()->loadArea(Area::AREA_FRONTEND);
        $this->_objectManager = Bootstrap::getObjectManager();
        $this->_request = null;
        $this->_response = null;
        $this->getRequest()->setQueryValue($query);
        $this->dispatch(preg_replace('#^/(index\.php/)?#', '/', $url['path']));
    }

    /**
     * Dispatch the category page of a fixture category with the given query parameters
     *
     * @param string $categoryAlias
     * @param array $query
     * @return void
     */
    private function dispatchCategory(string $categoryAlias, array $query): void
    {
        $category = DataFixtureStorageManager::getStorage()->get($categoryAlias);
        $this->getRequest()->setQueryValue($query);
        $this->dispatch('catalog/category/view/id/' . $category->getId());
    }

    /**
     * Assert a permanent redirect and return its target
     *
     * @return string
     */
    private function getRedirectLocation(): string
    {
        $this->assertSame(301, $this->getResponse()->getHttpResponseCode());

        return $this->getResponse()->getHeader('Location')->getFieldValue();
    }
}
