<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\Bundle\Test\Unit\Model\ResourceModel\Option;

use Magento\Bundle\Model\ResourceModel\Option\AreBundleOptionsSalable;
use Magento\Catalog\Api\ProductAttributeRepositoryInterface;
use Magento\Catalog\Model\ResourceModel\Eav\Attribute;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Framework\EntityManager\EntityMetadataInterface;
use Magento\Framework\EntityManager\MetadataPool;
use PHPUnit\Framework\TestCase;

class AreBundleOptionsSalableTest extends TestCase
{
    /**
     * A null child status must keep is_salable null (as MAX(IFNULL(...) != 2) did), not turn it into 0,
     * otherwise "is_salable = 0" would mark a required option unsalable.
     */
    public function testIsSalableExpressionHasNoElseBranch(): void
    {
        $columns = [];
        $select = $this->createMock(Select::class);
        foreach (['from', 'joinInner', 'joinLeft', 'group', 'where'] as $method) {
            $select->method($method)->willReturnSelf();
        }
        $select->method('columns')->willReturnCallback(
            function (array $cols) use (&$columns, $select) {
                $columns = $cols;
                return $select;
            }
        );

        $connection = $this->createMock(AdapterInterface::class);
        $connection->method('select')->willReturn($select);
        $connection->method('getIfNullSql')->willReturnCallback(
            fn ($a, $b) => new \Zend_Db_Expr("IFNULL($a, $b)")
        );
        $connection->method('getCheckSql')->willReturnCallback(
            fn ($c, $t, $f) => new \Zend_Db_Expr("IF($c, $t, $f)")
        );
        $connection->method('fetchOne')->willReturn('1');

        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        $metadata = $this->createMock(EntityMetadataInterface::class);
        $metadata->method('getLinkField')->willReturn('entity_id');
        $metadataPool = $this->createMock(MetadataPool::class);
        $metadataPool->method('getMetadata')->willReturn($metadata);

        $statusAttr = $this->createMock(Attribute::class);
        $statusAttr->method('getBackendTable')->willReturn('catalog_product_entity_int');
        $statusAttr->method('getAttributeId')->willReturn(97);
        $attributeRepository = $this->createMock(ProductAttributeRepositoryInterface::class);
        $attributeRepository->method('get')->willReturn($statusAttr);

        $model = new AreBundleOptionsSalable($resource, $metadataPool, $attributeRepository);
        $this->assertTrue($model->execute(1, 1));

        $status = 'IFNULL(child_status_store.value, child_status_global.value)';
        $this->assertSame(
            "MAX(CASE WHEN $status != 2 THEN 1 WHEN $status = 2 THEN 0 END)",
            (string)$columns['is_salable']
        );
        $this->assertStringNotContainsString('ELSE', (string)$columns['is_salable']);
    }
}
