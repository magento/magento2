<?php
/**
 * Copyright 2013 Adobe
 * All Rights Reserved.
 */
namespace Magento\Paypal\Model\System\Config\Source;

use Magento\Directory\Model\ResourceModel\Country\Collection;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;

/**
 * Source model for merchant countries supported by PayPal
 */
class MerchantCountry implements \Magento\Framework\Option\ArrayInterface, ResetAfterRequestInterface
{
    /**
     * @var \Magento\Paypal\Model\ConfigFactory
     */
    protected $_configFactory;

    /**
     * @var \Magento\Directory\Model\ResourceModel\Country\CollectionFactory
     */
    protected $_countryCollectionFactory;

    /**
     * @var Collection|null
     */
    private ?Collection $countryCollection = null;

    /**
     * @var array|null
     */
    private ?array $supportedCountries = null;

    /**
     * @param \Magento\Paypal\Model\ConfigFactory $configFactory
     * @param \Magento\Directory\Model\ResourceModel\Country\CollectionFactory $countryCollectionFactory
     */
    public function __construct(
        \Magento\Paypal\Model\ConfigFactory $configFactory,
        \Magento\Directory\Model\ResourceModel\Country\CollectionFactory $countryCollectionFactory
    ) {
        $this->_configFactory = $configFactory;
        $this->_countryCollectionFactory = $countryCollectionFactory;
    }

    /**
     * Build options using current locale and scope settings.
     *
     * @param bool $isMultiselect
     * @return array
     */
    public function toOptionArray($isMultiselect = false)
    {
        $supported = $this->_configFactory->create()->getSupportedMerchantCountryCodes();
        if ($this->countryCollection === null || $this->supportedCountries !== $supported) {
            $collection = $this->_countryCollectionFactory->create()->addCountryCodeFilter($supported, 'iso2');
            $collection->loadData();
            $this->countryCollection = $collection;
            $this->supportedCountries = $supported;
        }
        $options = $this->countryCollection->toOptionArray(
            $isMultiselect ? false : __('--Please Select--')
        );

        return $options;
    }

    /**
     * @inheritdoc
     */
    public function _resetState(): void
    {
        $this->countryCollection = null;
        $this->supportedCountries = null;
    }
}
