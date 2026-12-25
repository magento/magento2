<?php
/**
 * Copyright 2014 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Sales\Test\Unit\Model\AdminOrder;

use Magento\Backend\Model\Session\Quote as SessionQuote;
use Magento\Customer\Api\Data\AttributeMetadataInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Api\Data\CustomerInterfaceFactory;
use Magento\Customer\Api\Data\GroupInterface;
use Magento\Customer\Api\GroupRepositoryInterface;
use Magento\Customer\Model\Customer\Mapper;
use Magento\Customer\Model\Metadata\Form;
use Magento\Customer\Model\Metadata\FormFactory;
use Magento\Catalog\Model\Product;
use Magento\Framework\Api\DataObjectHelper;
use Magento\Framework\App\Console\Request as ConsoleRequest;
use Magento\Framework\DataObject;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager as ObjectManagerHelper;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Quote\Model\Quote\Item;
use Magento\Quote\Model\Quote\Item\Updater;
use Magento\Quote\Model\QuoteFactory;
use Magento\Quote\Model\QuoteManagement;
use Magento\Sales\Api\OrderManagementInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\AdminOrder\Create;
use Magento\Sales\Model\AdminOrder\Product\Quote\Initializer;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Item as OrderItem;
use Magento\Sales\Model\ResourceModel\Order\Item\Collection as ItemCollection;
use Magento\Store\Api\Data\StoreInterface;
use PHPUnit\Framework\MockObject\MockObject;
use Magento\Customer\Api\CustomerRepositoryInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Magento\Framework\TestFramework\Unit\Helper\MockCreationTrait;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.TooManyFields)
 */
class CreateTest extends TestCase
{
    use MockCreationTrait;

    public const CUSTOMER_ID = 1;

    /**
     * @var Create
     */
    private Create $adminOrderCreate;

    /**
     * @var CartRepositoryInterface|MockObject
     */
    private CartRepositoryInterface $quoteRepository;

    /**
     * @var QuoteFactory|MockObject
     */
    private QuoteFactory $quoteFactory;

    /**
     * @var SessionQuote|MockObject
     */
    private SessionQuote $sessionQuote;

    /**
     * @var FormFactory|MockObject
     */
    private FormFactory $formFactory;

    /**
     * @var CustomerInterfaceFactory|MockObject
     */
    private CustomerInterfaceFactory $customerFactory;

    /**
     * @var Updater|MockObject
     */
    private Updater $itemUpdater;

    /**
     * @var Mapper|MockObject
     */
    private Mapper $customerMapper;

    /**
     * @var GroupRepositoryInterface|MockObject
     */
    private GroupRepositoryInterface $groupRepository;

    /**
     * @var DataObjectHelper|MockObject
     */
    private DataObjectHelper $dataObjectHelper;

    /**
     * @var Order|MockObject
     */
    private Order $orderMock;

    /**
     * @var ObjectManagerInterface|ObjectManagerInterface&MockObject|MockObject
     */
    private ObjectManagerInterface $objectManager;

    /**
     * @var ManagerInterface|ManagerInterface&MockObject|MockObject
     */
    private ManagerInterface $messageManager;

    /**
     * @var Initializer|MockObject
     */
    private Initializer $quoteInitializer;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->formFactory = $this->createPartialMock(FormFactory::class, ['create']);
        $this->quoteFactory = $this->createPartialMock(QuoteFactory::class, ['create']);
        $this->customerFactory = $this->createPartialMock(CustomerInterfaceFactory::class, ['create']);

        $this->itemUpdater = $this->createMock(Updater::class);

        $this->quoteRepository = $this->createMock(CartRepositoryInterface::class);

        $this->sessionQuote = $this->createPartialMockWithReflection(
            SessionQuote::class,
            [
                'getStoreId',
                'getCustomerId',
                'setData',
                'setCurrencyId',
                'setCustomerId',
                'setStoreId',
                'setCustomerGroupId',
                'getUseOldShippingMethod',
                'getQuote',
                'getData',
                'getStore'
            ]
        );

