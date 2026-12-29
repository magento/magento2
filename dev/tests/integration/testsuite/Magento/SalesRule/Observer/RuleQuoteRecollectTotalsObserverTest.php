<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\SalesRule\Observer;

use Magento\Framework\App\ResourceConnection;
use Magento\SalesRule\Model\Coupon\Usage\Processor as CouponUsageProcessor;
use Magento\SalesRule\Model\Coupon\Usage\UpdateInfoFactory;
use Magento\SalesRule\Model\Rule;
use Magento\SalesRule\Model\Rule\Condition\Address as AddressCondition;
use Magento\SalesRule\Model\Rule\Condition\Combine as ConditionCombine;
use Magento\SalesRule\Model\Rule\Condition\Product\Combine as ActionCombine;
use Magento\SalesRule\Model\RuleFactory;
use Magento\SalesRule\Test\Fixture\AddressCondition as AddressConditionFixture;
use Magento\SalesRule\Test\Fixture\ProductCondition as ProductConditionFixture;
use Magento\SalesRule\Test\Fixture\ProductFoundInCartConditions as ProductFoundInCartConditionsFixture;
use Magento\SalesRule\Test\Fixture\Rule as RuleFixture;
use Magento\Store\Test\Fixture\Website as WebsiteFixture;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Test that saving a cart price rule schedules the recollection of the quotes the rule is applied to.
 *
 * The recollection is scheduled as a bulk operation that a queue consumer carries out, so the tests look at the bulk.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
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
     * A text value of an action that is only the same number, like 101 and 0101, is a change.
     *
     * @return void
     */
    #[
        DbIsolation(false),
        DataFixture(
            ProductConditionFixture::class,
            ['attribute' => 'sku', 'operator' => '{}', 'value' => '101'],
            'sku'
        ),
        DataFixture(RuleFixture::class, ['discount_amount' => 10, 'actions' => ['$sku$']], as: 'rule'),
    ]
    public function testRecollectionIsScheduledWhenLeadingZeroIsAddedToActionValue(): void
    {
        $rule = $this->loadRule();
        foreach ($rule->getActions()->getActions() as $action) {
            $action->setValue('0101');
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
     * The usage counter of a rule is saved on every order: that save schedules nothing.
     *
     * @return void
     */
    #[
        DbIsolation(false),
        DataFixture(
            AddressConditionFixture::class,
            ['attribute' => 'base_subtotal', 'operator' => '>=', 'value' => 100],
            'subtotal'
        ),
        DataFixture(
            AddressConditionFixture::class,
            ['attribute' => 'country_id', 'operator' => '()', 'value' => ['BG', 'DE']],
            'country'
        ),
        DataFixture(ProductConditionFixture::class, ['attribute' => 'sku', 'value' => 'simple'], 'sku'),
        DataFixture(ProductFoundInCartConditionsFixture::class, ['conditions' => ['$sku$']], 'found'),
        DataFixture(ProductConditionFixture::class, ['attribute' => 'category_ids', 'value' => '2'], 'category'),
        DataFixture(
            RuleFixture::class,
            [
                'discount_amount' => 10,
                'from_date' => '2026-01-01',
                'to_date' => '2037-01-01',
                'coupon_code' => 'RECOLLECT-USAGE-%uniqid%',
                'uses_per_coupon' => 5,
                'uses_per_customer' => 2,
                'conditions' => ['$subtotal$', '$country$', '$found$'],
                'actions' => ['$category$'],
            ],
            as: 'rule'
        ),
    ]
    public function testRecollectionIsNotScheduledWhenRuleUsageIsUpdated(): void
    {
        $ruleId = $this->updateRuleUsage();

        $this->assertSame('1', (string)$this->loadRule()->getTimesUsed());
        $this->assertSame(0, $this->countScheduledRecollections($ruleId));
    }

    /**
     * A rule that holds its conditions in the form of another version or of an import is not seen as changed.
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
    public function testRecollectionIsNotScheduledWhenConditionsAreStoredInAnotherForm(): void
    {
        $conditions = [
            'type' => ConditionCombine::class,
            'aggregator' => 'all',
            'value' => 1,
            'conditions' => [
                ['type' => AddressCondition::class, 'attribute' => 'base_subtotal', 'operator' => '>=', 'value' => 100],
            ],
        ];
        $this->resource->getConnection()->update(
            $this->resource->getTableName('salesrule'),
            [
                'conditions_serialized' => json_encode($conditions),
                'actions_serialized' => json_encode(['type' => ActionCombine::class]),
            ],
            ['rule_id = ?' => (int)DataFixtureStorageManager::getStorage()->get('rule')->getId()]
        );

        $ruleId = $this->updateRuleUsage();
        $this->assertSame(0, $this->countScheduledRecollections($ruleId));

        $rule = $this->loadRule();
        foreach ($rule->getConditions()->getConditions() as $condition) {
            $condition->setValue(200);
        }
        $rule->save();
        $this->assertGreaterThan(0, $this->countScheduledRecollections($ruleId));
    }

    /**
     * Taking a customer group away from an active rule schedules the recollection.
     *
     * @return void
     */
    #[
        DbIsolation(false),
        DataFixture(RuleFixture::class, ['discount_amount' => 10, 'customer_group_ids' => [0, 1]], as: 'rule'),
    ]
    public function testRecollectionIsScheduledWhenCustomerGroupIsRemoved(): void
    {
        $rule = $this->loadRule();
        $rule->setCustomerGroupIds([1]);
        $rule->save();

        $this->assertGreaterThan(0, $this->countScheduledRecollections((int)$rule->getId()));
    }

    /**
     * Taking a website away from an active rule schedules the recollection.
     *
     * @return void
     */
    #[
        DbIsolation(false),
        DataFixture(WebsiteFixture::class, as: 'website'),
        DataFixture(RuleFixture::class, ['discount_amount' => 10, 'website_ids' => [1, '$website.id$']], as: 'rule'),
    ]
    public function testRecollectionIsScheduledWhenWebsiteIsRemoved(): void
    {
        $rule = $this->loadRule();
        $this->assertCount(2, $rule->getWebsiteIds());
        $rule->setWebsiteIds([1]);
        $rule->save();

        $this->assertGreaterThan(0, $this->countScheduledRecollections((int)$rule->getId()));
    }

    /**
     * Making an active rule ask for a coupon schedules the recollection.
     *
     * @return void
     */
    #[
        DbIsolation(false),
        DataFixture(RuleFixture::class, ['discount_amount' => 10], as: 'rule'),
    ]
    public function testRecollectionIsScheduledWhenCouponTypeIsChanged(): void
    {
        $rule = $this->loadRule();
        $rule->setCouponType(Rule::COUPON_TYPE_SPECIFIC);
        $rule->setCouponCode('RECOLLECT-TYPE-' . $rule->getId());
        $rule->save();

        $this->assertGreaterThan(0, $this->countScheduledRecollections((int)$rule->getId()));
    }

    /**
     * The same websites and customer groups in another order and in another form schedule nothing.
     *
     * @return void
     */
    #[
        DbIsolation(false),
        DataFixture(RuleFixture::class, ['discount_amount' => 10, 'customer_group_ids' => [0, 1, 2]], as: 'rule'),
    ]
    public function testRecollectionIsNotScheduledWhenWebsitesAndCustomerGroupsAreTheSame(): void
    {
        $rule = $this->loadRule();
        $rule->setCustomerGroupIds('2,0,1');
        $rule->setWebsiteIds(array_map('intval', $rule->getWebsiteIds()));
        $rule->save();

        $rule = $this->loadRule();
        $rule->setCustomerGroupIds([2, 1, 0]);
        $rule->setWebsiteIds(implode(',', $rule->getWebsiteIds()));
        $rule->save();

        $this->assertCount(3, $this->loadRule()->getCustomerGroupIds());
        $this->assertSame(0, $this->countScheduledRecollections((int)$rule->getId()));
    }

    /**
     * Update the usage of the rule of the fixture the way it is updated when an order is placed
     *
     * @return int
     */
    private function updateRuleUsage(): int
    {
        $ruleId = (int)DataFixtureStorageManager::getStorage()->get('rule')->getId();
        $objectManager = Bootstrap::getObjectManager();
        $updateInfo = $objectManager->get(UpdateInfoFactory::class)->create();
        $updateInfo->setAppliedRuleIds([$ruleId]);
        $updateInfo->setIsIncrement(true);
        $objectManager->get(CouponUsageProcessor::class)->updateRuleUsages($updateInfo);

        return $ruleId;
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
