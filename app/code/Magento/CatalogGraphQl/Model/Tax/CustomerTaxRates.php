<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CatalogGraphQl\Model\Tax;

use Magento\Customer\Model\Session;
use Magento\Framework\Api\FilterBuilder;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\DataObject;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Tax\Api\TaxClassManagementInterface;
use Magento\Tax\Api\TaxClassRepositoryInterface;
use Magento\Tax\Helper\Data as TaxHelper;
use Magento\Tax\Model\Calculation;
use Magento\Tax\Model\ClassModel;

/**
 * Tax rates with which prices are shown to the customer of a GraphQL request
 *
 * A customer who is identified by a token has no tax addresses in the session. The rates are then those of the default
 * addresses of the customer, as in the calculation of the price.
 *
 * @SuppressWarnings(PHPMD.CookieAndSessionMisuse)
 */
class CustomerTaxRates implements ResetAfterRequestInterface
{
    /**
     * @var DataObject[]
     */
    private array $rateRequests = [];

    /**
     * @var int[]|null
     */
    private ?array $productTaxClassIds = null;

    /**
     * @param Session $customerSession
     * @param TaxHelper $taxHelper
     * @param Calculation $taxCalculation
     * @param StoreManagerInterface $storeManager
     * @param TaxClassRepositoryInterface $taxClassRepository
     * @param FilterBuilder $filterBuilder
     * @param SearchCriteriaBuilder $searchCriteriaBuilder
     */
    public function __construct(
        private readonly Session $customerSession,
        private readonly TaxHelper $taxHelper,
        private readonly Calculation $taxCalculation,
        private readonly StoreManagerInterface $storeManager,
        private readonly TaxClassRepositoryInterface $taxClassRepository,
        private readonly FilterBuilder $filterBuilder,
        private readonly SearchCriteriaBuilder $searchCriteriaBuilder
    ) {
    }

    /**
     * Whether customers can see different prices because of their addresses
     *
     * @return bool
     */
    public function isApplicable(): bool
    {
        return $this->customerSession->getCustomerId() && $this->taxHelper->isCatalogPriceDisplayAffectedByTax();
    }

    /**
     * Get the IDs of the tax rates that apply to a product tax class
     *
     * @param int $productTaxClassId
     * @return array
     */
    public function getRateIds(int $productTaxClassId): array
    {
        $customerId = $this->customerSession->getCustomerId();
        $storeId = $this->storeManager->getStore()->getId();
        $key = $customerId . '|' . $storeId;
        if (!isset($this->rateRequests[$key])) {
            $shippingAddress = $this->customerSession->getDefaultTaxShippingAddress();
            $billingAddress = $this->customerSession->getDefaultTaxBillingAddress();
            $this->rateRequests[$key] = $this->taxCalculation->getRateRequest(
                $shippingAddress ? new DataObject($shippingAddress) : null,
                $billingAddress ? new DataObject($billingAddress) : null,
                null,
                $storeId,
                $customerId
            );
        }
        $rateRequest = $this->rateRequests[$key];
        $rateRequest->setProductClassId($productTaxClassId);

        return $this->taxCalculation->getResource()->getRateIds($rateRequest);
    }

    /**
     * Get the IDs of the tax rates that apply to each product tax class
     *
     * @return array
     */
    public function getRateIdsByProductTaxClass(): array
    {
        $rateIds = [];
        foreach ($this->getProductTaxClassIds() as $productTaxClassId) {
            $rateIds[$productTaxClassId] = $this->getRateIds($productTaxClassId);
        }

        return $rateIds;
    }

    /**
     * @inheritDoc
     */
    public function _resetState(): void
    {
        $this->rateRequests = [];
        $this->productTaxClassIds = null;
    }

    /**
     * Get the IDs of all product tax classes
     *
     * @return int[]
     */
    private function getProductTaxClassIds(): array
    {
        if ($this->productTaxClassIds === null) {
            $filter = $this->filterBuilder->setField(ClassModel::KEY_TYPE)
                ->setValue(TaxClassManagementInterface::TYPE_PRODUCT)
                ->create();
            $searchCriteria = $this->searchCriteriaBuilder->addFilters([$filter])->create();
            $this->productTaxClassIds = [];
            foreach ($this->taxClassRepository->getList($searchCriteria)->getItems() as $taxClass) {
                $this->productTaxClassIds[] = (int)$taxClass->getClassId();
            }
        }

        return $this->productTaxClassIds;
    }
}
