<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
namespace Magento\Sales\Model\Config\Backend\Grid;

use Magento\Framework\App\Cache\Type\Config;

/**
 * Backend model for global configuration value
 * 'dev/grid/async_indexing'.
 */
class AsyncIndexing extends \Magento\Framework\App\Config\Value
{
    /**
     * Dispatches corresponding event after saving of configuration
     * value if it was changed.
     *
     * Dispatches next events:
     *
     * - config_data_dev_grid_async_indexing_enabled
     * - config_data_dev_grid_async_indexing_disabled
     *
     * @return $this
     */
    public function afterSave()
    {
        if ($this->isValueChanged()) {
            $state = $this->getValue() ? 'enabled' : 'disabled';
            if ($state === 'disabled') {
                // Entities saved while the grids are synced must already be added to them directly.
                $this->_getResource()->addCommitCallback(function (): void {
                    $this->cacheTypeList->cleanType(Config::TYPE_IDENTIFIER);
                });
            }

            $this->_eventManager->dispatch(
                $this->_eventPrefix . '_dev_grid_async_indexing_' . $state,
                $this->_getEventData()
            );
        }

        return $this;
    }
}
