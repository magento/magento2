<?php
/**
 * Copyright 2018 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\AsynchronousOperations\Test\Unit\Model\Operation;

use Magento\AsynchronousOperations\Model\Operation\Details;
use Magento\Framework\Bulk\BulkStatusInterface;
use Magento\Framework\Bulk\OperationInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class DetailsTest extends TestCase
{
    /**
     * @var MockObject
     */
    private $bulkStatusMock;

    /**
     * @var Details
     */
    private $model;

    protected function setUp(): void
    {
        $this->bulkStatusMock = $this->createMock(BulkStatusInterface::class);
        $this->model = new Details($this->bulkStatusMock);
    }

    /**
     * Test that getFailedNotRetriable() loads the bulk details when it is the first getter called.
     *
     * @return void
     */
    public function testGetFailedNotRetriableAsFirstCall(): void
    {
        $uuid = 'some_uuid_string';
        $this->bulkStatusMock->method('getOperationsCountByBulkIdAndStatus')
            ->willReturnMap([
                [$uuid, OperationInterface::STATUS_TYPE_COMPLETE, 100],
                [$uuid, OperationInterface::STATUS_TYPE_RETRIABLY_FAILED, 23],
                [$uuid, OperationInterface::STATUS_TYPE_NOT_RETRIABLY_FAILED, 45],
                [$uuid, OperationInterface::STATUS_TYPE_OPEN, 303],
                [$uuid, OperationInterface::STATUS_TYPE_REJECTED, 0],
            ]);
        $model = new Details($this->bulkStatusMock, $uuid);

        $this->assertSame(45, $model->getFailedNotRetriable());
    }

    public function testGetDetails()
    {
        $uuid = 'some_uuid_string';
        $completed = 100;
        $failedRetriable = 23;
        $failedNotRetriable = 45;
        $open = 303;
        $rejected = 0;

        $expectedResult = [
            'operations_total' => $completed + $failedRetriable + $failedNotRetriable + $open,
            'operations_successful' => $completed,
            'operations_failed' => $failedRetriable + $failedNotRetriable,
            'failed_retriable' => $failedRetriable,
            'failed_not_retriable' => $failedNotRetriable,
            'rejected' => $rejected,
            'open' => $open,
        ];

        $this->bulkStatusMock->method('getOperationsCountByBulkIdAndStatus')
            ->willReturnMap([
                [$uuid, OperationInterface::STATUS_TYPE_COMPLETE, $completed],
                [$uuid, OperationInterface::STATUS_TYPE_RETRIABLY_FAILED, $failedRetriable],
                [$uuid, OperationInterface::STATUS_TYPE_NOT_RETRIABLY_FAILED, $failedNotRetriable],
                [$uuid, OperationInterface::STATUS_TYPE_OPEN, $open],
                [$uuid, OperationInterface::STATUS_TYPE_REJECTED, $rejected],
            ]);

        $result = $this->model->getDetails($uuid);
        $this->assertEquals($expectedResult, $result);
    }
}
