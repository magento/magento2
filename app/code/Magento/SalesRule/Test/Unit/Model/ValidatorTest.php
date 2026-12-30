<?php
/**
 * Copyright 2012 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\SalesRule\Test\Unit\Model;

use Magento\Catalog\Helper\Data;
use Magento\Directory\Model\PriceCurrency;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\Manager;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\Model\Context;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\Registry;
use Magento\Framework\TestFramework\Unit\Helper\MockCreationTrait;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Framework\Validator\AbstractValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use Magento\Quote\Api\Data\CartExtension;
use Magento\Quote\Api\Data\CartExtensionInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Quote\Model\Quote\Item;
use Magento\Quote\Model\Quote\Item\AbstractItem;
use Magento\Rule\Model\Action\Collection;
use Magento\SalesRule\Helper\CartFixedDiscount;
use Magento\SalesRule\Model\ResourceModel\Rule\Collection as RuleCollection;
use Magento\SalesRule\Model\ResourceModel\Rule\CollectionFactory;
use Magento\SalesRule\Model\Rule;
use Magento\SalesRule\Model\Rule\Condition\Product\Combine;
use Magento\SalesRule\Model\RulesApplier;
use Magento\SalesRule\Model\Utility;
use Magento\SalesRule\Model\Validator;
use Magento\SalesRule\Model\Validator\Pool;
use Magento\Store\Model\Store;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Zend_Db_Select_Exception;

/**
 * Test sales rule model validator
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class ValidatorTest extends TestCase
{
    use MockCreationTrait;
    /**
     * @var ObjectManager
     */
    protected $helper;

    /**
     * @var Validator
     */
    protected $model;

    /**
     * @var Item|MockObject
     */
    protected $item;

    /**
     * @var Address|MockObject
     */
    protected $addressMock;

    /**
     * @var RulesApplier|MockObject
     */
    protected $rulesApplier;

    /**
     * @var Pool|MockObject
     */
    protected $validators;

    /**
     * @var Utility|MockObject
     */
    protected $utility;

    /**
     * @var RuleCollection|MockObject
     */
    protected $ruleCollection;

    /**
     * @var Data|MockObject
     */
    protected $catalogData;

    /**
     * @var ManagerInterface|MockObject
     */
    protected $messageManager;

    /**
     * @var PriceCurrencyInterface|MockObject
     */
    private $priceCurrency;

    /**
     * @var CartFixedDiscount|MockObject
     */
    private $cartFixedDiscountHelper;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->helper = new ObjectManager($this);
        $this->rulesApplier = $this->createPartialMock(
            RulesApplier::class,
            ['setAppliedRuleIds', 'applyRules', 'addDiscountDescription', 'addShippingDiscountDescription']
        );

        $this->addressMock = $this->createPartialMockWithReflection(
            Address::class,
            [
                'getQuote',
                'getCustomAttributesCodes',
                'getShippingAmountForDiscount',
                'getBaseShippingAmountForDiscount',
                'setCartFixedRules'
            ]
        );

        /** @var AbstractItem|MockObject $item */
        $this->item = $this->createPartialMockWithReflection(
            Item::class,
            ['getParentItemId', 'getAddress']
        );
        $this->item->expects($this->any())
            ->method('getAddress')
            ->willReturn($this->addressMock);

        $context = $this->createMock(Context::class);
        $registry = $this->createMock(Registry::class);
        $this->catalogData = $this->createMock(Data::class);
        $this->utility = $this->createMock(Utility::class);
        $this->validators = $this->createPartialMock(Pool::class, ['getValidators']);
        $this->messageManager = $this->createMock(Manager::class);
        $this->ruleCollection = $this->getMockBuilder(RuleCollection::class)
            ->disableOriginalConstructor()
            ->getMock();
        $ruleCollectionFactoryMock = $this->prepareRuleCollectionMock($this->ruleCollection);
        $this->priceCurrency = $this->createPartialMock(
            PriceCurrency::class,
            ['convert', 'roundPrice']
        );
        $this->cartFixedDiscountHelper = $this->getMockBuilder(CartFixedDiscount::class)
            ->onlyMethods([
                'calculateShippingAmountWhenAppliedToShipping',
                'getDiscountAmount',
                'getShippingDiscountAmount',
                'checkMultiShippingQuote',
                'getQuoteTotalsForMultiShipping',
                'getQuoteTotalsForRegularShipping',
                'getBaseRuleTotals',
                'getAvailableDiscountAmount'])
            ->disableOriginalConstructor()
            ->getMock();
        /** @var Validator|MockObject $validator */
        $this->model = $this->helper->getObject(
            Validator::class,
            [
                'context' => $context,
                'registry' => $registry,
                'collectionFactory' => $ruleCollectionFactoryMock,
                'catalogData' => $this->catalogData,
                'utility' => $this->utility,
                'rulesApplier' => $this->rulesApplier,
                'validators' => $this->validators,
                'messageManager' => $this->messageManager,
                'priceCurrency' => $this->priceCurrency,
                'cartFixedDiscountHelper' => $this->cartFixedDiscountHelper
            ]
        );
        $this->model->setWebsiteId(1);
        $this->model->setCustomerGroupId(2);
        $this->model->setCouponCode('code');
        $this->ruleCollection->expects($this->any())
            ->method('setValidationFilter')
            ->with(
                $this->model->getWebsiteId(),
                $this->model->getCustomerGroupId(),
                $this->model->getCouponCode(),
                null,
                $this->addressMock
            )
            ->willReturnSelf();
    }

    /**
     * @return Item|MockObject
     * @throws LocalizedException
     */
    protected function getQuoteItemMock(): Item
    {
        $fixturePath = __DIR__ . '/_files/';
        $itemDownloadable = $this->createPartialMock(
            Item::class,
            ['getAddress']
        );
        $itemDownloadable->expects($this->any())->method('getAddress')->willReturn($this->addressMock);

        $itemSimple = $this->createPartialMock(Item::class, ['getAddress']);
        $itemSimple->expects($this->any())->method('getAddress')->willReturn($this->addressMock);

        /** @var Quote $quote */
        $quote = $this->createPartialMock(Quote::class, ['getStoreId']);
        $quote->expects($this->any())->method('getStoreId')->willReturn(1);

        $itemData = include $fixturePath . 'quote_item_downloadable.php';
        $itemDownloadable->addData($itemData);
        $quote->addItem($itemDownloadable);

        $itemData = include $fixturePath . 'quote_item_simple.php';
        $itemSimple->addData($itemData);
        $quote->addItem($itemSimple);

        return $itemDownloadable;
    }

    /**
     * @return void
     */
    public function testCanApplyRules(): void
    {
        $this->model->init(
            $this->model->getWebsiteId(),
            $this->model->getCustomerGroupId(),
            $this->model->getCouponCode()
        );
        $item = $this->getQuoteItemMock();
        $rule = $this->createMock(Rule::class);
        $actionsCollection = $this->createPartialMockWithReflection(
            Collection::class,
            ['validate']
        );
        $actionsCollection->expects($this->any())
            ->method('validate')
            ->with($item)
            ->willReturn(true);
        $rule->expects($this->any())
            ->method('getActions')
            ->willReturn($actionsCollection);
        $iterator = new \ArrayIterator([$rule]);
        $this->ruleCollection->expects($this->any())
            ->method('getIterator')
            ->willReturn($iterator);

        $this->utility->expects($this->any())
            ->method('canProcessRule')
            ->with($rule, $this->anything())
            ->willReturn(true);

        $quote = $item->getQuote();
        $quote->setItemsQty(2);
        $quote->setVirtualItemsQty(1);

        $this->assertTrue($this->model->canApplyRules($item));

        $quote->setItemsQty(2);
        $quote->setVirtualItemsQty(2);

        $this->assertTrue($this->model->canApplyRules($item));
    }

    /**
     * @return void
     */
    public function testProcess(): void
    {
        $negativePrice = -1;

        $rule = $this->createMock(Rule::class);
        $this->item->setDiscountCalculationPrice($negativePrice);
        $this->item->setData('calculation_price', $negativePrice);

        $this->rulesApplier->expects($this->never())->method('applyRules');

        $this->model->init(
            $this->model->getWebsiteId(),
            $this->model->getCustomerGroupId(),
            $this->model->getCouponCode()
        );
        $this->model->process($this->item, $rule);
    }

    /**
     * @return void
     */
    public function testApplyRulesThatAppliedRuleIdsAreCollected(): void
    {
        $positivePrice = 1;
        $ruleId1 = 123;
        $ruleId2 = 234;
        $expectedRuleIds = [$ruleId1 => $ruleId1, $ruleId2 => $ruleId2];
        $this->model->init(
            $this->model->getWebsiteId(),
            $this->model->getCustomerGroupId(),
            $this->model->getCouponCode()
        );
        $rule = $this->createMock(Rule::class);

        $this->item->setDiscountCalculationPrice($positivePrice);
        $this->item->setData('calculation_price', $positivePrice);
        $this->model->setSkipActionsValidation(true);

        $this->rulesApplier->expects($this->once())
            ->method('applyRules')
            ->with(
                $this->item,
                [$rule],
                $this->anything()
            )
            ->willReturn($expectedRuleIds);
        $this->rulesApplier->expects($this->once())
            ->method('setAppliedRuleIds')
            ->with(
                $this->anything(),
                $expectedRuleIds
            );

        $this->model->process($this->item, $rule);
    }

    /**
     * @return void
     */
    public function testInit(): void
    {
        $this->assertInstanceOf(
            Validator::class,
            $this->model->init(
                $this->model->getWebsiteId(),
                $this->model->getCustomerGroupId(),
                $this->model->getCouponCode()
            )
        );
    }

    /**
     * @return void
     */
    public function testCanApplyDiscount(): void
    {
        $validator = $this->getMockBuilder(AbstractValidator::class)
            ->onlyMethods(['isValid'])
            ->disableOriginalConstructor()
            ->getMock();

        $this->validators->expects($this->any())
            ->method('getValidators')
            ->with('discount')
            ->willReturn([$validator]);
        $validator->expects($this->any())
            ->method('isValid')
            ->with($this->item)
            ->willReturn(false);

        $this->model->init(
            $this->model->getWebsiteId(),
            $this->model->getCustomerGroupId(),
            $this->model->getCouponCode()
        );
        $this->assertFalse($this->model->canApplyDiscount($this->item));
    }

    /**
     * @return void
     */
    public function testInitTotalsCanApplyDiscount(): void
    {
        $rule = $this->getMockBuilder(Rule::class)
            ->onlyMethods(['getActions', 'getId', 'getSimpleAction'])
            ->disableOriginalConstructor()
            ->getMock();
        $item1 = $this->createPartialMockWithReflection(
            AbstractItem::class,
            [
                '__clone',
                'getDiscountCalculationPrice',
                'getBaseDiscountCalculationPrice',
                'getCalculationPrice',
                'getParentItemId',
                'getParentItem',
                'getQuote',
                'getAddress',
                'getOptionByCode'
            ]
        );
        $item2 = clone $item1;
        $item3 = clone $item1;
        $item4 = clone $item1;
        $items = [$item1, $item2, $item3, $item4];

        $rule->expects($this->any())
            ->method('getSimpleAction')
            ->willReturn(Rule::CART_FIXED_ACTION);
        $iterator = new \ArrayIterator([$rule]);
        $this->ruleCollection->expects($this->once())->method('getIterator')->willReturn($iterator);
        $validator = $this->getMockBuilder(AbstractValidator::class)
            ->onlyMethods(['isValid'])
            ->disableOriginalConstructor()
            ->getMock();

        $this->validators->expects($this->atLeastOnce())->method('getValidators')->with('discount')
            ->willReturn([$validator]);
        $validator->method('isValid')
            ->willReturnCallback(function ($arg1) use ($item1, $item2) {
                if ($arg1 == $item1) {
                    return false;
                } elseif ($arg1 == $item2) {
                    return true;
                }
            });
        $item1->expects($this->any())->method('getParentItemId')->willReturn(null);
        $item1->expects($this->any())->method('getParentItem')->willReturn(null);
        $item1->expects($this->never())->method('getDiscountCalculationPrice');
        $item1->expects($this->never())->method('getBaseDiscountCalculationPrice');
        $item2->expects($this->any())->method('getParentItemId')->willReturn(null);
        $item2->expects($this->any())->method('getParentItem')->willReturn(null);
        $item2->expects($this->any())->method('getDiscountCalculationPrice')->willReturn(50);
        $item2->expects($this->once())->method('getBaseDiscountCalculationPrice')->willReturn(50);
        $item3->expects($this->any())->method('getParentItemId')->willReturn(null);
        $item3->expects($this->any())->method('getParentItem')->willReturn($item1);
        $item3->expects($this->never())->method('getDiscountCalculationPrice');
        $item3->expects($this->never())->method('getBaseDiscountCalculationPrice');
        $item4->expects($this->any())->method('getParentItemId')->willReturn(12345);
        $item4->expects($this->any())->method('getParentItem')->willReturn(null);
        $item4->expects($this->never())->method('getDiscountCalculationPrice');
        $item4->expects($this->never())->method('getBaseDiscountCalculationPrice');
        $this->utility->expects($this->once())->method('getItemQty')->willReturn(1);
        $this->utility->expects($this->any())->method('canProcessRule')->willReturn(true);

        $actionsCollection = $this->createPartialMockWithReflection(
            Collection::class,
            ['validate']
        );
        $actionsCollection->method('validate')
            ->willReturnCallback(function ($arg1) use ($item1, $item2) {
                if ($arg1 == $item1) {
                    return true;
                } elseif ($arg1 == $item2) {
                    return true;
                }
            });
        $rule->expects($this->any())->method('getActions')->willReturn($actionsCollection);
        $rule->expects($this->any())->method('getId')->willReturn(1);

        $this->model->init(
            $this->model->getWebsiteId(),
            $this->model->getCustomerGroupId(),
            $this->model->getCouponCode()
        );
        $this->model->initTotals($items, $this->addressMock);
        $this->assertArrayHasKey('items_price', $this->model->getRuleItemTotalsInfo($rule->getId()));
        $this->assertArrayHasKey('base_items_price', $this->model->getRuleItemTotalsInfo($rule->getId()));
        $this->assertArrayHasKey('items_count', $this->model->getRuleItemTotalsInfo($rule->getId()));
        $this->assertArrayHasKey('affected_items', $this->model->getRuleItemTotalsInfo($rule->getId()));
        $this->assertEquals(1, $this->model->getRuleItemTotalsInfo($rule->getId())['items_count']);
    }

    /**
     * @return void
     */
    public function testInitTotalsNoItems(): void
    {
        $address = $this->createMock(Address::class);
        $this->item->expects($this->never())
            ->method('getParentItemId');
        $this->model->init(
            $this->model->getWebsiteId(),
            $this->model->getCustomerGroupId(),
            $this->model->getCouponCode()
        );
        $this->model->initTotals([], $address);
    }

    /**
     * @param MockObject $ruleCollection
     *
     * @return MockObject
     */
    protected function prepareRuleCollectionMock(MockObject $ruleCollection): MockObject
    {
        $this->ruleCollection->expects($this->any())
            ->method('addFieldToFilter')
            ->with('is_active', 1)->willReturnSelf();
        $this->ruleCollection->expects($this->any())
            ->method('load')->willReturnSelf();

        $ruleCollectionFactoryMock =
            $this->getMockBuilder(CollectionFactory::class)
                ->disableOriginalConstructor()
                ->onlyMethods(['create'])
                ->getMock();
        $ruleCollectionFactoryMock->expects($this->any())
            ->method('create')
            ->willReturn($ruleCollection);
        return $ruleCollectionFactoryMock;
    }

    /**
     * @return void
     */
    public function testProcessShippingAmountNoRules(): void
    {
        $iterator = new \ArrayIterator([]);
        $this->ruleCollection->expects($this->any())
            ->method('getIterator')
            ->willReturn($iterator);
        $this->model->init(
            $this->model->getWebsiteId(),
            $this->model->getCustomerGroupId(),
            $this->model->getCouponCode()
        );
        $this->assertInstanceOf(
            Validator::class,
            $this->model->processShippingAmount($this->setupAddressMock())
        );
    }

    /**
     * @return void
     */
    public function testProcessShippingAmountProcessDisabled(): void
    {
        $ruleMock = $this->getMockBuilder(Rule::class)
            ->disableOriginalConstructor()
            ->getMock();
        $iterator = new \ArrayIterator([$ruleMock]);
        $this->ruleCollection->expects($this->any())
            ->method('getIterator')
            ->willReturn($iterator);
        $this->model->init(
            $this->model->getWebsiteId(),
            $this->model->getCustomerGroupId(),
            $this->model->getCouponCode()
        );
        $this->assertInstanceOf(
            Validator::class,
            $this->model->processShippingAmount($this->setupAddressMock())
        );
    }

    /**
     * Tests shipping amounts according to rule simple action.
     *
     * @param string $action
     * @param int $ruleDiscount
     * @param float $shippingDiscount
     *
     * @return void
     * @throws Zend_Db_Select_Exception
     */
    #[DataProvider('dataProviderActions')]
    public function testProcessShippingAmountActions(
        string $action,
        int $ruleDiscount,
        float $shippingDiscount
    ): void {
        $shippingAmount = 5.0;
        $quoteBaseSubTotal = 10.0;

        $ruleMock = $this->createPartialMockWithReflection(
            Rule::class,
            ['getApplyToShipping', 'getDiscountAmount', 'getSimpleAction']
        );
        $ruleMock->method('getApplyToShipping')
            ->willReturn(true);
        $ruleMock->method('getDiscountAmount')
            ->willReturn($ruleDiscount);
        $ruleMock->expects($this->any())->method('getSimpleAction')->willReturn($action);

        $iterator = new \ArrayIterator([$ruleMock]);
        $this->ruleCollection->method('getIterator')
            ->willReturn($iterator);

        $this->utility->method('canProcessRule')
            ->willReturn(true);

        $this->priceCurrency->method('convert')
            ->willReturn($ruleDiscount);

        $this->priceCurrency->method('roundPrice')
            ->willReturn(round($shippingDiscount, 2));

        $this->model->init(
            $this->model->getWebsiteId(),
            $this->model->getCustomerGroupId(),
            $this->model->getCouponCode()
        );

        $addressMock = $this->setupAddressMock($shippingAmount, $quoteBaseSubTotal);

        self::assertInstanceOf(Validator::class, $this->model->processShippingAmount($addressMock));
        self::assertEquals($shippingDiscount, $addressMock->getShippingDiscountAmount());
    }

    /**
     * @return array
     */
    public static function dataProviderActions(): array
    {
        return [
            [Rule::TO_PERCENT_ACTION, 50, 2.5],
            [Rule::BY_PERCENT_ACTION, 50, 2.5],
            [Rule::TO_FIXED_ACTION, 5, 0],
            [Rule::BY_FIXED_ACTION, 5, 5],
            [Rule::CART_FIXED_ACTION, 5, 0]
        ];
    }

    /**
     * Tests shipping amount with full discount action.
     *
     * @param string $action
     * @param float $ruleDiscount
     * @param float $shippingDiscount
     * @param float $shippingAmount
     * @param float $quoteBaseSubTotal
     *
     * @return void
     * @throws Zend_Db_Select_Exception
     * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
     */
    #[DataProvider('dataProviderForFullShippingDiscount')]
    public function testProcessShippingAmountWithFullFixedPercentDiscount(
        string $action,
        float $ruleDiscount,
        float $shippingDiscount,
        float $shippingAmount,
        float $quoteBaseSubTotal
    ): void {
        $ruleMock = $this->createPartialMockWithReflection(
            Rule::class,
            ['getApplyToShipping', 'getDiscountAmount', 'getSimpleAction']
        );
        $ruleMock->method('getApplyToShipping')
            ->willReturn(true);
        $ruleMock->method('getDiscountAmount')
            ->willReturn($ruleDiscount);
        $ruleMock->method('getSimpleAction')
            ->willReturn($action);

        $iterator = new \ArrayIterator([$ruleMock]);
        $this->ruleCollection->method('getIterator')
            ->willReturn($iterator);

        $this->utility->method('canProcessRule')
            ->willReturn(true);

        $this->priceCurrency->method('convert')
            ->willReturn($ruleDiscount);

        $this->priceCurrency->method('roundPrice')
            ->willReturn(round($shippingDiscount, 2));

        $this->model->init(
            $this->model->getWebsiteId(),
            $this->model->getCustomerGroupId(),
            $this->model->getCouponCode()
        );

        $addressMock = $this->setupAddressMock($shippingAmount, $quoteBaseSubTotal);

        self::assertInstanceOf(Validator::class, $this->model->processShippingAmount($addressMock));
        self::assertEquals($shippingDiscount, $addressMock->getShippingDiscountAmount());
    }

    /**
     * Get data provider array for full shipping discount action
     *
     * @return array
     */
    public static function dataProviderForFullShippingDiscount(): array
    {
        return [
            'verify shipping discount when shipping amount is greater than zero' => [
                Rule::BY_PERCENT_ACTION,
                100.00,
                5.0,
                5.0,
                10.0
            ],
            'verify shipping discount when shipping amount is zero' => [
                Rule::BY_PERCENT_ACTION,
                100.00,
                5.0,
                0,
                10.0
            ]
        ];
    }

    /**
     * @param float $shippingAmount
     * @param float $quoteBaseSubTotal
     *
     * @return Address|MockObject
     */
    protected function setupAddressMock(
        float $shippingAmount = 0.0,
        float $quoteBaseSubTotal = 0.0
    ): Address {
        $shippingAssignments = ['test_assignment_1'];
        $storeMock = $this->createMock(Store::class);

        $quoteMock = $this->createPartialMockWithReflection(
            Quote::class,
            [
                'getStore',
                'getExtensionAttributes',
                'isVirtual',
                'setAppliedRuleIds',
                'getBaseSubtotal'
            ]
        );
        $cartExtensionMock = $this->createPartialMockWithReflection(
            CartExtension::class,
            ['getShippingAssignments']
        );
        $cartExtensionMock->method('getShippingAssignments')
            ->willReturn($shippingAssignments);

        $quoteMock->method('getStore')
            ->willReturn($storeMock);

        $quoteMock->method('setAppliedRuleIds')
            ->willReturnSelf();

        $quoteMock->method('isVirtual')
            ->willReturn(false);

        $quoteMock->method('getBaseSubtotal')
            ->willReturn($quoteBaseSubTotal);

        $this->cartFixedDiscountHelper
            ->method('getQuoteTotalsForRegularShipping')
            ->willReturn($quoteBaseSubTotal);

        $this->cartFixedDiscountHelper
            ->method('getShippingDiscountAmount')
            ->willReturn($shippingAmount);

        $quoteMock->method('getExtensionAttributes')
            ->willReturn($cartExtensionMock);

        $this->addressMock->method('getShippingAmountForDiscount')
            ->willReturn($shippingAmount);

        $this->addressMock->method('getBaseShippingAmountForDiscount')
            ->willReturn($shippingAmount);

        $this->addressMock->method('getQuote')
            ->willReturn($quoteMock);

        $this->addressMock->method('getCustomAttributesCodes')
            ->willReturn([]);

        return $this->addressMock;
    }

    /**
     * @return void
     */
    public function testReset(): void
    {
        $this->utility->expects($this->once())
            ->method('resetRoundingDeltas');
        $quoteMock = $this->getMockBuilder(Quote::class)
            ->disableOriginalConstructor()
            ->getMock();
        $addressMock = $this->getMockBuilder(Address::class)
            ->disableOriginalConstructor()
            ->getMock();
        $addressMock->expects($this->once())
            ->method('getQuote')
            ->willReturn($quoteMock);
        $this->model->init(
            $this->model->getWebsiteId(),
            $this->model->getCustomerGroupId(),
            $this->model->getCouponCode()
        );
        $this->assertInstanceOf(Validator::class, $this->model->reset($addressMock));
    }

    /**
     * @param bool $stopRulesProcessing
     * @param bool $ruleAppliedToItems
     * @param float $expectedShippingDiscount
     * @return void
     */
    #[DataProvider('dataProviderNonShippingRuleStopProcessing')]
    public function testProcessShippingAmountNonShippingRuleStopProcessing(
        bool $stopRulesProcessing,
        bool $ruleAppliedToItems,
        float $expectedShippingDiscount
    ): void {
        $shippingAmount = 10.0;

        $rule1 = $this->createPartialMockWithReflection(
            Rule::class,
            ['getApplyToShipping', 'getStopRulesProcessing', 'getSimpleAction', 'getDiscountAmount', 'getId']
        );
        $rule1->method('getApplyToShipping')->willReturn(false);
        $rule1->method('getStopRulesProcessing')->willReturn($stopRulesProcessing);
        $rule1->method('getId')->willReturn(1);

        $rule2 = $this->createPartialMockWithReflection(
            Rule::class,
            ['getApplyToShipping', 'getStopRulesProcessing', 'getSimpleAction', 'getDiscountAmount']
        );
        $rule2->method('getApplyToShipping')->willReturn(true);
        $rule2->method('getStopRulesProcessing')->willReturn(false);
        $rule2->method('getSimpleAction')->willReturn(Rule::BY_PERCENT_ACTION);
        $rule2->method('getDiscountAmount')->willReturn(100);

        $iterator = new \ArrayIterator([$rule1, $rule2]);
        $this->ruleCollection->method('getIterator')->willReturn($iterator);

        $this->priceCurrency->method('roundPrice')
            ->willReturnCallback(function ($price) {
                return round($price, 2);
            });

        $this->utility->method('canProcessRule')->willReturn(true);

        $this->model->init(
            $this->model->getWebsiteId(),
            $this->model->getCustomerGroupId(),
            $this->model->getCouponCode()
        );

        $addressMock = $this->setupAddressMock($shippingAmount);

        if ($ruleAppliedToItems) {
            $addressMock->setAppliedRuleIds('1');
        }

        $this->model->processShippingAmount($addressMock);

        self::assertEquals($expectedShippingDiscount, $addressMock->getShippingDiscountAmount());
    }

    /**
     * @return array
     */
    public static function dataProviderNonShippingRuleStopProcessing(): array
    {
        return [
            'stop processing honored when rule is applied to items' => [true, true, 0.0],
            'stop processing ignored when rule is not applied to items' => [true, false, 10.0],
            'no stop processing allows subsequent rules' => [false, true, 10.0],
        ];
    }

    #[DataProvider('trivialSortDataProvider')]
    public function testSortItemsByPrioritySkipsRulesForTrivialInput(array $keys): void
    {
        $validator = $this->createPartialMock(Validator::class, ['getRules']);
        $validator->expects($this->never())->method('getRules');
        $items = array_fill_keys($keys, $this->item);

        self::assertSame($items, $validator->sortItemsByPriority($items));
    }

    public static function trivialSortDataProvider(): array
    {
        return [
            'empty' => [[]],
            'one item' => [[0]],
        ];
    }

    #[DataProvider('singleItemKeyDataProvider')]
    public function testSortItemsByPriorityKeyOfSingleItem(
        int|string $key,
        bool $matches,
        int|string $expectedKey
    ): void {
        $actions = $this->createPartialMock(Combine::class, ['validate']);
        $actions->expects($this->once())->method('validate')->with($this->item)->willReturn($matches);
        $rule = $this->createPartialMock(Rule::class, ['getActions']);
        $rule->method('getActions')->willReturn($actions);
        $this->ruleCollection->method('getIterator')->willReturn(new \ArrayIterator([$rule]));
        $validator = $this->createPartialMock(Validator::class, ['getRules']);
        $validator->method('getRules')->willReturn($this->ruleCollection);

        self::assertSame([$expectedKey => $this->item], $validator->sortItemsByPriority([$key => $this->item]));
    }

    public static function singleItemKeyDataProvider(): array
    {
        return [
            'sparse key, match' => [17, true, 0],
            'sparse key, no match' => [17, false, 17],
            'string key, match' => ['item', true, 0],
            'string key, no match' => ['item', false, 'item'],
        ];
    }

    #[DataProvider('prioritySortDataProvider')]
    public function testSortItemsByPriorityOrderAndRuleExit(
        array $ruleMatches,
        array $expectedKeys,
        bool $visitLastRule
    ): void {
        $items = [
            7 => $this->createMock(Item::class),
            'second' => $this->createMock(Item::class),
            19 => $this->createMock(Item::class),
        ];
        $rules = [];
        foreach ($ruleMatches as $matches) {
            $actions = $this->createPartialMock(Combine::class, ['validate']);
            $actions->method('validate')->willReturnCallback(
                static fn ($item) => in_array(array_search($item, $items, true), $matches, true)
            );
            $rule = $this->createPartialMock(Rule::class, ['getActions']);
            $rule->expects($this->once())->method('getActions')->willReturn($actions);
            $rules[] = $rule;
        }
        $lastActions = $this->createPartialMock(Combine::class, ['validate']);
        $lastActions->method('validate')->willReturn(false);
        $lastRule = $this->createPartialMock(Rule::class, ['getActions']);
        $lastRule->expects($visitLastRule ? $this->once() : $this->never())
            ->method('getActions')->willReturn($lastActions);
        $rules[] = $lastRule;
        $this->ruleCollection->method('getIterator')->willReturn(new \ArrayIterator($rules));
        $validator = $this->createPartialMock(Validator::class, ['getRules']);
        $validator->method('getRules')->willReturn($this->ruleCollection);
        $expected = array_map(static fn ($key) => $items[$key], $expectedKeys);

        self::assertSame($expected, $validator->sortItemsByPriority($items));
    }

    public static function prioritySortDataProvider(): array
    {
        return [
            'first rule matches all in input order' => [[[19, 7, 'second']], [7, 'second', 19], false],
            'later rule consumes remaining items' => [[[19], ['second', 7]], [19, 7, 'second'], false],
            'overlapping rules keep first match' => [[['second'], ['second', 19, 7]], ['second', 7, 19], false],
            'unmatched item remains last' => [[[19], [7]], [0 => 19, 1 => 7, 'second' => 'second'], true],
            'no match preserves keys and order' => [[[]], [7 => 7, 'second' => 'second', 19 => 19], true],
        ];
    }
}
