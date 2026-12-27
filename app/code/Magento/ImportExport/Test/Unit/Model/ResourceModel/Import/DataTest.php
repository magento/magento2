<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 * See COPYING.txt for license details.
 */
declare(strict_types=1);

namespace Magento\ImportExport\Test\Unit\Model\ResourceModel\Import;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Json\Helper\Data as JsonHelper;
use Magento\Framework\Model\ResourceModel\Db\Context;
use Magento\ImportExport\Model\ResourceModel\Import\Data;
use PHPUnit\Framework\TestCase;

class DataTest extends TestCase
{
    public function testCleanProcessedBunchesUsesPortableDateSql(): void
    {
        $connection = $this->createMock(AdapterInterface::class);
        $connection->expects($this->once())
            ->method('getDateAddSql')
            ->with('updated_at', 1, AdapterInterface::INTERVAL_DAY)
            ->willReturn('DATE_ADD(updated_at, INTERVAL 1 DAY)');
        $connection->expects($this->once())
            ->method('delete')
            ->with(
                'importexport_importdata',
                'is_processed = 1 OR DATE_ADD(updated_at, INTERVAL 1 DAY) < CURRENT_TIMESTAMP'
            );

        $resource = $this->createMock(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        $context = $this->createMock(Context::class);
        $context->method('getResources')->willReturn($resource);

        $model = new Data($context, $this->createMock(JsonHelper::class));
        $model->cleanProcessedBunches();
    }
}
