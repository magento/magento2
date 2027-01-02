<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
namespace Magento\Quote\Observer\Frontend\Quote\Address;

use Magento\Customer\Api\AddressRepositoryInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterfaceFactory;
use Magento\Customer\Api\GroupManagementInterface;
use Magento\Customer\Helper\Address;
use Magento\Customer\Model\Session;
use Magento\Customer\Model\Vat;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\Event\Observer;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Event\ObserverInterface;
use Magento\Quote\Api\Data\ShippingAssignmentInterface;
use Magento\Quote\Model\Quote;

/**
 * Handle customer VAT number on collect_totals_before event of quote address.
 *
 * @SuppressWarnings(PHPMD.CookieAndSessionMisuse)
 */
class CollectTotalsObserver implements ObserverInterface
{
    /**
     * @var AddressRepositoryInterface
     */
    private $addressRepository;

    /**
     * @var Session
     */
    private $customerSession;

    /**
     * @var Address
     */
    protected $customerAddressHelper;

    /**
     * @var Vat
     */
    protected $customerVat;

    /**
     * @var VatValidator
     */
    protected $vatValidator;

    /**
     * @var CustomerInterfaceFactory
     */
    protected $customerDataFactory;

    /**
     * @var GroupManagementInterface
     */
    protected $groupManagement;

    /**
     * @var CustomerRepositoryInterface
     */
    private $customerRepository;

    /**
     * @var bool
     */
    private $keepQuoteGroup;

    /**
     * Initialize dependencies.
     *
     * @param Address $customerAddressHelper
     * @param Vat $customerVat
     * @param VatValidator $vatValidator
     * @param CustomerInterfaceFactory $customerDataFactory
     * @param GroupManagementInterface $groupManagement
     * @param AddressRepositoryInterface $addressRepository
     * @param Session $customerSession
     * @param CustomerRepositoryInterface|null $customerRepository
     * @param bool $keepQuoteGroup Keep the quote group for an address without a VAT ID, as it is selected by hand
     */
    public function __construct(
        Address $customerAddressHelper,
        Vat $customerVat,
        VatValidator $vatValidator,
        CustomerInterfaceFactory $customerDataFactory,
        GroupManagementInterface $groupManagement,
        AddressRepositoryInterface $addressRepository,
        Session $customerSession,
        ?CustomerRepositoryInterface $customerRepository = null,
        bool $keepQuoteGroup = false
    ) {
        $this->customerVat = $customerVat;
        $this->customerAddressHelper = $customerAddressHelper;
        $this->vatValidator = $vatValidator;
        $this->customerDataFactory = $customerDataFactory;
        $this->groupManagement = $groupManagement;
        $this->addressRepository = $addressRepository;
        $this->customerSession = $customerSession;
        $this->customerRepository = $customerRepository
            ?? ObjectManager::getInstance()->get(CustomerRepositoryInterface::class);
        $this->keepQuoteGroup = $keepQuoteGroup;
    }

    /**
     * Handle customer VAT number if needed on collect_totals_before event of quote address
     *
     * @param Observer $observer
     * @return void
     * @SuppressWarnings(PHPMD.CyclomaticComplexity)
     */
    public function execute(Observer $observer)
    {
        /** @var ShippingAssignmentInterface $shippingAssignment */
        $shippingAssignment = $observer->getShippingAssignment();
        /** @var Quote $quote */
        $quote = $observer->getQuote();
        /** @var Quote\Address $address */
        $address = $shippingAssignment->getShipping()->getAddress();

        $customer = $quote->getCustomer();
        $storeId = $customer->getStoreId();

        if ($customer->getDisableAutoGroupChange() || !$this->vatValidator->isEnabled($address, $storeId)) {
            return;
        }
        $customerCountryCode = $address->getCountryId();
        $customerVatNumber = $address->getVatId();

        /** try to get data from customer if quote address needed data is empty */
        if (empty($customerCountryCode) && empty($customerVatNumber) && $customer->getDefaultShipping()) {
            $customerAddress = $this->addressRepository->getById($customer->getDefaultShipping());

            $customerCountryCode = $customerAddress->getCountryId();
            $customerVatNumber = $customerAddress->getVatId();
            $address->setCountryId($customerCountryCode);
            $address->setVatId($customerVatNumber);
        }

        $groupId = null;
        if (empty($customerVatNumber) || false == $this->customerVat->isCountryInEU($customerCountryCode)) {
            $groupId = $customer->getId() ? $this->getGroupIdWithoutValidVatId($quote, $customer, $storeId) :
                $this->groupManagement->getNotLoggedInGroup()->getId();
        } else {
            // Magento always has to emulate group even if customer uses default billing/shipping address
            $groupId = $this->customerVat->getCustomerGroupIdBasedOnVatNumber(
                $customerCountryCode,
                $this->vatValidator->validate($address, $storeId),
                $storeId
            );
        }

        if ($groupId !== null) {
            $address->setPrevQuoteCustomerGroupId($quote->getCustomerGroupId());
            $quote->setCustomerGroupId($groupId);
            $this->customerSession->setCustomerGroupId($groupId);
            $customer->setGroupId($groupId);
            $customer->setEmail($customer->getEmail() ?: $quote->getCustomerEmail());
            $quote->setCustomer($customer);
        }
    }

    /**
     * Get the customer group for an address without a VAT ID or outside the EU.
     *
     * The quote may still carry a group that VAT validation assigned for another address, so such a group is
     * replaced with the group of the customer account, or with the default group when the account is in a group
     * assigned by VAT validation too. Any other quote group, such as Wholesale, stays. In the admin the group is
     * selected on the order form, so it always stays there.
     *
     * @param Quote $quote
     * @param \Magento\Customer\Api\Data\CustomerInterface $customer
     * @param int|null $storeId
     * @return int|null
     */
    private function getGroupIdWithoutValidVatId($quote, $customer, $storeId)
    {
        if ($this->keepQuoteGroup) {
            return $quote->getCustomerGroupId();
        }

        $groupId = $quote->getCustomerGroupId();
        $vatGroupIds = $this->customerVat->getVatValidationGroupIds($storeId);
        if (!in_array((int)$groupId, $vatGroupIds, true)) {
            return $groupId;
        }

        // Loads the group from the database, so only for a group that VAT validation may have assigned
        $defaultGroupId = $this->groupManagement->getDefaultGroup($storeId)->getId();
        if ((int)$groupId === (int)$defaultGroupId) {
            return $groupId;
        }

        try {
            $groupId = $this->customerRepository->getById($customer->getId())->getGroupId();
        } catch (NoSuchEntityException $e) {
            return $defaultGroupId;
        }

        return in_array((int)$groupId, $vatGroupIds, true) ? $defaultGroupId : $groupId;
    }
}
