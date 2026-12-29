<?php
/**
 * Copyright 2016 Adobe
 * All Rights Reserved.
 */
namespace Magento\CatalogSearch\Model\ResourceModel\Advanced;

use Magento\CatalogSearch\Model\Indexer\Fulltext;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Test class for \Magento\CatalogSearch\Model\ResourceModel\Advanced\Collection.
 * @magentoDbIsolation disabled
 */
class CollectionTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @var \Magento\CatalogSearch\Model\ResourceModel\Advanced\Collection
     */
    private $advancedCollection;

    protected function setUp(): void
    {
        $advanced = \Magento\TestFramework\Helper\Bootstrap::getObjectManager()
            ->create(\Magento\CatalogSearch\Model\Search\ItemCollectionProvider::class);
        $this->advancedCollection = $advanced->getCollection();
        $indexerRegistry = \Magento\TestFramework\Helper\Bootstrap::getObjectManager()
            ->create(IndexerRegistry::class);
        $indexerRegistry->get(Fulltext::INDEXER_ID)->reindexAll();
    }

    /**
     * @magentoDataFixture Magento/Framework/Search/_files/products.php
     */
    #[DataProvider('filtersDataProvider')]
    public function testLoadWithFilterNoFilters($filters, $expectedCount)
    {
        // addFieldsToFilter will load filters,
        //   then loadWithFilter will trigger _renderFiltersBefore code in Advanced/Collection
        $this->advancedCollection->addFieldsToFilter([$filters])->loadWithFilter();
        $items = $this->advancedCollection->getItems();
        $this->assertCount($expectedCount, $items);
    }

    /**
     * A page number below 1 loads the first page
     *
     * @magentoDataFixture Magento/Framework/Search/_files/products.php
     * @param int $page
     * @return void
     */
    #[DataProvider('pageBelowOneDataProvider')]
    public function testPageBelowOneLoadsFirstPage(int $page): void
    {
        $this->advancedCollection->addFieldsToFilter([['name' => '  ', 'description' => 'green']])
            ->setPageSize(1)
            ->setCurPage($page)
            ->loadWithFilter();

        $this->assertCount(1, $this->advancedCollection->getItems());
    }

    /**
     * @return array
     */
    public static function pageBelowOneDataProvider(): array
    {
        return [
            'negative page' => [-1],
            'zero page' => [0],
        ];
    }

    public static function filtersDataProvider()
    {
        return [
            [['name' => ['like' => 'shorts'], 'description' => ['like' => 'green']], 1],
            [['name' => 'white', 'description' => '  '], 1],
            [['name' => '  ', 'description' => 'green'], 2],
            [['name' => '  ', 'description' => '   '], 0],
        ];
    }
}
