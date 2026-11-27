<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\ImportExport\Plugin;

use Magento\ImportExport\Model\Export\Adapter\Csv;
use Magento\ImportExport\Model\Export\Attempt;

class ExportHeartbeat
{
    public function __construct(private readonly Attempt $attempt)
    {
    }

    public function beforeWriteRow(Csv $subject, array $row): void
    {
        $this->attempt->heartbeat();
    }
}
