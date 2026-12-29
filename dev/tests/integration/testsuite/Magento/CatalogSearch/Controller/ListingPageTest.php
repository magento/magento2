<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CatalogSearch\Controller;

use Magento\Catalog\Test\Fixture\Category as CategoryFixture;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Framework\App\Cache\Type\Config as ConfigCache;
use Magento\Store\Model\ScopeInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractController;

/**
 * Checks that the second page of the listings that use the search engine shows its products
 */
#[
    AppArea('frontend'),
    DbIsolation(false),
    AppIsolation(true),
]
class ListingPageTest extends AbstractController
{
    private const SECOND_PAGE = ['p' => 2, 'product_list_order' => 'name', 'product_list_dir' => 'asc'];

    /**
     * Clean the config cache: it can hold a search request with an attribute that an earlier test removed
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->_objectManager->get(ConfigCache::class)->clean();
    }

    #[
        Config('catalog/frontend/grid_per_page_values', '2,4', ScopeInterface::SCOPE_STORE, 'default'),
        Config('catalog/frontend/grid_per_page', '2', ScopeInterface::SCOPE_STORE, 'default'),
        DataFixture(CategoryFixture::class, as: 'category'),
        DataFixture(ProductFixture::class, ['name' => 'Paging Lamp A', 'category_ids' => ['$category.id$']]),
        DataFixture(ProductFixture::class, ['name' => 'Paging Lamp B', 'category_ids' => ['$category.id$']]),
        DataFixture(ProductFixture::class, ['name' => 'Paging Lamp C', 'category_ids' => ['$category.id$']]),
        DataFixture('Magento/CatalogSearch/_files/full_reindex.php'),
    ]
    public function testCategory(): void
    {
        $categoryId = DataFixtureStorageManager::getStorage()->get('category')->getId();

        $this->assertSecondPage('catalog/category/view/id/' . $categoryId, []);
    }

    #[
        Config('catalog/frontend/grid_per_page_values', '2,4', ScopeInterface::SCOPE_STORE, 'default'),
        Config('catalog/frontend/grid_per_page', '2', ScopeInterface::SCOPE_STORE, 'default'),
        DataFixture(ProductFixture::class, ['name' => 'Paging Lamp A']),
        DataFixture(ProductFixture::class, ['name' => 'Paging Lamp B']),
        DataFixture(ProductFixture::class, ['name' => 'Paging Lamp C']),
        DataFixture('Magento/CatalogSearch/_files/full_reindex.php'),
    ]
    public function testQuickSearch(): void
    {
        $this->assertSecondPage('catalogsearch/result/index', ['q' => 'Paging Lamp']);
    }

    #[
        Config('catalog/frontend/grid_per_page_values', '2,4', ScopeInterface::SCOPE_STORE, 'default'),
        Config('catalog/frontend/grid_per_page', '2', ScopeInterface::SCOPE_STORE, 'default'),
        DataFixture(ProductFixture::class, ['name' => 'Paging Lamp A']),
        DataFixture(ProductFixture::class, ['name' => 'Paging Lamp B']),
        DataFixture(ProductFixture::class, ['name' => 'Paging Lamp C']),
        DataFixture('Magento/CatalogSearch/_files/full_reindex.php'),
    ]
    public function testAdvancedSearch(): void
    {
        $this->assertSecondPage('catalogsearch/advanced/result', ['name' => 'Paging Lamp']);
    }

    /**
     * Assert that page 2 of the listing shows only the third product
     *
     * @param string $uri
     * @param array $query
     * @return void
     */
    private function assertSecondPage(string $uri, array $query): void
    {
        $this->getRequest()->setQueryValue($query + self::SECOND_PAGE);
        $this->dispatch($uri);

        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());
        $body = $this->getResponse()->getBody();
        $this->assertStringContainsString('Paging Lamp C', $body);
        $this->assertStringNotContainsString('Paging Lamp A', $body);
    }
}
