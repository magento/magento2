<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Checkout\ViewModel\Cart;

use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Framework\View\LayoutInterface;

/**
 * Tells whether a block of the current layout is going to be displayed.
 */
class BlockVisibility implements ArgumentInterface
{
    /**
     * @param LayoutInterface $layout
     */
    public function __construct(
        private readonly LayoutInterface $layout
    ) {
    }

    /**
     * Check that the block exists in the layout and is not hidden with display="false".
     *
     * @param string $blockName
     * @return bool
     */
    public function isDisplayed(string $blockName): bool
    {
        if (!$this->layout->isBlock($blockName)) {
            return false;
        }
        $display = $this->layout->getElementProperty($blockName, 'display');

        return $display === '' || $display === false || $display === null
            || filter_var($display, FILTER_VALIDATE_BOOLEAN);
    }
}
