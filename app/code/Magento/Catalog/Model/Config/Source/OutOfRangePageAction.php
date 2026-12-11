<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Catalog\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Responses to a product listing page requested with a page number past the last page
 */
class OutOfRangePageAction implements OptionSourceInterface
{
    public const REDIRECT = 'redirect';

    public const GONE = 'gone';

    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => self::REDIRECT, 'label' => __('Redirect to the Last Page (301)')],
            ['value' => self::GONE, 'label' => __('Gone (410)')],
        ];
    }
}
