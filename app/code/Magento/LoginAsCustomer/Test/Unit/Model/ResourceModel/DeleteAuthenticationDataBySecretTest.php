<?php
/**
 * Copyright 2025 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\LoginAsCustomer\Test\Unit\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\Exception\AuthenticationException;
use Magento\Framework\Exception\LocalizedException;
use Magento\LoginAsCustomer\Model\ResourceModel\DeleteAuthenticationDataBySecret;
use Magento\LoginAsCustomerApi\Api\Data\AuthenticationDataInterface;
use Magento\LoginAsCustomerApi\Api\GetAuthenticationDataBySecretInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit test for \Magento\LoginAsCustomer\Model\ResourceModel\DeleteAuthenticationDataBySecret
 */
class DeleteAuthenticationDataBySecretTest extends TestCase
{
    /** @var AdapterInterface|MockObject */
    private $connection;

    /** @var GetAuthenticationDataBySecretInterface|MockObject */
    private $getAuthenticationDataBySecret;

    /** @var DeleteAuthenticationDataBySecret */
    private $model;

    protected function setUp(): void
    {
        $this->connection = $this->createMock(AdapterInterface::class);
        $resourceConnection = $this->createMock(ResourceConnection::class);
        $resourceConnection->method('getConnection')->willReturn($this->connection);
        $resourceConnection->method('getTableName')->with('login_as_customer')->willReturn('login_as_customer');
        $this->getAuthenticationDataBySecret = $this->createMock(GetAuthenticationDataBySecretInterface::class);

        $this->model = new DeleteAuthenticationDataBySecret($resourceConnection, $this->getAuthenticationDataBySecret);
    }

    public function testDeletesSessionOfAdminAndCustomerEncodedInSecret(): void
    {
        $secret = '0:3:ab/c+d==';
        $authenticationData = $this->createMock(AuthenticationDataInterface::class);
        $authenticationData->method('getCustomerId')->willReturn(42);
        $authenticationData->method('getAdminId')->willReturn(7);
        $this->getAuthenticationDataBySecret->expects($this->once())
            ->method('execute')
            ->with($secret)
            ->willReturn($authenticationData);

        $this->connection->expects($this->once())
            ->method('delete')
            ->with('login_as_customer', ['customer_id = ?' => 42, 'admin_id = ?' => 7]);

        $this->model->execute($secret);
    }

    public function testInvalidOrExpiredSecretThrowsAndDeletesNothing(): void
    {
        $this->getAuthenticationDataBySecret->method('execute')
            ->willThrowException(new LocalizedException(__('Fail to get authentication data.')));
        $this->connection->expects($this->never())->method('delete');

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('Invalid or expired secret.');

        $this->model->execute('expired');
    }
}
