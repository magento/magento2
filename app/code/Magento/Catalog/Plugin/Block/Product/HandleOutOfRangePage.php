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
use Magento\Framework\App\Request\Http;

/**
 * Checks the main listing of a page for a page number past the last page once it is loaded
 */
class HandleOutOfRangePage
{
    /**
     * @param OutOfRangePage $outOfRangePage
     * @param Http $request
     * @param string[] $mainListings Layout name of the main listing block by lowercase full action name
     */
    public function __construct(
        private readonly OutOfRangePage $outOfRangePage,
        private readonly Http $request,
        private readonly array $mainListings = []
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
        if ($this->isMainListing($subject) && !$this->isStaticBlockCategory($subject)) {
            $this->outOfRangePage->handle($subject->getLoadedProductCollection());
        }

        return $result;
    }

    /**
     * Check whether the pagination of the listing decides the response of the current page
     *
     * The request keeps the letter case of the URL in the action name, layout handles are lowercase.
     *
     * @param ListProduct $subject
     * @return bool
     */
    private function isMainListing(ListProduct $subject): bool
    {
        $mainListing = $this->mainListings[strtolower($this->request->getFullActionName())] ?? null;

        return $mainListing !== null && $subject->getNameInLayout() === $mainListing;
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
