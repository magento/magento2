<?php
/**
 * Copyright 2022 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\SalesRule\Test\Unit\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Rule\Model\Condition\AbstractCondition;
use Magento\SalesRule\Model\Rule;
use Magento\SalesRule\Model\Spi\RuleQuoteRecollectTotalsInterface;
use Magento\SalesRule\Observer\RuleQuoteRecollectTotalsObserver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class RuleQuoteRecollectTotalsObserverTest extends TestCase
{
    /**
     * @var RuleQuoteRecollectTotalsInterface|MockObject
     */
    private $ruleQuoteRecollectTotals;

    /**
     * @var RuleQuoteRecollectTotalsObserver
     */
    private $model;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->ruleQuoteRecollectTotals = $this->createMock(RuleQuoteRecollectTotalsInterface::class);
        $this->model = new RuleQuoteRecollectTotalsObserver($this->ruleQuoteRecollectTotals, new Json());
    }

    /**
     * @param array $origData
     * @param array $data
     * @param bool $isDeleted
     * @param bool $recollect
     * @return void
     */
    #[DataProvider('executeDataProvider')]
    public function testExecute(
        array $origData,
        array $data,
        bool $isDeleted,
        bool $recollect
    ): void {
        $this->ruleQuoteRecollectTotals->expects($recollect ? $this->once() : $this->never())
            ->method('execute');
        $rule = $this->createPartialMock(
            Rule::class,
            ['getConditions', 'getActions', 'getConditionsInstance', 'getActionsInstance']
        );
        $rule->method('getConditions')->willReturn($this->createCombineMock($data['conditions'] ?? []));
        $rule->method('getActions')->willReturn($this->createCombineMock($data['actions'] ?? []));
        $rule->method('getConditionsInstance')->willReturn($this->createStoredCombineMock());
        $rule->method('getActionsInstance')->willReturn($this->createStoredCombineMock());
        $id = $data['id'] ?? 1;
        unset($data['id'], $data['conditions'], $data['actions']);
        $rule->isDeleted($isDeleted);
        $rule->setData($origData);
        $rule->setOrigData();
        $rule->setData($data);
        $rule->setId($id);
        $observer = new Observer(['rule' => $rule]);
        $this->model->execute($observer);
    }

    /**
     * Create the conditions or the actions of a rule
     *
     * @param array $asArray
     * @return AbstractCondition|MockObject
     */
    private function createCombineMock(array $asArray): AbstractCondition
    {
        $combine = $this->createMock(AbstractCondition::class);
        $combine->method('asArray')->willReturn($asArray);

        return $combine;
    }

    /**
     * Create the conditions or the actions that the rule fills from the stored array
     *
     * Like the rule, it fills in the keys that the stored array does not have.
     *
     * @return AbstractCondition|MockObject
     */
    private function createStoredCombineMock(): AbstractCondition
    {
        $loaded = [];
        $combine = $this->createMock(AbstractCondition::class);
        $combine->method('loadArray')->willReturnCallback(
            function (array $array) use (&$loaded, $combine) {
                $loaded = $array;

                return $combine;
            }
        );
        $combine->method('asArray')->willReturnCallback(
            function () use (&$loaded) {
                return $loaded + ['value' => '1', 'is_value_processed' => null, 'aggregator' => 'all'];
            }
        );

        return $combine;
    }

    /**
     * @return array[]
     * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
     */
    public static function executeDataProvider(): array
    {
        return [
            [[], ['id' => null], false, false],
            [[], [], false, false],
            [[], [], true, true],
            [[], ['is_active' => false], false, false],
            [[], ['is_active' => true], false, false],
            [['is_active' => false], ['is_active' => false], false, false],
            [['is_active' => false], ['is_active' => true], false, false],
            [['is_active' => true], ['is_active' => false], false, true],
            [['is_active' => true], ['is_active' => true], false, false],
            'discount of an active rule changed' => [
                ['is_active' => true, 'discount_amount' => '10.0000'],
                ['is_active' => true, 'discount_amount' => 20],
                false,
                true
            ],
            'discount of an active rule saved with the same value' => [
                ['is_active' => true, 'discount_amount' => '10.0000'],
                ['is_active' => true, 'discount_amount' => 10],
                false,
                false
            ],
            'empty quantity of an active rule saved as a database expression' => [
                ['is_active' => true, 'discount_qty' => null],
                ['is_active' => true, 'discount_qty' => new \Zend_Db_Expr('NULL')],
                false,
                false
            ],
            'name of an active rule changed' => [
                ['is_active' => true, 'name' => 'Old', 'discount_amount' => '10.0000'],
                ['is_active' => true, 'name' => 'New', 'discount_amount' => '10.0000'],
                false,
                false
            ],
            'discount of an inactive rule changed' => [
                ['is_active' => false, 'discount_amount' => '10.0000'],
                ['is_active' => false, 'discount_amount' => 20],
                false,
                false
            ],
            'end date of an active rule changed' => [
                ['is_active' => true, 'to_date' => '2026-01-01'],
                ['is_active' => true, 'to_date' => new \DateTime('2026-02-01')],
                false,
                true
            ],
            'end date of an active rule saved with the same value' => [
                ['is_active' => true, 'to_date' => '2026-01-01'],
                ['is_active' => true, 'to_date' => new \DateTime('2026-01-01')],
                false,
                false
            ],
            'conditions of an active rule changed' => [
                ['is_active' => true, 'conditions_serialized' => '{"type":"combine","value":"1"}'],
                ['is_active' => true, 'conditions' => ['type' => 'combine', 'value' => '0']],
                false,
                true
            ],
            'conditions of an active rule saved with the same value' => [
                [
                    'is_active' => true,
                    'conditions_serialized' => '{"type":"combine","value":"1","is_value_processed":null,'
                        . '"aggregator":"all"}'
                ],
                [
                    'is_active' => true,
                    'conditions' => [
                        'type' => 'combine',
                        'value' => true,
                        'is_value_processed' => null,
                        'aggregator' => 'all'
                    ]
                ],
                false,
                false
            ],
            'actions of an active rule changed' => [
                ['is_active' => true, 'actions_serialized' => '{"type":"combine","value":"1"}'],
                ['is_active' => true, 'actions' => ['type' => 'combine', 'value' => '0']],
                false,
                true
            ],
            'leading zero added to an action value of an active rule' => [
                ['is_active' => true, 'actions_serialized' => '{"type":"combine","value":"101"}'],
                ['is_active' => true, 'actions' => ['type' => 'combine', 'value' => '0101']],
                false,
                true
            ],
            'conditions of an active rule stored without the keys the rule fills in' => [
                ['is_active' => true, 'conditions_serialized' => '{"type":"combine","value":1}'],
                [
                    'is_active' => true,
                    'conditions' => [
                        'type' => 'combine',
                        'value' => '1',
                        'is_value_processed' => false,
                        'aggregator' => 'all'
                    ]
                ],
                false,
                false
            ],
            'conditions of an active rule stored in another form and changed' => [
                ['is_active' => true, 'conditions_serialized' => '{"type":"combine","value":1}'],
                [
                    'is_active' => true,
                    'conditions' => [
                        'type' => 'combine',
                        'value' => '1',
                        'is_value_processed' => false,
                        'aggregator' => 'any'
                    ]
                ],
                false,
                true
            ],
            'only the usage counter of an active rule changed' => [
                ['is_active' => true, 'times_used' => '1', 'uses_per_coupon' => '0', 'coupon_type' => '2'],
                ['is_active' => true, 'times_used' => 2, 'uses_per_coupon' => 5, 'coupon_type' => '2'],
                false,
                false
            ],
            'coupon type of an active rule changed' => [
                ['is_active' => true, 'coupon_type' => '1'],
                ['is_active' => true, 'coupon_type' => 2],
                false,
                true
            ],
            'uses per customer of an active rule changed' => [
                ['is_active' => true, 'uses_per_customer' => '0'],
                ['is_active' => true, 'uses_per_customer' => '1'],
                false,
                true
            ],
            'empty numbers of an active rule saved from a form' => [
                ['is_active' => true, 'uses_per_customer' => '0', 'discount_step' => '0', 'discount_qty' => null],
                ['is_active' => true, 'uses_per_customer' => '', 'discount_step' => '', 'discount_qty' => ''],
                false,
                false
            ],
            'website of an active rule removed' => [
                ['is_active' => true, 'website_ids' => ['1', '2']],
                ['is_active' => true, 'website_ids' => ['1']],
                false,
                true
            ],
            'customer group of an active rule removed' => [
                ['is_active' => true, 'customer_group_ids' => ['0', '1']],
                ['is_active' => true, 'customer_group_ids' => '1'],
                false,
                true
            ],
            'websites and customer groups of an active rule saved in another order and form' => [
                ['is_active' => true, 'website_ids' => ['1', '2'], 'customer_group_ids' => ['0', '1']],
                ['is_active' => true, 'website_ids' => [2, 1], 'customer_group_ids' => '1,0'],
                false,
                false
            ],
            'websites of an active rule that were not loaded' => [
                ['is_active' => true],
                ['is_active' => true, 'website_ids' => [1]],
                false,
                false
            ],
        ];
    }
}
