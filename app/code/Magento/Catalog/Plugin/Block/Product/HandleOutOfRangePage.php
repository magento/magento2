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
use Magento\Framework\App\Request\Http as HttpRequest;

/**
 * Checks the main product listing of the configured pages for a page number past the last page once it is loaded
 */
class HandleOutOfRangePage
{
    /**
     * @param OutOfRangePage $outOfRangePage
     * @param HttpRequest $request
     * @param string[] $fullActionNames
     */
    public function __construct(
        private readonly OutOfRangePage $outOfRangePage,
        private readonly HttpRequest $request,
        private readonly array $fullActionNames = []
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
        if (in_array($this->request->getFullActionName(), $this->fullActionNames, true)
            && !$this->isStaticBlockCategory($subject)
        ) {
            $this->outOfRangePage->handle($subject->getLoadedProductCollection());
        }

        return $result;
    }

    /**
     * Check whether the listing belongs to a category that shows its static block only
     *
     * @param ListProduct $subject
     * @return bool
     */
    private function isStaticBlockCategory(ListProduct $subject): bool
    {
        $layer = $subject->getLayer();

        return $layer instanceof CategoryLayer
            && $layer->getCurrentCategory()->getDisplayMode() === Category::DM_PAGE;
    }
}
