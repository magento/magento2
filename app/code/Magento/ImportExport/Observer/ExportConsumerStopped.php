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
    public function __construct(private readonly Attempt $attempt)
    {
    }

    public function execute(Observer $observer): void
    {
        if ($observer->getEvent()->getConsumerName() === 'exportProcessor') {
            $this->attempt->stopped((string)$observer->getEvent()->getRunToken());
        }
    }
}
