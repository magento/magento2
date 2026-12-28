<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CustomerGraphQl\Test\Unit\Plugin\Model;

use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\AccountManagement;
use Magento\CustomerGraphQl\Model\GetGuestOrdersByEmail;
use Magento\CustomerGraphQl\Plugin\Model\MergeGuestOrderOnActivate;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\OrderSearchResultInterface;
use Magento\Sales\Model\Order\CustomerAssignment;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class MergeGuestOrderOnActivateTest extends TestCase
{
    /**
     * @var GetGuestOrdersByEmail|MockObject
     */
    private GetGuestOrdersByEmail $getGuestOrdersByEmail;

    /**
     * @var CustomerAssignment|MockObject
     */
    private CustomerAssignment $customerAssignment;

    /**
     * @var MergeGuestOrderOnActivate
     */
    private MergeGuestOrderOnActivate $plugin;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        $this->getGuestOrdersByEmail = $this->createMock(GetGuestOrdersByEmail::class);
        $this->customerAssignment = $this->createMock(CustomerAssignment::class);
        $this->plugin = new MergeGuestOrderOnActivate(
            $this->getGuestOrdersByEmail,
            $this->customerAssignment
        );
    }

    /**
     * @return void
     * @throws Exception
     */
    public function testAfterActivateMergesMultipleGuestOrders(): void
    {
        $subject = $this->createStub(AccountManagement::class);
        $customer = $this->createStub(CustomerInterface::class);
        $orderOne = $this->createStub(OrderInterface::class);
        $orderTwo = $this->createStub(OrderInterface::class);
        $result = $this->createStub(OrderSearchResultInterface::class);
        $result->method('getItems')->willReturn([$orderOne, $orderTwo]);

        $this->getGuestOrdersByEmail->expects($this->once())
            ->method('execute')
            ->with($customer)
            ->willReturn($result);

        $assigned = [];
        $this->customerAssignment->expects($this->exactly(2))
            ->method('execute')
            ->willReturnCallback(static function (OrderInterface $order, CustomerInterface $cust) use (&$assigned) {
                $assigned[] = [$order, $cust];
            });

        $this->assertSame($customer, $this->plugin->afterActivate($subject, $customer));
        $this->assertSame([[$orderOne, $customer], [$orderTwo, $customer]], $assigned);
    }

    /**
     * @return void
     * @throws Exception
     */
    public function testAfterActivateDoesNothingWhenNoGuestOrders(): void
    {
        $subject = $this->createStub(AccountManagement::class);
        $customer = $this->createStub(CustomerInterface::class);
        $result = $this->createStub(OrderSearchResultInterface::class);
        $result->method('getItems')->willReturn([]);

        $this->getGuestOrdersByEmail->expects($this->once())
            ->method('execute')
            ->with($customer)
            ->willReturn($result);
        $this->customerAssignment->expects($this->never())->method('execute');

        $this->assertSame($customer, $this->plugin->afterActivate($subject, $customer));
    }

    /**
     * @return void
     * @throws Exception
     */
    public function testAfterActivateByIdMergesGuestOrders(): void
    {
        $subject = $this->createStub(AccountManagement::class);
        $customer = $this->createStub(CustomerInterface::class);
        $order = $this->createStub(OrderInterface::class);
        $result = $this->createStub(OrderSearchResultInterface::class);
        $result->method('getItems')->willReturn([$order]);

        $this->getGuestOrdersByEmail->expects($this->once())
            ->method('execute')
            ->with($customer)
            ->willReturn($result);
        $this->customerAssignment->expects($this->once())
            ->method('execute')
            ->with($order, $customer);

        $this->assertSame($customer, $this->plugin->afterActivateById($subject, $customer));
    }

    /**
     * @return void
     * @throws Exception
     */
    public function testAfterActivateByIdDoesNothingWhenNoGuestOrders(): void
    {
        $subject = $this->createStub(AccountManagement::class);
        $customer = $this->createStub(CustomerInterface::class);
        $result = $this->createStub(OrderSearchResultInterface::class);
        $result->method('getItems')->willReturn([]);

        $this->getGuestOrdersByEmail->expects($this->once())
            ->method('execute')
            ->with($customer)
            ->willReturn($result);
        $this->customerAssignment->expects($this->never())->method('execute');

        $this->assertSame($customer, $this->plugin->afterActivateById($subject, $customer));
    }
}
