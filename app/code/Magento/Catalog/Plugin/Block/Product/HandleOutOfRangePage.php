<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Catalog\Plugin\Block\Product;

use Magento\Catalog\Block\Product\ListProduct;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Layer\Category as CategoryLayer;
use Magento\Catalog\Model\Product\ProductList\OutOfRangePage;

/**
 * Checks the listing marked as the main one in layout for a page number past the last page once it is loaded
 */
class HandleOutOfRangePage
{
    /**
     * Layout argument that marks the listing whose pagination decides the response of the page
     */
    public const HANDLE_OUT_OF_RANGE_PAGE = 'handle_out_of_range_page';

    /**
     * @param OutOfRangePage $outOfRangePage
     */
    public function __construct(
        private readonly OutOfRangePage $outOfRangePage
    ) {
    }

    /**
     * Run the check after the block has applied the toolbar to its collection and loaded it
     *
     * @param ListProduct $subject
     * @param string $result
     * @return string
     */
    public function afterToHtml(ListProduct $subject, $result)
    {
        if ($subject->getData(self::HANDLE_OUT_OF_RANGE_PAGE)
            && !$this->isStaticBlockCategory($subject)
        ) {
            $this->outOfRangePage->handle($subject->getLoadedProductCollection());
        }

        return $result;
    }

    /**
     * Check whether the listing belongs to a category that shows its static block only
     *
     * An anchor category in this mode shows its products once a layer filter is active, see
     * \Magento\Catalog\Block\Category\View::isContentMode().
     *
     * @param ListProduct $subject
     * @return bool
     */
    private function isStaticBlockCategory(ListProduct $subject): bool
    {
        $layer = $subject->getLayer();
        if (!$layer instanceof CategoryLayer) {
            return false;
        }
        $category = $layer->getCurrentCategory();

        return $category->getDisplayMode() === Category::DM_PAGE
            && !($category->getIsAnchor() && $layer->getState()->getFilters());
    }
}
