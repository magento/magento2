<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CatalogInventory;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DbSchemaTest extends TestCase
{
    #[DataProvider('indexDataProvider')]
    public function testIndex(
        string $tableName,
        string $indexName,
        array $columns,
        string $indexType = AdapterInterface::INDEX_TYPE_INDEX,
    ): void {
        $resource = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        $indexes = $resource->getConnection()->getIndexList($resource->getTableName($tableName));
        $this->assertArrayHasKey($indexName, $indexes);
        $this->assertSame($columns, $indexes[$indexName]['COLUMNS_LIST']);
        $this->assertSame($indexType, $indexes[$indexName]['INDEX_TYPE']);
    }

    public static function indexDataProvider(): array
    {
        return [
            [
                'cataloginventory_stock_item',
                'CATALOGINVENTORY_STOCK_ITEM_WEBSITE_ID_QTY',
                ['website_id', 'qty']
            ]
        ];
    }
}
