<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CustomerGraphQl\Plugin\Model;

use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\AccountManagement;
use Magento\CustomerGraphQl\Model\GetGuestOrdersByEmail;
use Magento\Sales\Model\Order\CustomerAssignment;

/**
 * Merge guest orders into a customer account once email ownership is confirmed.
 */
class MergeGuestOrderOnActivate
{
    /**
     * @param GetGuestOrdersByEmail $getGuestOrdersByEmail
     * @param CustomerAssignment $customerAssignment
     */
    public function __construct(
        private readonly GetGuestOrdersByEmail $getGuestOrdersByEmail,
        private readonly CustomerAssignment $customerAssignment
    ) {
    }

    /**
     * Merge guest orders after activating a customer account by email and confirmation key.
     *
     * @param AccountManagement $subject
     * @param CustomerInterface $customer
     * @return CustomerInterface
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterActivate(AccountManagement $subject, CustomerInterface $customer): CustomerInterface
    {
        $this->mergeOrders($customer);
        return $customer;
    }

    /**
     * Merge guest orders after activating a customer account by ID and confirmation key.
     *
     * @param AccountManagement $subject
     * @param CustomerInterface $customer
     * @return CustomerInterface
     *
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterActivateById(AccountManagement $subject, CustomerInterface $customer): CustomerInterface
    {
        $this->mergeOrders($customer);
        return $customer;
    }

    /**
     * Assign all matching guest orders to the confirmed customer.
     *
     * @param CustomerInterface $customer
     * @return void
     */
    private function mergeOrders(CustomerInterface $customer): void
    {
        $searchResult = $this->getGuestOrdersByEmail->execute($customer);
        foreach ($searchResult->getItems() as $order) {
            $this->customerAssignment->execute($order, $customer);
        }
    }
}