        $storeMock = $this->createMock(StoreInterface::class);
        $this->sessionQuote->method('getStore')
            ->willReturn($storeMock);

        $this->customerMapper = $this->getMockBuilder(Mapper::class)
            ->onlyMethods(['toFlatArray'])
            ->disableOriginalConstructor()
            ->getMock();

        $this->groupRepository = $this->createMock(GroupRepositoryInterface::class);
        $this->dataObjectHelper = $this->createMock(DataObjectHelper::class);

        $this->orderMock = $this->getMockBuilder(Order::class)
            ->disableOriginalConstructor()
            ->onlyMethods(
                [
                    'getEntityId',
                    'getId',
                    'getOrderCurrencyCode',
                    'getCustomerGroupId',
                    'getItemsCollection',
                    'getShippingAddress',
                    'getBillingAddress',
                    'getCouponCode',
                ]
            )
            ->getMock();

        $this->objectManager = $this->createMock(ObjectManagerInterface::class);
        $this->messageManager = $this->createMock(ManagerInterface::class);
        $this->quoteInitializer = $this->createMock(Initializer::class);
        $objectManagerHelper = new ObjectManagerHelper($this);
        $this->adminOrderCreate = $objectManagerHelper->getObject(
            Create::class,
            [
                '_objectManager' => $this->objectManager,
                'messageManager' => $this->messageManager,
                'quoteSession' => $this->sessionQuote,
                'metadataFormFactory' => $this->formFactory,
                'customerFactory' => $this->customerFactory,
                'groupRepository' => $this->groupRepository,
                'quoteItemUpdater' => $this->itemUpdater,
                'customerMapper' => $this->customerMapper,
                'dataObjectHelper' => $this->dataObjectHelper,
                'quoteRepository' => $this->quoteRepository,
                'quoteFactory' => $this->quoteFactory,
                'quoteInitializer' => $this->quoteInitializer,
            ]
        );
    }

    public function testAddProductRejectsDisabledProductBeforeQuoteInsertion(): void
    {
        $product = $this->createMock(Product::class);
        $product->method('isDisabled')->willReturn(true);
        $this->quoteInitializer->expects($this->never())->method('init');
        $this->messageManager->expects($this->once())
            ->method('addErrorMessage')
            ->with(__('This product is out of stock.'));

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('This product is disabled.');

        $this->adminOrderCreate->addProduct($product);
    }

    public function testAddProductAddsEnabledProduct(): void
    {
        $product = $this->createMock(Product::class);
        $product->method('isDisabled')->willReturn(false);
        $quote = $this->createMock(Quote::class);
        $item = $this->createMock(Item::class);
        $this->adminOrderCreate->setQuote($quote);
        $this->quoteInitializer->expects($this->once())
            ->method('init')
            ->with($quote, $product, $this->isInstanceOf(DataObject::class))
            ->willReturn($item);
        $item->expects($this->once())->method('checkData');

        $this->assertSame($this->adminOrderCreate, $this->adminOrderCreate->addProduct($product));
    }

    /**
     * @return void
     * @throws \PHPUnit\Framework\MockObject\Exception|LocalizedException
     */
    public function testInitFromOrderItemNoExceptionThrownOnAddProduct(): void
    {
        $orderItemId = $productId = 1;
        $exceptionMessage = 'Exception message';

        $buyRequest = $this->createMock(DataObject::class);

        $orderItem = $this->createMock(OrderItem::class);
        $orderItem->expects($this->once())->method('getId')->willReturn($orderItemId);
        $orderItem->expects($this->once())->method('getProductId')->willReturn($productId);
        $orderItem->expects($this->once())->method('getBuyRequest')->willReturn($buyRequest);
        $orderItem->expects($this->once())->method('getProductOptions')->willReturn(null);

        $product = $this->createMock(Product::class);
        $product->expects($this->once())->method('setStoreId')->willReturnSelf();
        $product->expects($this->once())->method('load')->willReturnSelf();
        $product->expects($this->once())->method('getId')->willReturn($productId);
        $this->objectManager->expects($this->once())->method('create')->willReturn($product);

        $exception = new LocalizedException(__($exceptionMessage));
        $quote = $this->createMock(Quote::class);
        $quote->expects($this->once())
            ->method('addProduct')
            ->with($product, $buyRequest)
            ->willThrowException($exception);
        $this->sessionQuote->method('getQuote')
            ->willReturn($quote);

        $this->messageManager->expects($this->once())
            ->method('addErrorMessage')
            ->with(__($exceptionMessage))
            ->willReturnSelf();

        $this->adminOrderCreate->initFromOrderItem($orderItem);
    }

    public function testSetAccountData()
    {
        $taxClassId = 1;
        $attributes = [
            ['email', 'user@example.com'],
            ['group_id', 1]
        ];
        $attributeMocks = [];

        foreach ($attributes as $value) {
            $attribute = $this->createMock(AttributeMetadataInterface::class);
            $attribute->method('getAttributeCode')
                ->willReturn($value[0]);

            $attributeMocks[] = $attribute;
        }

        $customerGroup = $this->createMock(GroupInterface::class);
        $customerGroup->method('getTaxClassId')
            ->willReturn($taxClassId);
        // Use concrete Request class with MockCreationTrait to add getPostValue method
        $requestMock = $this->createPartialMockWithReflection(
            ConsoleRequest::class,
            ['getPostValue']
        );
        $requestMock->method('getPostValue')->willReturn(null);
        
        $customerForm = $this->createMock(Form::class);
        $customerForm->method('getAttributes')
            ->willReturn([$attributeMocks[1]]);
        $customerForm
            ->method('extractData')
            ->willReturn([]);
        $customerForm
            ->method('restoreData')
            ->willReturn(['group_id' => 1]);
        $customerForm->method('prepareRequest')
            ->willReturn($requestMock);

        $customer = $this->createMock(CustomerInterface::class);
        $this->customerMapper->expects(self::atLeastOnce())
            ->method('toFlatArray')
            ->willReturn(['group_id' => 1]);

        $quote = $this->createMock(Quote::class);
        $quote->method('getCustomer')->willReturn($customer);
        $quote->method('addData')->with(
            [
                'customer_group_id' => $attributes[1][1],
                'customer_tax_class_id' => $taxClassId
            ]
        );
        $quote->method('getStoreId')->willReturn(1);
        $this->dataObjectHelper->method('populateWithArray')
            ->with(
                $customer,
                ['group_id' => 1],
                CustomerInterface::class
            );

        $this->formFactory->method('create')
            ->willReturn($customerForm);
        $this->sessionQuote
            ->method('getQuote')
            ->willReturn($quote);
        $this->customerFactory->method('create')
            ->willReturn($customer);

        $this->groupRepository->method('getById')
            ->willReturn($customerGroup);

        $customer->expects($this->once())
            ->method('setStoreId')
            ->with(1);

        $this->adminOrderCreate->setAccountData(['group_id' => 1]);
    }

    public function testUpdateQuoteItemsNotArray()
    {
        $object = $this->adminOrderCreate->updateQuoteItems('string');
        self::assertEquals($this->adminOrderCreate, $object);
    }

    public function testUpdateQuoteItemsEmptyConfiguredOption()
    {
        $items = [
            1 => [
                'qty' => 10,
                'configured' => false,
                'action' => false
            ]
        ];

        $item = $this->createMock(Item::class);

        $quote = $this->createMock(Quote::class);
        $quote->method('getItemById')
            ->willReturn($item);

        $this->sessionQuote->method('getQuote')
            ->willReturn($quote);
        $this->itemUpdater->method('update')
            ->with(self::equalTo($item), self::equalTo($items[1]))
            ->willReturnSelf();

        $this->adminOrderCreate->setRecollect(false);
        $object = $this->adminOrderCreate->updateQuoteItems($items);
        self::assertEquals($this->adminOrderCreate, $object);
    }

    public function testUpdateQuoteItemsWithConfiguredOption()
    {
        $qty = 100000000;
        $items = [
            1 => [
                'qty' => 10,
                'configured' => true,
                'action' => false
            ]
        ];

        $item = $this->createMock(Item::class);
        $item->method('getQty')
            ->willReturn($qty);

        $quote = $this->createMock(Quote::class);
        $quote->method('updateItem')
            ->willReturn($item);

        $this->sessionQuote
            ->method('getQuote')
            ->willReturn($quote);

        $expectedInfo = $items[1];
        $expectedInfo['qty'] = $qty;
        $this->itemUpdater->method('update')
            ->with(self::equalTo($item), self::equalTo($expectedInfo));

        $this->adminOrderCreate->setRecollect(false);
        $object = $this->adminOrderCreate->updateQuoteItems($items);
        self::assertEquals($this->adminOrderCreate, $object);
    }

    public function testApplyCoupon()
    {
        $couponCode = '123';
        $quote = $this->createPartialMockWithReflection(
            Quote::class,
            ['setCouponCode', 'getShippingAddress']
        );
        $this->sessionQuote->method('getQuote')
            ->willReturn($quote);

        $address = $this->createPartialMockWithReflection(
            Address::class,
            ['setCollectShippingRates', 'setFreeShipping']
        );
        $quote->method('getShippingAddress')
            ->willReturn($address);
        $quote->method('setCouponCode')
            ->with($couponCode)
            ->willReturnSelf();

        $address->method('setCollectShippingRates')
            ->with(true)
            ->willReturnSelf();
        $address->method('setFreeShipping')
            ->with(0)
            ->willReturnSelf();

        $object = $this->adminOrderCreate->applyCoupon($couponCode);
        self::assertEquals($this->adminOrderCreate, $object);
    }

    public function testGetCustomerCart()
    {
        $storeId = 2;
        $customerId = 2;
        $cartResult = [
            'cart' => true,
        ];

        $this->quoteFactory->expects($this->once())
            ->method('create');
        $this->sessionQuote->expects($this->once())
            ->method('getStoreId')
            ->willReturn($storeId);
        $this->sessionQuote->expects($this->once())
            ->method('getCustomerId')
            ->willReturn($customerId);
        $this->quoteRepository->expects($this->once())
            ->method('getForCustomer')
            ->with($customerId, [$storeId])
            ->willReturn($cartResult);

        $this->assertEquals($cartResult, $this->adminOrderCreate->getCustomerCart());
    }

    public function testInitFromOrder()
    {
        $this->sessionQuote->method('getData')
            ->with('reordered')
            ->willReturn(true);

        $address = $this->createPartialMock(
            Address::class,
            [
                'setSameAsBilling',
                'setCustomerAddressId',
                'getSameAsBilling',
            ]
        );
        $address->method('getSameAsBilling')
            ->willReturn(true);
        $address->method('setCustomerAddressId')
            ->willReturnSelf();

        $quote = $this->createPartialMockWithReflection(Quote::class, array_merge(['setCustomerGroupId'], [
                    'getBillingAddress',
                    'getShippingAddress',
                    'isVirtual',
                    'collectTotals',
                ]));

        $quote->method('getBillingAddress')
            ->willReturn($address);
        $quote->method('getShippingAddress')
            ->willReturn($address);

        $this->sessionQuote
            ->method('getQuote')
            ->willReturn($quote);

        $orderItem = $this->createPartialMock(
            OrderItem::class,
            [
                'getParentItem',
                'getQtyOrdered',
                'getQtyShipped',
                'getQtyInvoiced',
            ]
        );
        $orderItem->method('getQtyOrdered')
            ->willReturn(2);
        $orderItem->method('getParentItem')
            ->willReturn(false);

        $iterator = new \ArrayIterator([$orderItem]);

        $itemCollectionMock = $this->getMockBuilder(ItemCollection::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getIterator'])
            ->getMock();
        $itemCollectionMock->method('getIterator')
            ->willReturn($iterator);

        $this->orderMock->method('getItemsCollection')
            ->willReturn($itemCollectionMock);
        $this->orderMock->method('getShippingAddress')
            ->willReturn($address);
        $this->orderMock->method('getBillingAddress')
            ->willReturn($address);
        $this->orderMock->method('getCouponCode')
            ->willReturn(true);

        $quote->expects($this->once())
            ->method('setCustomerGroupId');

        $this->adminOrderCreate->initFromOrder($this->orderMock);
    }

    /**
     * Verify that initFromOrder enables super mode to skip stock validation
     * and restores it after items are loaded.
     */
    public function testInitFromOrderEnablesSuperModeForItemLoading(): void
    {
        $this->sessionQuote->method('getData')
            ->with('reordered')
            ->willReturn(false);

        $address = $this->createPartialMock(
            Address::class,
            ['setSameAsBilling', 'setCustomerAddressId', 'getSameAsBilling']
        );
        $address->method('getSameAsBilling')->willReturn(true);
        $address->method('setCustomerAddressId')->willReturnSelf();

        $superModeValues = [];
        $quote = $this->createPartialMockWithReflection(Quote::class, [
            'getBillingAddress', 'getShippingAddress', 'isVirtual', 'collectTotals',
            'setIsSuperMode', 'getIsSuperMode', 'addProduct',
        ]);
        $quote->method('getBillingAddress')->willReturn($address);
        $quote->method('getShippingAddress')->willReturn($address);
        $quote->method('getIsSuperMode')->willReturn(false);
        $quote->method('setIsSuperMode')->willReturnCallback(
            function ($value) use (&$superModeValues, $quote) {
                $superModeValues[] = $value;
                return $quote;
            }
        );

        $this->sessionQuote->method('getQuote')->willReturn($quote);

        $orderItem = $this->createPartialMock(
            OrderItem::class,
            ['getParentItem', 'getQtyOrdered', 'getQtyShipped', 'getQtyInvoiced']
        );
        $orderItem->method('getQtyOrdered')->willReturn(100);
        $orderItem->method('getParentItem')->willReturn(false);
        $orderItem->method('getQtyShipped')->willReturn(0);
        $orderItem->method('getQtyInvoiced')->willReturn(0);

        $itemCollectionMock = $this->getMockBuilder(ItemCollection::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getIterator'])
            ->getMock();
        $itemCollectionMock->method('getIterator')->willReturn(new \ArrayIterator([$orderItem]));

        $this->orderMock->method('getItemsCollection')->willReturn($itemCollectionMock);
        $this->orderMock->method('getShippingAddress')->willReturn($address);
        $this->orderMock->method('getBillingAddress')->willReturn($address);
        $this->orderMock->method('getCouponCode')->willReturn(null);

        $this->adminOrderCreate->initFromOrder($this->orderMock);

        $this->assertSame(true, $superModeValues[0] ?? null, 'Super mode must be enabled before item loading');
        $this->assertSame(false, end($superModeValues), 'Super mode must be restored after item loading');
    }

    /**
     * Verify that initFromOrder restores super mode when item loading fails.
     */
    public function testInitFromOrderRestoresSuperModeWhenItemLoadingFails(): void
    {
        $this->sessionQuote->method('getData')
            ->with('reordered')
            ->willReturn(false);

        $superModeValues = [];
        $quote = $this->createPartialMockWithReflection(Quote::class, ['setIsSuperMode', 'getIsSuperMode']);
        $quote->method('getIsSuperMode')->willReturn(false);
        $quote->method('setIsSuperMode')->willReturnCallback(
            function ($value) use (&$superModeValues, $quote) {
                $superModeValues[] = $value;
                return $quote;
            }
        );
        $this->sessionQuote->method('getQuote')->willReturn($quote);

        $orderItem = $this->createPartialMock(
            OrderItem::class,
            ['getId', 'getParentItem', 'getQtyOrdered', 'getQtyShipped', 'getQtyInvoiced']
        );
        $orderItem->method('getId')->willReturn(1);
        $orderItem->method('getQtyOrdered')->willReturn(1);
        $orderItem->method('getParentItem')->willReturn(false);
        $orderItem->method('getQtyShipped')->willReturn(0);
        $orderItem->method('getQtyInvoiced')->willReturn(0);

        $itemCollectionMock = $this->getMockBuilder(ItemCollection::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getIterator'])
            ->getMock();
        $itemCollectionMock->method('getIterator')->willReturn(new \ArrayIterator([$orderItem]));

        $this->orderMock->method('getItemsCollection')->willReturn($itemCollectionMock);
        $this->objectManager->expects($this->once())
            ->method('create')
            ->with(Product::class)
            ->willThrowException(new \RuntimeException('Product load failed'));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Product load failed');

        try {
            $this->adminOrderCreate->initFromOrder($this->orderMock);
        } finally {
            $this->assertSame(true, $superModeValues[0] ?? null, 'Super mode must be enabled before item loading');
            $this->assertSame(false, end($superModeValues), 'Super mode must be restored after item loading fails');
        }
    }

    /**
     * @param bool $reordered
     * @param bool $edited
     * @param array $sourceData
     * @param array $expectedOrderData
     * @param string|null $reservedOrderId
     * @return void
     */
    #[DataProvider('createOrderRelationsDataProvider')]
    public function testCreateOrderRelations(
        bool $reordered,
        bool $edited,
        array $sourceData,
        array $expectedOrderData,
        ?string $reservedOrderId
    ): void {
        $source = $this->createPartialMock(Order::class, ['save']);
        $source->setData($sourceData);
        $source->setId($sourceData['entity_id'] ?? null);
        $source->expects($sourceData ? self::once() : self::never())->method('save')->willReturnSelf();

        $order = $this->createPartialMock(Order::class, ['save']);
        $order->setId(11);
        $order->setIncrementId($reservedOrderId ?? '100000011');
        $order->expects($sourceData ? self::once() : self::never())->method('save')->willReturnSelf();
        $quote = $this->createPartialMock(Quote::class, []);
        $session = $this->createPartialMockWithReflection(
            SessionQuote::class,
            ['getOrder', 'getReordered', 'getQuote', 'getTransferredItems']
        );
        $session->method('getOrder')->willReturn($edited ? $source : $this->createPartialMock(Order::class, []));
        $session->method('getReordered')->willReturn($reordered ? $source->getId() : null);
        $session->method('getQuote')->willReturn($quote);

        $orderRepository = $this->createMock(OrderRepositoryInterface::class);
        $orderRepository->expects($reordered ? self::exactly(2) : self::never())
            ->method('get')
            ->with($source->getId())
            ->willReturn($source);
        $orderManagement = $this->createMock(OrderManagementInterface::class);
        $orderManagement->expects($edited ? self::once() : self::never())
            ->method('cancel')
            ->with($source->getId());
        $quoteManagement = $this->createMock(QuoteManagement::class);
        $quoteManagement->expects(self::once())
            ->method('submit')
            ->with($quote, $expectedOrderData)
            ->willReturn($order);
        $objectManagerHelper = new ObjectManagerHelper($this);
        $model = $this->getMockBuilder(Create::class)
            ->setConstructorArgs($objectManagerHelper->getConstructArguments(
                Create::class,
                [
                    'quoteSession' => $session,
                    'quoteManagement' => $quoteManagement,
                    'orderManagement' => $orderManagement,
                    'orderRepositoryInterface' => $orderRepository,
                ]
            ))
            ->onlyMethods(['_prepareCustomer', '_validate', '_prepareQuoteItems', 'recollectCart'])
            ->getMock();

        self::assertSame($order, $model->createOrder());
        self::assertSame($reservedOrderId, $quote->getReservedOrderId());
        if ($sourceData) {
            self::assertSame($order->getId(), $source->getRelationChildId());
            self::assertSame($order->getIncrementId(), $source->getRelationChildRealId());
        }
    }

    /**
     * @return array
     */
    public static function createOrderRelationsDataProvider(): array
    {
        $source = ['entity_id' => 10, 'increment_id' => '100000010'];
        $relation = ['relation_parent_id' => 10, 'relation_parent_real_id' => '100000010'];
        $editedSource = [
            'entity_id' => 10,
            'increment_id' => '100000001-2',
            'original_increment_id' => '100000001',
            'edit_increment' => 2,
        ];

        return [
            'new order' => [false, false, [], [], null],
            'reorder' => [true, false, $source, $relation, null],
            'reorder edited order' => [
                true,
                false,
                $editedSource,
                ['relation_parent_id' => 10, 'relation_parent_real_id' => '100000001-2'],
                null,
            ],
            'edit reordered order' => [
                false,
                true,
                $source + ['relation_parent_id' => 1, 'relation_parent_real_id' => '100000001'],
                [
                    'original_increment_id' => '100000010',
                    'relation_parent_id' => 10,
                    'relation_parent_real_id' => '100000010',
                    'edit_increment' => 1,
                    'increment_id' => '100000010-1',
                ],
                '100000010-1',
            ],
            'edit existing revision' => [
                false,
                true,
                $editedSource,
                [
                    'original_increment_id' => '100000001',
                    'relation_parent_id' => 10,
                    'relation_parent_real_id' => '100000001-2',
                    'edit_increment' => 3,
                    'increment_id' => '100000001-3',
                ],
                '100000001-3',
            ],
        ];
    }

    /**
     *  Test case for setShippingAsBilling
     *
     * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
     */
    #[DataProvider('setShippingAsBillingDataProvider')]
    public function testSetShippingAsBilling(bool $flag, array $billingData, array $shippingData): void
    {
        $billingAddress = $this->createPartialMock(Address::class, ['getData']);
        $shippingAddress = $this->createPartialMock(
            Address::class,
            [
                'addData',
                'setSameAsBilling',
                'getData',
            ]
        );
        $billingAddress->expects($this->any())
            ->method('getData')
            ->willReturn($billingData);
        $shippingAddress->expects($this->any())
            ->method('getData')
            ->willReturn($shippingData);
        $shippingAddress->expects($this->any())
            ->method('addData')
            ->willReturnSelf();
        $shippingAddress->expects($this->any())
            ->method('setSameAsBilling')
            ->with($flag)
            ->willReturnSelf();
        $quote = $this->createPartialMockWithReflection(Quote::class, array_merge(['setRecollect'], [
                    'getBillingAddress',
                    'getShippingAddress'
                ]));

        $quote->expects($this->any())
            ->method('getBillingAddress')
            ->willReturn($billingAddress);
        $quote->expects($this->any())
            ->method('getShippingAddress')
            ->willReturn($shippingAddress);
        $quote->expects($this->any())
            ->method('setRecollect')
            ->willReturn(true);
        $this->sessionQuote
            ->method('getQuote')
            ->willReturn($quote);
        $this->adminOrderCreate->setShippingAsBilling($flag);
    }

    /**
     * Data provider for setShippingAsBilling function
     *
     * @return array
     */
    public static function setShippingAsBillingDataProvider(): array
    {
        return [
            'testcase when sameAsBillingFlag is false' => [
                false,
                [
                    'quote_id' => 1,
                    'entity_id' => 1,
                    'same_as_billing' => 1,
                    'customer_address_id' => null,
                    'weight' => '0.0000',
                    'free_shipping' => '0'
                ],
                [
                    'quote_id' => 1,
                    'entity_id' => 1,
                    'same_as_billing' => 1,
                    'customer_address_id' => null,
                    'weight' => '0.0000',
                    'free_shipping' => '0'
                ]
            ],
            'testcase when sameAsBillingFlag is true and there is no `weight` property' => [
                true,
                [
                    'quote_id' => 1,
                    'entity_id' => 1,
                    'same_as_billing' => 1,
                    'customer_address_id' => null,
                    'free_shipping' => '0'
                ],
                [
                    'quote_id' => 1,
                    'entity_id' => 1,
                    'same_as_billing' => 1,
                    'customer_address_id' => null,
                    'free_shipping' => '0'
                ]
            ],
            'testcase when sameAsBillingFlag is true and there is `weight` property' => [
                false,
                [
                    'quote_id' => 1,
                    'entity_id' => 1,
                    'same_as_billing' => 1,
                    'customer_address_id' => null,
                    'weight' => '0.0000',
                    'free_shipping' => '1'
                ],
                [
                    'quote_id' => 1,
                    'entity_id' => 1,
                    'same_as_billing' => 1,
                    'customer_address_id' => null,
                    'weight' => '8.0000',
                    'free_shipping' => '1'
                ]
            ]
        ];
    }

    public function testGetQuoteAssignsCustomerWhenCustomerIdPresent(): void
    {
        $quote = $this->createPartialMockWithReflection(
            Quote::class,
            ['updateCustomerData', 'getCustomerId']
        );

        $quote->expects($this->once())
            ->method('getCustomerId')
            ->willReturn(self::CUSTOMER_ID);

        $customerData = $this->getMockBuilder(CustomerInterface::class)
            ->getMock();

        $customerRepository = $this->getMockBuilder(CustomerRepositoryInterface::class)
            ->getMock();
        $customerRepository->expects($this->once())
            ->method('getById')
            ->with(self::CUSTOMER_ID)
            ->willReturn($customerData);

        $quote->expects($this->once())
            ->method('updateCustomerData')
            ->with($customerData);

        $this->sessionQuote->expects($this->once())
            ->method('getQuote')
            ->willReturn($quote);

        $subject = $this->createAdminOrderCreateWithCustomerRepository($customerRepository);

        $result = $subject->getQuote();

        $this->assertSame($quote, $result);
    }

    public function testGetQuoteSkipsAssignWhenNoCustomerId(): void
    {
        $quote = $this->createPartialMockWithReflection(
            Quote::class,
            ['updateCustomerData', 'getCustomerId']
        );

        $quote->expects($this->once())
            ->method('getCustomerId')
            ->willReturn(0);

        $quote->expects($this->never())
            ->method('updateCustomerData');

        $customerRepository = $this->getMockBuilder(CustomerRepositoryInterface::class)
            ->getMock();
        $customerRepository->expects($this->never())
            ->method('getById');

        $this->sessionQuote->expects($this->once())
            ->method('getQuote')
            ->willReturn($quote);

        $subject = $this->createAdminOrderCreateWithCustomerRepository($customerRepository);

        $result = $subject->getQuote();

        $this->assertSame($quote, $result);
    }

    private function createAdminOrderCreateWithCustomerRepository(
        CustomerRepositoryInterface $customerRepository
    ): Create {
        $objectManagerHelper = new ObjectManagerHelper($this);
        return $objectManagerHelper->getObject(
            Create::class,
            [
                '_objectManager' => $this->objectManager,
                'messageManager' => $this->messageManager,
                'quoteSession' => $this->sessionQuote,
                'metadataFormFactory' => $this->formFactory,
                'customerFactory' => $this->customerFactory,
                'groupRepository' => $this->groupRepository,
                'quoteItemUpdater' => $this->itemUpdater,
                'customerMapper' => $this->customerMapper,
                'dataObjectHelper' => $this->dataObjectHelper,
                'quoteRepository' => $this->quoteRepository,
                'quoteFactory' => $this->quoteFactory,
                'customerRepository' => $customerRepository,
            ]
        );
    }
}
