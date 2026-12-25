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
     * Rule fields that decide the discount of a quote the rule is applied to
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
    ];

    /**
     * Rule fields that hold the dates the rule is valid between
     */
    private const DATE_FIELDS = ['from_date', 'to_date'];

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
        foreach (self::DISCOUNT_FIELDS as $field) {
            if ($this->getScalar($rule->getData($field)) != $this->getScalar($rule->getOrigData($field))) {
                return true;
            }
        }
        foreach (self::DATE_FIELDS as $field) {
            if ($this->formatDate($rule->getData($field)) !== $this->formatDate($rule->getOrigData($field))) {
                return true;
            }
        }

        return $this->isCombineChanged($rule->getConditions(), $rule->getOrigData('conditions_serialized'))
            || $this->isCombineChanged($rule->getActions(), $rule->getOrigData('actions_serialized'));
    }

    /**
     * Check whether the conditions or the actions of the rule differ from the stored ones
     *
     * The serialized field of the rule is not compared, because the rule removes it once the conditions are read.
     *
     * @param AbstractCondition $combine
     * @param string|null $origSerialized
     * @return bool
     */
    private function isCombineChanged(AbstractCondition $combine, ?string $origSerialized): bool
    {
        return $combine->asArray() != ($origSerialized ? $this->serializer->unserialize($origSerialized) : []);
    }

    /**
     * Get the value of a field of the rule as it is stored
     *
     * An empty value is replaced by a database expression when the rule is saved, so it is read as empty here.
     *
     * @param mixed $value
     * @return mixed
     */
    private function getScalar($value)
    {
        return is_scalar($value) ? $value : null;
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
