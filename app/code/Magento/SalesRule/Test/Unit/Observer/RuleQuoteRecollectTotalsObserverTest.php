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
        $rule = $this->createPartialMock(Rule::class, ['getConditions', 'getActions']);
        $rule->method('getConditions')->willReturn($this->createCombineMock($data['conditions'] ?? []));
        $rule->method('getActions')->willReturn($this->createCombineMock($data['actions'] ?? []));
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
                ['is_active' => true, 'conditions_serialized' => '{"type":"combine","value":"1"}'],
                ['is_active' => true, 'conditions' => ['type' => 'combine', 'value' => true]],
                false,
                false
            ],
            'actions of an active rule changed' => [
                ['is_active' => true, 'actions_serialized' => '{"type":"combine","value":"1"}'],
                ['is_active' => true, 'actions' => ['type' => 'combine', 'value' => '0']],
                false,
                true
            ],
        ];
    }
}
