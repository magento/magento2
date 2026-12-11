<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Elasticsearch\Test\Unit\Model\Adapter;

use Magento\AdvancedSearch\Helper\Data;
use Magento\Catalog\Api\ProductAttributeRepositoryInterface;
use Magento\Elasticsearch\Model\Adapter\BatchDataMapperInterface;
use Magento\Elasticsearch\Model\Adapter\Elasticsearch as ElasticsearchAdapter;
use Magento\Elasticsearch\Model\Adapter\FieldMapper\Product\FieldProvider\StaticField;
use Magento\Elasticsearch\Model\Adapter\FieldMapperInterface;
use Magento\Elasticsearch\Model\Adapter\Index\BuilderInterface;
use Magento\Elasticsearch\Model\Adapter\Index\IndexNameResolver;
use Magento\Elasticsearch\Model\Config;
use Magento\Elasticsearch\SearchAdapter\ConnectionManager;
use Magento\Elasticsearch8\Model\Client\Elasticsearch;
use Magento\Framework\Stdlib\ArrayManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Stacked bulk query error logging
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class ElasticsearchStackedQueriesTest extends TestCase
{
    /**
     * @var ElasticsearchAdapter
     */
    private $model;

    /**
     * @var Elasticsearch|MockObject
     */
    private $client;

    /**
     * @var LoggerInterface|MockObject
     */
    private $logger;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->client = $this->createMock(Elasticsearch::class);
        $connectionManager = $this->createStub(ConnectionManager::class);
        $connectionManager->method('getConnection')->willReturn($this->client);

        $clientConfig = $this->createStub(Config::class);
        $clientConfig->method('getEntityType')->willReturn('product');

        $this->logger = $this->createMock(LoggerInterface::class);

        $indexNameResolver = $this->createStub(IndexNameResolver::class);
        $indexNameResolver->method('getIndexName')->willReturn('magento2_product_1_v1');

        $helper = $this->createStub(Data::class);
        $helper->method('isClientOpenSearchV2')->willReturn(true);

        $this->model = new ElasticsearchAdapter(
            $connectionManager,
            $this->createStub(FieldMapperInterface::class),
            $clientConfig,
            $this->createStub(BuilderInterface::class),
            $this->logger,
            $indexNameResolver,
            $this->createStub(BatchDataMapperInterface::class),
            $helper,
            [],
            $this->createStub(ProductAttributeRepositoryInterface::class),
            $this->createStub(StaticField::class),
            $this->createStub(ArrayManager::class)
        );
    }

    /**
     * Bulk item errors are logged and do not fail the stacked request
     *
     * @return void
     */
    public function testTriggerStackedQueriesLogsBulkItemErrors(): void
    {
        $indexError = [
            '_id' => '1',
            'status' => 429,
            'error' => [
                'type' => 'cluster_block_exception',
                'reason' => 'index [magento2_product_1_v1] blocked by: [TOO_MANY_REQUESTS/12/disk usage exceeded'
                    . ' flood-stage watermark, index has read-only-allow-delete block];',
            ],
        ];
        $this->client->expects($this->once())
            ->method('bulkQuery')
            ->willReturn([
                'errors' => true,
                'items' => [
                    ['delete' => ['_id' => '2', 'status' => 404, 'result' => 'not_found']],
                    ['index' => $indexError],
                ],
            ]);
        $this->logger->expects($this->once())
            ->method('critical')
            ->with('Errors happened during catalog search reindex', [$indexError]);

        $this->model->enableStackQueriesMode();
        $this->model->addDocs(['1' => ['name' => 'New name']], 1, 'product');
        $this->model->triggerStackedQueries();
    }

    /**
     * A successful bulk response is not logged
     *
     * @return void
     */
    public function testTriggerStackedQueriesDoesNotLogWithoutErrors(): void
    {
        $this->client->expects($this->once())
            ->method('bulkQuery')
            ->willReturn([
                'errors' => false,
                'items' => [
                    ['index' => ['_id' => '1', 'status' => 200]],
                ],
            ]);
        $this->logger->expects($this->never())->method('critical');

        $this->model->enableStackQueriesMode();
        $this->model->addDocs(['1' => ['name' => 'New name']], 1, 'product');
        $this->model->triggerStackedQueries();
    }

    /**
     * A null bulk response is ignored
     *
     * @return void
     */
    public function testTriggerStackedQueriesIgnoresEmptyResponse(): void
    {
        $this->client->expects($this->once())
            ->method('bulkQuery')
            ->willReturn(null);
        $this->logger->expects($this->never())->method('critical');

        $this->model->enableStackQueriesMode();
        $this->model->addDocs(['1' => ['name' => 'New name']], 1, 'product');
        $this->model->triggerStackedQueries();
    }
}
