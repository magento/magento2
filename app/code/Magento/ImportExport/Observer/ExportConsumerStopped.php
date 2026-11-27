<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\ImportExport\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\ImportExport\Model\Export\Attempt;

class ExportConsumerStopped implements ObserverInterface
{
    /**
     * @param Attempt $attempt
     */
    public function __construct(private readonly Attempt $attempt)
    {
    }

    /**
     * Reconcile only the terminated export consumer.
     *
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        if ($observer->getEvent()->getConsumerName() === 'exportProcessor') {
            $this->attempt->stopped((string)$observer->getEvent()->getRunToken());
        }
    }
}
