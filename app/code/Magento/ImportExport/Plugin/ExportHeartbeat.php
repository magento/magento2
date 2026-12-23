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
    /**
     * @param Attempt $attempt
     */
    public function __construct(private readonly Attempt $attempt)
    {
    }

    /**
     * Keep the plugin signature while tracking activity independently of row contents.
     *
     * @param Csv $subject
     * @param array $row
     * @return void
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function beforeWriteRow(Csv $subject, array $row): void
    {
        $this->attempt->heartbeat();
    }
}
