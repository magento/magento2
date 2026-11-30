<?php
/**
 * Copyright 2017 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Catalog\Observer;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 *  Set value for Special Price start date
 */
class SetSpecialPriceStartDate implements ObserverInterface
{
    /**
     * @var TimezoneInterface
     */
    private $localeDate;

    /**
     * @var StoreManagerInterface|null
     */
    private $storeManager;

    /**
     * @param TimezoneInterface $localeDate
     * @param StoreManagerInterface|null $storeManager
     */
    public function __construct(
        TimezoneInterface $localeDate,
        ?StoreManagerInterface $storeManager = null
    ) {
        $this->localeDate = $localeDate;
        $this->storeManager = $storeManager;
    }

    /**
     * Set the current date to Special Price From attribute if it's empty.
     *
     * @param \Magento\Framework\Event\Observer $observer
     * @return $this
     */
    public function execute(\Magento\Framework\Event\Observer $observer)
    {
        /** @var  $product \Magento\Catalog\Model\Product */
        $product = $observer->getEvent()->getProduct();
        if ($product->getSpecialPrice() && $product->getSpecialFromDate() === null) {
            $product->setData('special_from_date', $this->resolveStartDate());
        }
        return $this;
    }

    /**
     * Earliest current store-view date.
     *
     * A website behind the default timezone is then already inside the interval.
     *
     * @return string
     */
    private function resolveStartDate(): string
    {
        $dates = [];
        foreach ($this->getStoreManager()->getStores() as $store) {
            $dates[] = $this->localeDate->scopeDate($store)->format('Y-m-d');
        }
        if ($dates === []) {
            return $this->localeDate->date()->setTime(0, 0)->format('Y-m-d H:i:s');
        }

        return min($dates) . ' 00:00:00';
    }

    /**
     * Store manager, created when the caller did not pass one.
     *
     * @return StoreManagerInterface
     */
    private function getStoreManager(): StoreManagerInterface
    {
        if ($this->storeManager === null) {
            $this->storeManager = ObjectManager::getInstance()->get(StoreManagerInterface::class);
        }

        return $this->storeManager;
    }
}
