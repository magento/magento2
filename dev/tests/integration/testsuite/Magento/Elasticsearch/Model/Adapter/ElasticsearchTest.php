<?php
/**
 * Copyright 2020 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Elasticsearch\Model\Adapter;

use Magento\AdvancedSearch\Model\Client\ClientInterface;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Catalog\Setup\CategorySetup;
use Magento\CatalogSearch\Model\Indexer\IndexerHandlerFactory;
use Magento\Eav\Model\Entity\Attribute\Backend\ArrayBackend;
use Magento\Elasticsearch\Model\Adapter\Index\BuilderInterface;
use Magento\Elasticsearch\Model\Adapter\Index\IndexNameResolver;
use Magento\Elasticsearch\Model\Indexer\IndexerHandler;
use Magento\Elasticsearch\SearchAdapter\ConnectionManager;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Indexer\DimensionFactory;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Stdlib\ArrayManager;
use Magento\Indexer\Model\Indexer;
use Magento\Store\Model\StoreDimensionProvider;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Elasticsearch adapter model test class
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class ElasticsearchTest extends TestCase
{
    /**
     * @var ObjectManagerInterface
     */
    private $objectManager;

    /**
     * @var IndexNameResolver
     */
    private $indexNameResolver;

    /**
     * @var ClientInterface
     */
    private $client;

    /**
     * @var StoreManagerInterface
     */
    private $storeManager;

    /**
     * @var Elasticsearch
     */
    private $adapter;

    /**
     * @var BuilderInterface
     */
    private $indexBuilder;

    /**
     * @var ArrayManager
     */
    private $arrayManager;

    /**
     * @var string
     */
    private $newIndex;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->objectManager = Bootstrap::getObjectManager();
        $this->indexNameResolver = $this->objectManager->get(IndexNameResolver::class);
        $this->adapter = $this->objectManager->get(Elasticsearch::class);
        $this->storeManager = $this->objectManager->create(StoreManagerInterface::class);
        $connectionManager = $this->objectManager->create(ConnectionManager::class);
        $this->client = $connectionManager->getConnection();
        $this->indexBuilder = $this->objectManager->get(BuilderInterface::class);
        $this->arrayManager = $this->objectManager->get(ArrayManager::class);
    }

    /**
     * @inheritdoc
     */
    public function tearDown(): void
    {
        if ($this->newIndex) {
            $this->deleteIndex($this->newIndex);
        }
    }

    /**
     * Tests possibility to create mapping if adapter has obsolete index name in cache
     *
     * @magentoDataFixture Magento/Elasticsearch/_files/select_attribute.php
     * @return void
     */
    public function testRetryOnIndexNotFoundException(): void
    {
        $this->reindex();
        $this->updateElasticsearchIndex();
        $this->createNewAttribute();
        $mapping = $this->client->getMapping(['index' => $this->newIndex]);
        $pathField = $this->arrayManager->findPath('properties', $mapping);
        $attributes = $this->arrayManager->get($pathField, $mapping, []);
        $this->assertArrayHasKey('multiselect_attribute', $attributes);
    }

    /**
     * Test that new fields are not added during document indexing that were not explicitly defined in the mapping
     *
     * @magentoDataFixture Magento/Catalog/_files/product_simple.php
     * @magentoDataFixture Magento/Store/_files/second_store.php
     * @magentoDbIsolation disabled
     */
    public function testMappingShouldNotChangeAfterReindex(): void
    {
        $index = 'catalogsearch_fulltext';
        $storeId = (int) $this->storeManager->getStore('fixture_second_store')->getId();
        // Create empty index and save the initial mapping
        $dimensionFactory = $this->objectManager->get(DimensionFactory::class);
        $dimensions = [
            StoreDimensionProvider::DIMENSION_NAME => $dimensionFactory->create(
                StoreDimensionProvider::DIMENSION_NAME,
                (string) $storeId
            )
        ];
        $indexHandlerFactory = $this->objectManager->get(IndexerHandlerFactory::class);
        /** @var IndexerHandler $indexHandler */
        $indexHandler = $indexHandlerFactory->create(
            [
                'data' => [
                    'indexer_id' => $index
                ]
            ]
        );
        $indexHandler->cleanIndex($dimensions);
        $indexHandler->saveIndex($dimensions, new \ArrayIterator([]));
        $propertiesBefore = $this->getIndexMapping($storeId);
        $this->reindex();
        $propertiesAfter = $this->getIndexMapping($storeId);
        $this->assertEquals($propertiesBefore, $propertiesAfter);
    }

    /**
     * A full reindex must not switch the alias to an index that another reindex deleted in the meantime
     *
     * Process A prepares a new index, process B prepares its own one (deleting A's index as a leftover) and
     * switches the alias to it. A's next bulk request makes the search engine create A's index again, without
     * the Magento settings and mapping. A must not switch the alias to that index.
     *
     * @magentoDataFixture Magento/Catalog/_files/product_simple.php
     * @magentoDbIsolation disabled
     * @param array $templateMapping
     * @return void
     */
    #[DataProvider('recreatedIndexMappingDataProvider')]
    public function testUpdateAliasKeepsAliasWhenPreparedIndexWasReplaced(array $templateMapping): void
    {
        $storeId = (int)$this->storeManager->getDefaultStoreView()->getId();
        $mappedIndexerId = 'product';
        $this->reindex();
        $document = [1 => ['sku' => 'simple', 'name' => 'Simple Product']];

        /** @var Elasticsearch $processA */
        $processA = $this->objectManager->create(Elasticsearch::class);
        /** @var Elasticsearch $processB */
        $processB = $this->objectManager->create(Elasticsearch::class);

        $processA->cleanIndex($storeId, $mappedIndexerId);
        $indexOfA = $this->getPreparedIndex($processA, $storeId);

        $processB->cleanIndex($storeId, $mappedIndexerId);
        $indexOfB = $this->getPreparedIndex($processB, $storeId);
        $this->assertFalse($this->client->indexExists($indexOfA), 'Process B did not delete the index of process A.');
        $processB->addDocs($document, $storeId, $mappedIndexerId);
        $processB->updateAlias($storeId, $mappedIndexerId);
        $this->newIndex = $indexOfA;

        if ($templateMapping) {
            // The search engine applies a matching index template to an index that it creates itself
            $this->client->createIndex($indexOfA, ['mappings' => $templateMapping]);
        }
        $processA->addDocs($document, $storeId, $mappedIndexerId);
        $exception = null;
        try {
            $processA->updateAlias($storeId, $mappedIndexerId);
        } catch (LocalizedException $e) {
            $exception = $e;
        }

        $this->assertEquals($indexOfB, $this->indexNameResolver->getIndexFromAlias($storeId, $mappedIndexerId));
        $this->assertTrue($this->client->indexExists($indexOfB));
        $this->assertNotNull($exception, 'Switching the alias to a replaced index must fail.');
        $this->assertFalse($this->client->indexExists($indexOfA), 'The index created again by addDocs() is left.');

        $processA->addDocs([2 => ['sku' => 'later', 'name' => 'Later update']], $storeId, $mappedIndexerId);
        $this->assertFalse($this->client->indexExists($indexOfA), 'A later update went to the deleted index.');
    }

    /**
     * Mapping that an index template of the search engine adds to the index created again
     *
     * @return array
     */
    public static function recreatedIndexMappingDataProvider(): array
    {
        return [
            'no index template' => [[]],
            'index template with dynamic templates and metadata' => [
                [
                    '_meta' => ['owner' => 'another application'],
                    'dynamic_templates' => [
                        [
                            'custom_ids' => [
                                'match' => 'external_*',
                                'match_mapping_type' => 'string',
                                'mapping' => ['type' => 'keyword'],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * An index with the same name that a third full reindex is still filling must neither go live nor be deleted
     *
     * @magentoDataFixture Magento/Catalog/_files/product_simple.php
     * @magentoDbIsolation disabled
     */
    public function testUpdateAliasLeavesIndexOfAnotherReindexAlone(): void
    {
        $storeId = (int)$this->storeManager->getDefaultStoreView()->getId();
        $mappedIndexerId = 'product';
        $this->reindex();
        $liveIndex = $this->indexNameResolver->getIndexFromAlias($storeId, $mappedIndexerId);
        $document = [1 => ['sku' => 'simple', 'name' => 'Simple Product']];

        $processA = $this->objectManager->create(Elasticsearch::class);
        $processB = $this->objectManager->create(Elasticsearch::class);
        $processC = $this->objectManager->create(Elasticsearch::class);
        $processA->cleanIndex($storeId, $mappedIndexerId);
        $processB->cleanIndex($storeId, $mappedIndexerId);
        $this->newIndex = $this->getPreparedIndex($processB, $storeId);
        $processC->cleanIndex($storeId, $mappedIndexerId);
        $sharedName = $this->getPreparedIndex($processA, $storeId);
        $this->assertSame($sharedName, $this->getPreparedIndex($processC, $storeId));

        try {
            $processA->updateAlias($storeId, $mappedIndexerId);
            $this->fail('Switching the alias to the index of another reindex must fail.');
        } catch (LocalizedException $e) {
            $this->assertEquals($liveIndex, $this->indexNameResolver->getIndexFromAlias($storeId, $mappedIndexerId));
        }

        $processC->addDocs($document, $storeId, $mappedIndexerId);
        $processC->updateAlias($storeId, $mappedIndexerId);
        $this->assertEquals($sharedName, $this->indexNameResolver->getIndexFromAlias($storeId, $mappedIndexerId));
    }

    /**
     * A partial update goes to the live index when another process rebuilt it after this process did
     *
     * @magentoDataFixture Magento/Catalog/_files/product_simple.php
     * @magentoDbIsolation disabled
     */
    public function testPartialUpdateKeepsIndexAnotherProcessRebuilt(): void
    {
        $storeId = (int)$this->storeManager->getDefaultStoreView()->getId();
        $mappedIndexerId = 'product';
        $this->reindex();
        $document = [1 => ['sku' => 'simple', 'name' => 'Simple Product']];
        $processA = $this->objectManager->create(Elasticsearch::class);
        $processB = $this->objectManager->create(Elasticsearch::class);
        foreach ([$processA, $processB] as $process) {
            $process->cleanIndex($storeId, $mappedIndexerId);
            $process->addDocs($document, $storeId, $mappedIndexerId);
            $process->updateAlias($storeId, $mappedIndexerId);
        }
        $liveIndex = $this->indexNameResolver->getIndexFromAlias($storeId, $mappedIndexerId);

        $this->updatePartially($processA, $storeId);

        $this->assertEquals($liveIndex, $this->indexNameResolver->getIndexFromAlias($storeId, $mappedIndexerId));
    }

    /**
     * A partial update must not publish the index of a full reindex that failed earlier in the same process
     *
     * @magentoDataFixture Magento/Catalog/_files/product_simple.php
     * @magentoDbIsolation disabled
     */
    public function testPartialUpdateDoesNotPublishUnfinishedIndex(): void
    {
        $storeId = (int)$this->storeManager->getDefaultStoreView()->getId();
        $mappedIndexerId = 'product';
        $this->reindex();
        $liveIndex = $this->indexNameResolver->getIndexFromAlias($storeId, $mappedIndexerId);
        $process = $this->objectManager->create(Elasticsearch::class);
        $process->cleanIndex($storeId, $mappedIndexerId);
        $this->newIndex = $this->getPreparedIndex($process, $storeId);

        $this->updatePartially($process, $storeId);

        $this->assertEquals($liveIndex, $this->indexNameResolver->getIndexFromAlias($storeId, $mappedIndexerId));
    }

    /**
     * The Elasticsearch 8 client reports an index as missing when the request fails, so nothing may be deleted then
     *
     * @magentoDataFixture Magento/Catalog/_files/product_simple.php
     * @magentoDbIsolation disabled
     */
    public function testUpdateAliasDeletesNothingWhenPreparedIndexIsReportedMissing(): void
    {
        $storeId = (int)$this->storeManager->getDefaultStoreView()->getId();
        $mappedIndexerId = 'product';
        $this->reindex();
        $adapter = $this->objectManager->create(Elasticsearch::class);
        $adapter->cleanIndex($storeId, $mappedIndexerId);
        $this->newIndex = $this->getPreparedIndex($adapter, $storeId);

        $client = $this->getMockBuilder(get_class($this->client))
            ->disableOriginalConstructor()
            ->onlyMethods(['indexExists', 'deleteIndex', 'updateAlias'])
            ->getMock();
        $client->method('indexExists')->willReturnOnConsecutiveCalls(false, true);
        $client->expects($this->never())->method('deleteIndex');
        $client->expects($this->never())->method('updateAlias');
        (new \ReflectionProperty(Elasticsearch::class, 'client'))->setValue($adapter, $client);

        $this->expectException(LocalizedException::class);
        $adapter->updateAlias($storeId, $mappedIndexerId);
    }

    /**
     * An error of the search engine during the mapping check must not delete the prepared index
     *
     * @magentoDataFixture Magento/Catalog/_files/product_simple.php
     * @magentoDbIsolation disabled
     */
    public function testUpdateAliasKeepsPreparedIndexWhenMappingCannotBeRead(): void
    {
        $storeId = (int)$this->storeManager->getDefaultStoreView()->getId();
        $mappedIndexerId = 'product';
        $this->reindex();
        $currentIndex = $this->indexNameResolver->getIndexFromAlias($storeId, $mappedIndexerId);

        /** @var Elasticsearch $adapter */
        $adapter = $this->objectManager->create(Elasticsearch::class);
        $adapter->cleanIndex($storeId, $mappedIndexerId);
        $this->newIndex = $this->getPreparedIndex($adapter, $storeId);

        $client = $this->getMockBuilder(get_class($this->client))
            ->disableOriginalConstructor()
            ->onlyMethods(['indexExists', 'getMapping', 'deleteIndex', 'updateAlias'])
            ->getMock();
        $client->method('indexExists')->willReturn(true);
        $client->method('getMapping')->willThrowException(new \RuntimeException('No alive nodes found'));
        $client->expects($this->never())->method('deleteIndex');
        $client->expects($this->never())->method('updateAlias');
        (new \ReflectionProperty(Elasticsearch::class, 'client'))->setValue($adapter, $client);

        $message = '';
        try {
            $adapter->updateAlias($storeId, $mappedIndexerId);
        } catch (\Exception $e) {
            $message = $e->getMessage();
        }

        $this->assertSame('No alive nodes found', $message);
        $this->assertTrue($this->client->indexExists($this->newIndex));
        $this->assertEquals($currentIndex, $this->indexNameResolver->getIndexFromAlias($storeId, $mappedIndexerId));
    }

    /**
     * Update one document the way the indexer does for a partial reindex
     *
     * @param Elasticsearch $adapter
     * @param int $storeId
     * @return void
     */
    private function updatePartially(Elasticsearch $adapter, int $storeId): void
    {
        $adapter->deleteDocs([2 => 2], $storeId, 'product');
        $adapter->addDocs([2 => ['sku' => 'later', 'name' => 'Later update']], $storeId, 'product');
        $adapter->updateAlias($storeId, 'product');
    }

    /**
     * Get the name of the index an adapter prepared for a store
     *
     * @param Elasticsearch $adapter
     * @param int $storeId
     * @return string
     */
    private function getPreparedIndex(Elasticsearch $adapter, int $storeId): string
    {
        $property = new \ReflectionProperty(Elasticsearch::class, 'preparedIndex');

        return $property->getValue($adapter)[$storeId];
    }

    /**
     * Prepare and save new attribute
     *
     * @return void
     */
    public function createNewAttribute(): void
    {
        /** @var CategorySetup $installer */
        $installer = $this->objectManager->get(CategorySetup::class);
        /** @var Attribute $attribute */
        $multiselectAttribute = $this->objectManager->get(Attribute::class);
        $multiselectAttribute->setData(
            [
                'attribute_code' => 'multiselect_attribute',
                'entity_type_id' => $installer->getEntityTypeId('catalog_product'),
                'is_global' => 1,
                'is_user_defined' => 1,
                'frontend_input' => 'multiselect',
                'is_unique' => 0,
                'is_required' => 0,
                'is_searchable' => 1,
                'is_visible_in_advanced_search' => 0,
                'is_comparable' => 0,
                'is_filterable' => 1,
                'is_filterable_in_search' => 0,
                'is_used_for_promo_rules' => 0,
                'is_html_allowed_on_front' => 1,
                'is_visible_on_front' => 0,
                'used_in_product_listing' => 0,
                'used_for_sort_by' => 0,
                'frontend_label' => ['Multiselect Attribute'],
                'backend_type' => 'text',
                'backend_model' => ArrayBackend::class,
                'option' => [
                    'value' => [
                        'dog' => ['Dog'],
                        'cat' => ['Cat'],
                    ],
                    'order' => [
                        'dog' => 1,
                        'cat' => 2,
                    ],
                ],
            ]
        );
        $multiselectAttribute->save();
    }

    /**
     * Prepare new index and delete old. Keep cache alive.
     *
     * @return void
     */
    private function updateElasticsearchIndex(): void
    {
        $storeId = (int)$this->storeManager->getDefaultStoreView()->getId();
        $mappedIndexerId = 'product';
        $this->adapter->updateIndexMapping($storeId, $mappedIndexerId, 'select_attribute');
        $oldIndex = $this->indexNameResolver->getIndexFromAlias($storeId, $mappedIndexerId);
        $this->newIndex = $oldIndex . '1';
        $this->deleteIndex($this->newIndex);
        $this->indexBuilder->setStoreId($storeId);
        $this->client->createIndex($this->newIndex, ['settings' => $this->indexBuilder->build()]);
        $this->client->updateAlias(
            $this->indexNameResolver->getIndexNameForAlias($storeId, $mappedIndexerId),
            $this->newIndex,
            $oldIndex
        );
        $this->client->deleteIndex($oldIndex);
    }

    /**
     * Delete index by name if exists
     *
     * @param $newIndex
     */
    private function deleteIndex($newIndex): void
    {
        if ($this->client->indexExists($newIndex)) {
            $this->client->deleteIndex($newIndex);
        }
    }

    /**
     * @return void
     */
    private function reindex(): void
    {
        $indexer = $this->objectManager->create(Indexer::class);
        $indexer->load('catalogsearch_fulltext');
        $indexer->reindexAll();
    }

    /**
     * @param int $storeId
     * @return array
     */
    private function getIndexMapping(int $storeId): array
    {
        $indexName = $this->indexNameResolver->getIndexName($storeId, 'product', []);
        $mapping = $this->client->getMapping(['index' => $indexName]);
        $pathField = $this->arrayManager->findPath('properties', $mapping);
        return $this->arrayManager->get($pathField, $mapping, []);
    }
}
