<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Catalog\Test\Unit\Model\Indexer\Category\Product;

use Magento\Catalog\Model\Config;
use Magento\Catalog\Model\Indexer\Category\Product\AbstractAction;
use Magento\Catalog\Model\Indexer\Category\Product\TableMaintainer;
use Magento\Catalog\Model\Product\Visibility;
use Magento\Eav\Model\Entity\Attribute\AbstractAttribute;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\EntityManager\EntityMetadataInterface;
use Magento\Framework\EntityManager\MetadataPool;
use Magento\Framework\DB\Query\Generator as QueryGenerator;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

/**
 * The category product selects use GROUP BY, so every non-grouped column must be an aggregate.
 * Each test pins the aggregate and the GROUP BY keys that make it equivalent to the old bare column.
 */
class AbstractActionTest extends TestCase
{
    /** @var array|null */
    private $grouped;

    /** @var array|null */
    private $columns;

    public function testAllProductsSelectUsesAggregatesForCategoryPosition(): void
    {
        $action = $this->createAction();

        $action->call('getAllProducts', $this->createStore());

        $this->assertSame('cp.entity_id', $this->grouped[0]);
        $this->assertSame('IFNULL(cpvs.value, cpvd.value)', (string) $this->grouped[1]);
        $this->assertStringContainsString('COUNT(ccp.product_id) > 0', (string) $this->columns['position']);
        $this->assertStringContainsString('MIN(ccp.position)', (string) $this->columns['position']);
        $this->assertStringContainsString('COUNT(ccp.product_id) > 0', (string) $this->columns['is_parent']);
    }

    /**
     * ccp is unique per (category_id, product_id) and both are GROUP BY keys, so MIN(ccp.position)
     * is the single assigned position; extra rows come only from the child-product relation joins.
     */
    public function testNonAnchorSelectUsesMinPositionGroupedByCategoryAndProduct(): void
    {
        $action = $this->createAction();

        $action->call('getNonAnchorCategoriesSelect', $this->createStore());

        $this->assertSame(['cc.entity_id', 'ccp.product_id', 'visibility'], $this->grouped);
        $this->assertSame('MIN(ccp.position)', (string) $this->columns['position']);
        $this->assertSame('ccp.product_id', $this->columns['product_id']);
    }

    /**
     * ccp2 joins on (cc2.parent_id = cc.entity_id, ccp.product_id), both GROUP BY keys, so it is one
     * row or null per group: MAX(ccp2.position) keeps the direct assignment and null still falls back.
     */
    public function testAnchorSelectUsesMaxDirectPositionWithMinFallback(): void
    {
        $action = $this->createAction();

        $action->call('createAnchorSelect', $this->createStore());

        $this->assertSame(['cc.entity_id', 'ccp.product_id', 'visibility'], $this->grouped);
        $this->assertSame(
            'IFNULL(MAX(ccp2.position), MIN(ccp.position) + 10000)',
            (string) $this->columns['position']
        );
    }

    private function createStore(): Store
    {
        $store = $this->createMock(Store::class);
        $store->method('getId')->willReturn(1);
        $store->method('getWebsiteId')->willReturn(1);
        $store->method('getRootCategoryId')->willReturn(2);

        return $store;
    }

    private function createAction(): AbstractAction
    {
        $this->grouped = null;
        $this->columns = null;

        $select = $this->createMock(Select::class);
        foreach (['from', 'joinInner', 'joinLeft', 'where'] as $method) {
            $select->method($method)->willReturnSelf();
        }
        $select->expects($this->once())->method('group')->willReturnCallback(
            function ($group) use ($select) {
                $this->grouped = $group;
                return $select;
            }
        );
        $select->expects($this->once())->method('columns')->willReturnCallback(
            function ($cols) use ($select) {
                $this->columns = $cols;
                return $select;
            }
        );

        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('getIfNullSql')->willReturnCallback(
            static fn ($expression, $value) => 'IFNULL(' . $expression . ', ' . $value . ')'
        );
        $connection->method('getCheckSql')->willReturnCallback(
            static fn ($condition, $true, $false) => $condition . ' ? ' . $true . ' : ' . $false
        );
        $connection->method('quote')->willReturnCallback(static fn ($value) => "'" . $value . "'");
        $connection->method('quoteInto')->willReturnArgument(0);

        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        $attributes = [];
        foreach ([
            ['catalog_product', 'status', 97],
            ['catalog_product', 'visibility', 99],
            ['catalog_category', 'is_active', 46],
            ['catalog_category', 'is_anchor', 54],
        ] as [$entity, $code, $id]) {
            $attribute = $this->createMock(AbstractAttribute::class);
            $attribute->method('getId')->willReturn($id);
            $attributes[] = [$entity, $code, $attribute];
        }
        $config = $this->createMock(Config::class);
        $config->method('getAttribute')->willReturnMap($attributes);

        $metadata = $this->createMock(EntityMetadataInterface::class);
        $metadata->method('getLinkField')->willReturn('row_id');
        $metadataPool = $this->createMock(MetadataPool::class);
        $metadataPool->method('getMetadata')->willReturn($metadata);

        $visibility = $this->createMock(Visibility::class);
        $visibility->method('getVisibleInSiteIds')->willReturn([2, 3, 4]);

        return new class (
            $resource,
            $this->createMock(StoreManagerInterface::class),
            $config,
            $this->createMock(QueryGenerator::class),
            $metadataPool,
            $this->createMock(TableMaintainer::class),
            $visibility
        ) extends AbstractAction {
            public function call(string $method, Store $store): Select
            {
                return $this->{$method}($store);
            }

            protected function getPathFromCategoryId($categoryId)
            {
                return '1/' . $categoryId;
            }

            protected function makeTempCategoryTreeIndex()
            {
                return 'temp_catalog_category_tree_index';
            }

            public function execute()
            {
            }
        };
    }
}
