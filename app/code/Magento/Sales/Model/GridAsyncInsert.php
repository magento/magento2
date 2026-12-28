<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
namespace Magento\Sales\Model;

use Magento\Framework\Lock\LockManagerInterface;
use Magento\Sales\Model\ResourceModel\Grid;
use Psr\Log\LoggerInterface;

/**
 * Sales entity grids indexing observer.
 *
 * Performs handling of events and cron jobs related to indexing
 * of Order, Invoice, Shipment and Creditmemo grids.
 */
class GridAsyncInsert
{
    /**
     * Seconds to wait for a scheduled run when asynchronous indexing is disabled.
     */
    private const DISABLE_LOCK_TIMEOUT = 60;

    /**
     * Entity grid model.
     *
     * @var \Magento\Sales\Model\ResourceModel\GridInterface
     */
    protected $entityGrid;

    /**
     * Global configuration storage.
     *
     * @var \Magento\Framework\App\Config\ScopeConfigInterface
     */
    protected $globalConfig;

    /**
     * @var LockManagerInterface|null
     */
    private $lockManager;

    /**
     * @var LoggerInterface|null
     */
    private $logger;

    /**
     * @var string
     */
    private $lockName;

    /**
     * @param \Magento\Sales\Model\ResourceModel\GridInterface $entityGrid
     * @param \Magento\Framework\App\Config\ScopeConfigInterface $globalConfig
     * @param LockManagerInterface|null $lockManager
     * @param LoggerInterface|null $logger
     * @param string $lockName
     */
    public function __construct(
        \Magento\Sales\Model\ResourceModel\GridInterface $entityGrid,
        \Magento\Framework\App\Config\ScopeConfigInterface $globalConfig,
        ?LockManagerInterface $lockManager = null,
        ?LoggerInterface $logger = null,
        string $lockName = ''
    ) {
        $this->entityGrid = $entityGrid;
        $this->globalConfig = $globalConfig;
        $this->lockManager = $lockManager;
        $this->logger = $logger;
        $this->lockName = $lockName;
    }

    /**
     * Handles asynchronous insertion of the new entity into corresponding grid during cron job.
     *
     * Works only if asynchronous grid indexing is enabled
     * in global settings.
     *
     * @return void
     */
    public function asyncInsert()
    {
        $this->execute(0, function (): void {
            $this->entityGrid->refreshBySchedule();
        });
    }

    /**
     * Syncs the grid completely before asynchronous indexing is disabled, as no scheduled run follows.
     *
     * Waits for a scheduled run that is in progress. Used in the config_data_dev_grid_async_indexing_disabled event,
     * when asynchronous grid indexing is still enabled in the loaded configuration.
     *
     * @return void
     */
    public function asyncInsertAll(): void
    {
        $this->execute(self::DISABLE_LOCK_TIMEOUT, function (): void {
            if ($this->entityGrid instanceof Grid) {
                $this->entityGrid->refreshAll();
            } else {
                $this->entityGrid->refreshBySchedule();
            }
        });
    }

    /**
     * Refreshes the grid under its lock if asynchronous grid indexing is enabled.
     *
     * @param int $lockTimeout
     * @param callable $refresh
     * @return void
     */
    private function execute(int $lockTimeout, callable $refresh): void
    {
        if (!$this->globalConfig->getValue('dev/grid/async_indexing')) {
            return;
        }
        if (!$this->lockManager || $this->lockName === '') {
            $refresh();
            return;
        }
        if (!$this->lockManager->lock($this->lockName, $lockTimeout)) {
            if ($this->logger) {
                $this->logger->warning(
                    sprintf('Grid async insert is locked: %s, skipping run', $this->lockName)
                );
            }
            return;
        }
        try {
            $refresh();
        } finally {
            $this->lockManager->unlock($this->lockName);
        }
    }
}
