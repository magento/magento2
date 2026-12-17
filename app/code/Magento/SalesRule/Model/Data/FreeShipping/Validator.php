<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */

declare(strict_types=1);

namespace Magento\SalesRule\Model\Data\FreeShipping;

use InvalidArgumentException;
use Magento\Framework\Validator\AbstractValidator;
use Magento\SalesRule\Api\Data\RuleInterface;

/**
 * Accepts a numeric free shipping value or one of the free shipping constants of the rule data interface
 */
class Validator extends AbstractValidator
{
    private const CONSTANTS = [
        RuleInterface::FREE_SHIPPING_NONE,
        RuleInterface::FREE_SHIPPING_MATCHING_ITEMS_ONLY,
        RuleInterface::FREE_SHIPPING_WITH_MATCHING_ITEMS,
    ];

    /**
     * @inheritDoc
     */
    public function isValid($value)
    {
        $this->_clearMessages();
        if (!$value instanceof RuleInterface) {
            throw new InvalidArgumentException('Expected instance of ' . RuleInterface::class);
        }
        $freeShipping = $value->getSimpleFreeShipping();
        if ($freeShipping === null
            || $freeShipping === ''
            || is_numeric($freeShipping)
            || in_array($freeShipping, self::CONSTANTS, true)
        ) {
            return true;
        }
        $this->_addMessages([__(
            'Invalid value of "%value" provided for the %fieldName field.',
            ['fieldName' => 'simple_free_shipping', 'value' => $freeShipping]
        )]);
        return false;
    }
}
