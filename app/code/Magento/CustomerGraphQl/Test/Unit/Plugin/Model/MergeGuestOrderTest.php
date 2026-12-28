<?php
/**
 * Copyright 2025 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CustomerGraphQl\Test\Unit\Plugin\Model;

use Magento\Customer\Api\AccountManagementInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\AccountManagement;
use Magento\CustomerGraphQl\Model\GetGuestOrdersByEmail;
use Magento\CustomerGraphQl\Plugin\Model\MergeGuestOrder;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\OrderSearchResultInterface;
use Magento\Sales\Model\Order\CustomerAssignment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class MergeGuestOrderTest extends TestCase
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
     * @var MergeGuestOrder
     */
    private MergeGuestOrder $mergeGuestOrder;

    /**
     * @return void
     */
    protected function setUp(): void
    {
        $this->customerAssignment = $this->createMock(CustomerAssignment::class);
        $this->getGuestOrdersByEmail = $this->createMock(GetGuestOrdersByEmail::class);
        $this->mergeGuestOrder = new MergeGuestOrder(
            $this->getGuestOrdersByEmail,
            $this->customerAssignment
        );
        parent::setUp();
    }

    /**
     * @return void
     * @throws Exception
     */
    public function testAfterCreateAccountMergesWhenEmailIsConfirmed(): void
    {
        $subject = $this->createMock(AccountManagement::class);
        $customer = $this->createStub(CustomerInterface::class);
        $customer->method('getId')->willReturn(42);
        $subject->expects($this->once())
            ->method('getConfirmationStatus')
            ->with(42)
            ->willReturn(AccountManagementInterface::ACCOUNT_CONFIRMED);

        $order = $this->createStub(OrderInterface::class);
        $result = $this->createMock(OrderSearchResultInterface::class);
        $result->expects($this->once())->method('getItems')->willReturn([$order]);

        $this->getGuestOrdersByEmail->expects($this->once())
            ->method('execute')
            ->with($customer)
            ->willReturn($result);
        $this->customerAssignment->expects($this->once())->method('execute')->with($order, $customer);

        $this->assertSame($customer, $this->mergeGuestOrder->afterCreateAccount($subject, $customer));
    }

    /**
     * @return void
     * @throws Exception
     */
    public function testAfterCreateAccountMergesMultipleGuestOrdersWhenEmailIsConfirmed(): void
    {
        $subject = $this->createStub(AccountManagement::class);
        $customer = $this->createStub(CustomerInterface::class);
        $customer->method('getId')->willReturn(42);
        $subject->method('getConfirmationStatus')
            ->willReturn(AccountManagementInterface::ACCOUNT_CONFIRMED);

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

        $this->assertSame($customer, $this->mergeGuestOrder->afterCreateAccount($subject, $customer));
        $this->assertSame([[$orderOne, $customer], [$orderTwo, $customer]], $assigned);
    }

    /**
     * @return void
     * @throws Exception
     */
    public function testAfterCreateAccountHandlesNoMatchingGuestOrders(): void
    {
        $subject = $this->createStub(AccountManagement::class);
        $customer = $this->createStub(CustomerInterface::class);
        $customer->method('getId')->willReturn(42);
        $subject->method('getConfirmationStatus')
            ->willReturn(AccountManagementInterface::ACCOUNT_CONFIRMED);

        $result = $this->createStub(OrderSearchResultInterface::class);
        $result->method('getItems')->willReturn([]);

        $this->getGuestOrdersByEmail->expects($this->once())
            ->method('execute')
            ->with($customer)
            ->willReturn($result);
        $this->customerAssignment->expects($this->never())->method('execute');

        $this->assertSame($customer, $this->mergeGuestOrder->afterCreateAccount($subject, $customer));
    }

    /**
     * @param string $confirmationStatus
     * @return void
     * @throws Exception
     */
    #[DataProvider('unconfirmedStatusDataProvider')]
    public function testAfterCreateAccountSkipsMergeWithoutConfirmedEmail(string $confirmationStatus): void
    {
        $subject = $this->createMock(AccountManagement::class);
        $customer = $this->createStub(CustomerInterface::class);
        $customer->method('getId')->willReturn(42);
        $subject->expects($this->once())
            ->method('getConfirmationStatus')
            ->with(42)
            ->willReturn($confirmationStatus);

        $this->getGuestOrdersByEmail->expects($this->never())->method('execute');
        $this->customerAssignment->expects($this->never())->method('execute');

        $this->assertSame($customer, $this->mergeGuestOrder->afterCreateAccount($subject, $customer));
    }

    /**
     * @return void
     * @throws Exception
     */
    public function testAfterCreateAccountSkipsMergeWhenCustomerHasNoId(): void
    {
        $subject = $this->createMock(AccountManagement::class);
        $customer = $this->createStub(CustomerInterface::class);
        $customer->method('getId')->willReturn(null);

        $subject->expects($this->never())->method('getConfirmationStatus');
        $this->getGuestOrdersByEmail->expects($this->never())->method('execute');
        $this->customerAssignment->expects($this->never())->method('execute');

        $this->assertSame($customer, $this->mergeGuestOrder->afterCreateAccount($subject, $customer));
    }

    /**
     * @return array[]
     */
    public static function unconfirmedStatusDataProvider(): array
    {
        return [
            'confirmation required' => [AccountManagementInterface::ACCOUNT_CONFIRMATION_REQUIRED],
            'confirmation not required' => [AccountManagementInterface::ACCOUNT_CONFIRMATION_NOT_REQUIRED],
        ];
    }
}
