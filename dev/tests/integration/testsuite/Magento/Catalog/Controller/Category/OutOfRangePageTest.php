<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Catalog\Controller\Category;

use Magento\Catalog\Test\Fixture\Category as CategoryFixture;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Store\Model\ScopeInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractController;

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
