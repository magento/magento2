<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\SalesRule\Observer;

use Magento\Framework\App\ResourceConnection;
use Magento\SalesRule\Model\Rule;
use Magento\SalesRule\Model\RuleFactory;
use Magento\SalesRule\Test\Fixture\AddressCondition as AddressConditionFixture;
use Magento\SalesRule\Test\Fixture\Rule as RuleFixture;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Test that saving a cart price rule schedules the recollection of the quotes the rule is applied to.
 *
 * The recollection is scheduled as a bulk operation that a queue consumer carries out, so the tests look at the bulk.
 */
class RuleQuoteRecollectTotalsObserverTest extends TestCase
{
    /**
     * @var ResourceConnection
     */
    private $resource;

    /**
     * @var RuleFactory
     */
    private $ruleFactory;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $this->resource = $objectManager->get(ResourceConnection::class);
        $this->ruleFactory = $objectManager->get(RuleFactory::class);
    }

    /**
     * Changing the discount of an active rule schedules the recollection.
     *
     * @return void
     */
    #[
        DbIsolation(false),
        DataFixture(RuleFixture::class, ['discount_amount' => 10], as: 'rule'),
    ]
    public function testRecollectionIsScheduledWhenDiscountIsChanged(): void
    {
        $rule = $this->loadRule();
        $rule->setDiscountAmount(20);
        $rule->save();

        $this->assertGreaterThan(0, $this->countScheduledRecollections((int)$rule->getId()));
    }

    /**
     * Changing the conditions of an active rule schedules the recollection.
     *
     * @return void
     */
    #[
        DbIsolation(false),
        DataFixture(
            AddressConditionFixture::class,
            ['attribute' => 'base_subtotal', 'operator' => '>=', 'value' => 100],
            'condition'
        ),
        DataFixture(RuleFixture::class, ['discount_amount' => 10, 'conditions' => ['$condition$']], as: 'rule'),
    ]
    public function testRecollectionIsScheduledWhenConditionsAreChanged(): void
    {
        $rule = $this->loadRule();
        foreach ($rule->getConditions()->getConditions() as $condition) {
            $condition->setValue(200);
        }
        $rule->save();

        $this->assertGreaterThan(0, $this->countScheduledRecollections((int)$rule->getId()));
    }

    /**
     * Saving an active rule the way the admin form does, without a change to its discount, schedules nothing.
     *
     * @return void
     */
    #[
        DbIsolation(false),
        DataFixture(
            AddressConditionFixture::class,
            ['attribute' => 'base_subtotal', 'operator' => '>=', 'value' => 100],
            'condition'
        ),
        DataFixture(
            RuleFixture::class,
            [
                'discount_amount' => 10,
                'from_date' => '2026-01-01',
                'to_date' => '2037-01-01',
                'conditions' => ['$condition$'],
            ],
            as: 'rule'
        ),
    ]
    public function testRecollectionIsNotScheduledWhenDiscountIsNotChanged(): void
    {
        $rule = $this->loadRule();
        $rule->loadPost(
            [
                'name' => 'Renamed rule',
                'discount_amount' => '10',
                'from_date' => '2026-01-01',
                'to_date' => '2037-01-01',
            ]
        );
        $rule->save();

        $this->assertSame('Renamed rule', $this->loadRule()->getName());
        $this->assertSame(0, $this->countScheduledRecollections((int)$rule->getId()));
    }

    /**
     * Load the rule of the fixture
     *
     * @return Rule
     */
    private function loadRule(): Rule
    {
        return $this->ruleFactory->create()->load(
            (int)DataFixtureStorageManager::getStorage()->get('rule')->getId()
        );
    }

    /**
     * Count the bulks that were scheduled to recollect the quotes of the rule
     *
     * @param int $ruleId
     * @return int
     */
    private function countScheduledRecollections(int $ruleId): int
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->resource->getTableName('magento_bulk'), ['COUNT(*)'])
            ->where('description = ?', 'Trigger recollect totals for quotes by rule ID ' . $ruleId);

        return (int)$connection->fetchOne($select);
    }
}
