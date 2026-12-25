<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\ImportExport\Cron;

use Magento\ImportExport\Model\Export\Attempt;

class ExportAttemptCleanup
{
    /**
     * @param Attempt $attempt
     */
    public function __construct(private readonly Attempt $attempt)
    {
    }

    /**
     * Reconcile pending export notifications and safe cleanup.
     *
     * @return void
     */
    public function execute(): void
    {
        $this->attempt->reconcile();
    }
}
