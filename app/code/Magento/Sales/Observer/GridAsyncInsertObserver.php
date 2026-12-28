<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
namespace Magento\Sales\Observer;

use Magento\Framework\Event\ObserverInterface;

/**
 * Sales entity grids indexing observer.
 *
 * Performs handling of events related to indexing
 * of Order, Invoice, Shipment and Creditmemo grids.
 */
class GridAsyncInsertObserver implements ObserverInterface
{
    /**
     * @var \Magento\Sales\Model\GridAsyncInsert
     */
    protected $asyncInsert;

    /**
     * @param \Magento\Sales\Model\GridAsyncInsert $asyncInsert
     */
    public function __construct(
        \Magento\Sales\Model\GridAsyncInsert $asyncInsert
    ) {
        $this->asyncInsert = $asyncInsert;
    }

    /**
     * Syncs the corresponding grid completely when asynchronous indexing is disabled.
     *
     * Used in the next events:
     *
     * - config_data_dev_grid_async_indexing_disabled
     *
     * Works only if asynchronous grid indexing is enabled
     * in global settings.
     *
     * Runs after the setting is committed. Within its transaction, changes made by a scheduled run
     * that was waited for would not be visible.
     *
     * @param \Magento\Framework\Event\Observer $observer
     * @return void
     */
    public function execute(\Magento\Framework\Event\Observer $observer)
    {
        $resource = $observer->getEvent()->getDataObject()?->getResource();
        if ($resource && $resource->getConnection()->getTransactionLevel() > 0) {
            $resource->addCommitCallback([$this->asyncInsert, 'asyncInsertAll']);
        } else {
            $this->asyncInsert->asyncInsertAll();
        }
    }
}
