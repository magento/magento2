<?php
/**
 * Copyright 2019 Adobe
 * All Rights Reserved.
 */

declare(strict_types=1);

namespace Magento\SalesRule\Observer;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Rule\Model\Condition\AbstractCondition;
use Magento\SalesRule\Model\Rule;
use Magento\SalesRule\Model\Spi\RuleQuoteRecollectTotalsInterface;

/**
 * Forces related quotes to be recollected for inactive rule.
 */
class RuleQuoteRecollectTotalsObserver implements ObserverInterface
{
    /**
     * Rule fields that decide whether a quote gets the discount of the rule, and how much
     */
    private const DISCOUNT_FIELDS = [
        'simple_action',
        'discount_amount',
        'discount_qty',
        'discount_step',
        'apply_to_shipping',
        'simple_free_shipping',
        'stop_rules_processing',
        'sort_order',
        'coupon_type',
        'use_auto_generation',
        'uses_per_customer',
    ];

    /**
     * Rule fields that hold the dates the rule is valid between
     */
    private const DATE_FIELDS = ['from_date', 'to_date'];

    /**
     * Rule fields that hold the websites and the customer groups the rule is valid for
     */
    private const ID_LIST_FIELDS = ['website_ids', 'customer_group_ids'];

    /**
     * @var RuleQuoteRecollectTotalsInterface
     */
    private $recollectTotals;

    /**
     * @var Json
     */
    private $serializer;

    /**
     * Initializes dependencies
     *
     * @param RuleQuoteRecollectTotalsInterface $recollectTotals
     * @param Json|null $serializer
     */
    public function __construct(RuleQuoteRecollectTotalsInterface $recollectTotals, ?Json $serializer = null)
    {
        $this->recollectTotals = $recollectTotals;
        $this->serializer = $serializer ?: ObjectManager::getInstance()->get(Json::class);
    }

    /**
     * Forces related quotes to be recollected, if the rule was disabled, deleted or its discount was changed.
     *
     * @param Observer $observer
     * @return void
     */
    public function execute(Observer $observer): void
    {
        /** @var Rule $rule */
        $rule = $observer->getRule();
        if (!$rule->isObjectNew()
            && ($rule->isDeleted()
                || ($rule->dataHasChangedFor('is_active') && !$rule->getIsActive())
                || ($rule->getIsActive() && $this->isDiscountChanged($rule)))
        ) {
            $this->recollectTotals->execute((int) $rule->getId());
        }
    }

    /**
     * Check whether the rule was changed in a way that changes the discount of the quotes it is applied to
     *
     * @param Rule $rule
     * @return bool
     */
    private function isDiscountChanged(Rule $rule): bool
    {
        return $this->isFieldChanged($rule)
            || $this->isIdListChanged($rule)
            || $this->isCombineChanged($rule, 'conditions')
            || $this->isCombineChanged($rule, 'actions');
    }

    /**
     * Check whether one of the plain fields or of the dates of the rule was changed
     *
     * @param Rule $rule
     * @return bool
     */
    private function isFieldChanged(Rule $rule): bool
    {
        foreach (self::DISCOUNT_FIELDS as $field) {
            if ($this->getScalar($rule->getData($field)) !== $this->getScalar($rule->getOrigData($field))) {
                return true;
            }
        }
        foreach (self::DATE_FIELDS as $field) {
            if ($this->formatDate($rule->getData($field)) !== $this->formatDate($rule->getOrigData($field))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check whether the websites or the customer groups of the rule were changed
     *
     * A list that the rule does not hold was not saved, and a list that was not loaded cannot be compared.
     *
     * @param Rule $rule
     * @return bool
     */
    private function isIdListChanged(Rule $rule): bool
    {
        foreach (self::ID_LIST_FIELDS as $field) {
            if ($rule->hasData($field)
                && $rule->getOrigData($field) !== null
                && $this->getIds($rule->getData($field)) !== $this->getIds($rule->getOrigData($field))
            ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check whether the conditions or the actions of the rule differ from the stored ones
     *
     * The serialized field of the rule is not compared, because the rule removes it once the conditions are read.
     * The stored value is first compared as it is. Only if it differs, it is brought to the form the rule writes
     * now, because a rule that was written by another version or by an import can hold the same conditions in
     * another form: without the keys that are filled on a save, or with numbers where the rule writes strings.
     * The values are compared as strings: 101 and 0101 are the same number, but not the same SKU.
     *
     * @param Rule $rule
     * @param string $prefix
     * @return bool
     */
    private function isCombineChanged(Rule $rule, string $prefix): bool
    {
        $isActions = $prefix === 'actions';
        $current = ($isActions ? $rule->getActions() : $rule->getConditions())->asArray();
        $origSerialized = $rule->getOrigData($prefix . '_serialized');
        $orig = $origSerialized ? $this->serializer->unserialize($origSerialized) : [];
        if ($current === $orig) {
            return false;
        }

        $stored = $isActions ? $rule->getActionsInstance() : $rule->getConditionsInstance();
        $stored->setData('rule', $rule);
        $stored->setData('prefix', $prefix);
        if ($orig && is_array($orig)) {
            $stored->loadArray($orig);
        }

        return $this->normalize($current) !== $this->normalize($stored->asArray());
    }

    /**
     * Bring the values of the conditions to strings, so that the same value in another type is not a change
     *
     * A value that is not set is null or false, depending on where the conditions come from: both are read as empty.
     *
     * @param mixed $value
     * @return array|string
     */
    private function normalize($value)
    {
        if (is_array($value)) {
            return array_map([$this, 'normalize'], $value);
        }

        return $value === true ? '1' : (string)$value;
    }

    /**
     * Bring a list of ids, which is an array or a comma separated string, to a sorted list of integers
     *
     * @param mixed $ids
     * @return int[]
     */
    private function getIds($ids): array
    {
        if (!is_array($ids)) {
            $ids = (string)$ids === '' ? [] : explode(',', (string)$ids);
        }
        $ids = array_unique(array_map('intval', $ids));
        sort($ids);

        return $ids;
    }

    /**
     * Get the value of a field of the rule in one form, whatever the rule was filled from
     *
     * A number is a string after a load and a number after a save through the API. An empty value is replaced by
     * a database expression when the rule is saved, so everything that is not a value is read as zero.
     *
     * @param mixed $value
     * @return float|string
     */
    private function getScalar($value)
    {
        if (!is_scalar($value) || $value === '' || is_bool($value)) {
            return (float)(is_bool($value) ? $value : 0);
        }

        return is_numeric($value) ? (float)$value : (string)$value;
    }

    /**
     * Bring a date of the rule, which is a string or a date object depending on how the rule was filled, to one form
     *
     * @param mixed $date
     * @return string
     */
    private function formatDate($date): string
    {
        if ($date instanceof \DateTimeInterface) {
            return $date->format('Y-m-d');
        }

        return $date ? substr((string)$date, 0, 10) : '';
    }
}
