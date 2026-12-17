<?php
/**
 * Copyright 2018 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Sales\Test\Unit\Controller\Adminhtml\Order;

use Magento\Backend\App\Action\Context;
use Magento\Backend\Model\View\Result\Redirect;
use Magento\Backend\Model\View\Result\RedirectFactory;
use Magento\Framework\App\Request\Http;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Api\OrderStatusHistoryRepositoryInterface;
use Magento\Sales\Controller\Adminhtml\Order\AddComment;
use Magento\Sales\Helper\SalesEntityCommentValidator;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Email\Sender\OrderCommentSender;
use Magento\Sales\Model\Order\Status\History;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class AddCommentTest extends TestCase
{
    /**
     * @var AddComment
     */
    private $addCommentController;

    /**
     * @var Context|MockObject
     */
    private $contextMock;

    /**
     * @var Order|MockObject
     */
    private $orderMock;

    /**
     * @var RedirectFactory|MockObject
     */
    private $resultRedirectFactoryMock;

    /**
     * @var Redirect|MockObject
     */
    private $resultRedirectMock;

    /**
     * @var Http|MockObject
     */
    private $requestMock;

    /**
     * @var OrderRepositoryInterface|MockObject
     */
    private $orderRepositoryMock;

    /**
     * @var AuthorizationInterface|MockObject
     */
    private $authorizationMock;

    /**
     * @var History|MockObject
     */
    private $statusHistoryCommentMock;

    /**
     * @var ObjectManagerInterface|MockObject
     */
    private $objectManagerMock;

    /** @var JsonFactory|MockObject */
    private $jsonFactory;

    /** @var PageFactory|MockObject */
    private $pageFactory;

    /** @var Json|MockObject */
    private $resultJson;

    /**
     * Test setup
     */
    protected function setUp(): void
    {
        $this->contextMock = $this->createMock(Context::class);
        $this->requestMock = $this->createMock(Http::class);
        $this->orderRepositoryMock = $this->createMock(OrderRepositoryInterface::class);
        $this->orderMock = $this->createMock(Order::class);
        $this->resultRedirectFactoryMock = $this->createMock(RedirectFactory::class);
        $this->resultRedirectMock = $this->createMock(Redirect::class);
        $this->authorizationMock = $this->createMock(AuthorizationInterface::class);
        $this->statusHistoryCommentMock = $this->createMock(History::class);
        $this->objectManagerMock = $this->createMock(ObjectManagerInterface::class);

        $this->contextMock->expects($this->once())->method('getRequest')->willReturn($this->requestMock);

        $this->resultJson = $this->createMock(Json::class);
        $this->jsonFactory = $this->createMock(JsonFactory::class);
        $this->pageFactory = $this->createMock(PageFactory::class);

        $objectManagerHelper = new ObjectManager($this);
        $this->addCommentController = $objectManagerHelper->getObject(
            AddComment::class,
            [
                'context' => $this->contextMock,
                'orderRepository' => $this->orderRepositoryMock,
                '_authorization' => $this->authorizationMock,
                '_objectManager' => $this->objectManagerMock,
                'resultJsonFactory' => $this->jsonFactory,
                'resultPageFactory' => $this->pageFactory
            ]
        );
    }

    /**
     * @param array $historyData
     * @param string $orderStatus
     * @param bool $userHasResource
     * @param bool $expectedNotify
     * @param string $expectedOrderStatus
     *
     */
    #[DataProvider('executeWillNotifyCustomerDataProvider')]
    public function testExecuteWillNotifyCustomer(
        array $historyData,
        string $orderStatus,
        bool $userHasResource,
        bool $expectedNotify,
        string $expectedOrderStatus
    ) {
         $orderId = 30;
         $this->requestMock->expects($this->once())->method('getParam')->with('order_id')->willReturn($orderId);
         $this->orderMock->expects($this->any())->method('getDataByKey')
            ->with('status')->willReturn($orderStatus);
         $this->orderRepositoryMock->expects($this->once())
            ->method('get')
            ->willReturn($this->orderMock);
         $this->requestMock->expects($this->exactly(2))->method('getPost')->willReturnCallback(
             static fn ($key) => $key === 'history' ? $historyData : null
         );
         $this->authorizationMock->expects($this->any())->method('isAllowed')->willReturn($userHasResource);
         $this->orderMock->expects($this->once())
            ->method('addStatusHistoryComment')
            ->willReturn($this->statusHistoryCommentMock);
         $this->statusHistoryCommentMock->expects($this->once())
            ->method('setIsCustomerNotified')
            ->with($expectedNotify);
         $this->objectManagerMock->expects($this->once())->method('create')->willReturn(
             $this->createMock(OrderCommentSender::class)
         );

        // Verify the getOrderStatus method call
         $this->orderMock->expects($this->once())->method('setStatus')->with($expectedOrderStatus);
         $this->orderMock->expects($this->once())->method('save');
         $this->statusHistoryCommentMock->expects($this->once())->method('save');

         $this->addCommentController->execute();
    }

    /**
     * @return array
     */
    public static function executeWillNotifyCustomerDataProvider()
    {
        return [
            'User Has Access - Notify True' => [
                'historyData' => [
                    'comment' => 'Great Product!',
                    'is_customer_notified' => true,
                    'status' => 'processing'
                ],
                'orderStatus' => 'processing',
                'userHasResource' => true,
                'expectedNotify' => true,
                'expectedOrderStatus' => 'processing'
            ],
            'User Has Access - Notify False' => [
                'historyData' => [
                    'comment' => 'Great Product!',
                    'is_customer_notified' => false,
                    'status' => 'processing'
                ],
                'orderStatus' => 'processing',
                'userHasResource' => true,
                'expectedNotify' => false,
                'expectedOrderStatus' => 'processing'
            ],
            'User Has Access - Notify Unset' => [
                'historyData' => [
                    'comment' => 'Great Product!',
                    'status' => 'processing'
                ],
                'orderStatus' => 'fraud',
                'userHasResource' => true,
                'expectedNotify' => false,
                'expectedOrderStatus' => 'processing'
            ],
            'User No Access - Notify True' => [
                'historyData' => [
                    'comment' => 'Great Product!',
                    'is_customer_notified' => true,
                    'status' => 'fraud'
                ],
                'orderStatus' => 'processing',
                'userHasResource' => false,
                'expectedNotify' => false,
                'expectedOrderStatus' => 'fraud'
            ],
            'User No Access - Notify False' => [
                'historyData' => [
                    'comment' => 'Great Product!',
                    'is_customer_notified' => false,
                    'status' => 'processing'
                ],
                'orderStatus' => 'complete',
                'userHasResource' => false,
                'expectedNotify' => false,
                'expectedOrderStatus' => 'processing'
            ],
            'User No Access - Notify Unset' => [
                'historyData' => [
                    'comment' => 'Great Product!',
                    'status' => 'processing'
                ],
                'orderStatus' => 'complete',
                'userHasResource' => false,
                'expectedNotify' => false,
                'expectedOrderStatus' => 'processing'
            ],
        ];
    }

    /**
     * Assert error message for empty comment value
     *
     * @return void
     */
    public function testExecuteForEmptyCommentMessage(): void
    {
        $orderId = 30;
        $orderStatus = 'processing';
        $historyData = [
            'comment' => '',
            'is_customer_notified' => false,
            'status' => 'processing'
        ];

        $this->requestMock->expects($this->once())->method('getParam')->with('order_id')->willReturn($orderId);
        $this->orderMock->expects($this->atLeastOnce())->method('getDataByKey')
            ->with('status')->willReturn($orderStatus);
        $this->orderRepositoryMock->expects($this->once())
            ->method('get')
            ->willReturn($this->orderMock);
        $this->requestMock->expects($this->exactly(2))->method('getPost')->willReturnCallback(
            static fn ($key) => $key === 'history' ? $historyData : null
        );

        $this->resultJson->expects($this->once())
            ->method('setData')
            ->with(
                [
                    'error' => true,
                    'message' => 'Please provide a comment text or ' .
                        'update the order status to be able to submit a comment for this order.'
                ]
            )
            ->willReturnSelf();
        $this->jsonFactory->expects($this->once())
            ->method('create')
            ->willReturn($this->resultJson);

        $this->assertSame($this->resultJson, $this->addCommentController->execute());
    }

    #[DataProvider('edits')]
    public function testTextOnlyUpdate(int $parentId, bool $authorAllowed, bool $saved): void
    {
        $history = (new \ReflectionClass(History::class))->newInstanceWithoutConstructor();
        $history->setData([
            'entity_id' => 4, 'parent_id' => $parentId, 'comment' => 'Original', 'user_id' => 7,
            'user_type' => 2, 'created_at' => '2026-01-01 00:00:00', 'status' => 'pending',
            'is_visible_on_front' => 1, 'is_customer_notified' => 1
        ]);
        $before = $history->getData();
        $this->requestMock->method('getParam')->with('order_id')->willReturn(2);
        $this->orderRepositoryMock->method('get')->with(2)->willReturn($this->orderMock);
        $this->orderMock->method('getEntityId')->willReturn(2);
        $this->orderMock->expects(self::never())->method('save');
        $this->requestMock->expects(self::once())->method('getPost')->with('comment')->willReturn([
            'comment_id' => 4, 'comment' => ' Updated ', 'user_id' => 99, 'user_type' => 99,
            'status' => 'complete', 'is_visible_on_front' => 0, 'is_customer_notified' => 0
        ]);
        $repository = $this->createMock(OrderStatusHistoryRepositoryInterface::class);
        $repository->method('get')->with(4)->willReturn($history);
        $repository->expects($saved ? self::once() : self::never())->method('save')->with($history);
        $validator = $this->createStub(SalesEntityCommentValidator::class);
        $validator->method('isEditCommentAllowed')->willReturn($authorAllowed);
        $this->objectManagerMock->method('get')->willReturnMap([
            [OrderStatusHistoryRepositoryInterface::class, $repository],
            [SalesEntityCommentValidator::class, $validator]
        ]);
        $this->objectManagerMock->expects(self::never())->method('create');
        $page = $this->createStub(Page::class);
        $this->pageFactory->expects($saved ? self::once() : self::never())->method('create')->willReturn($page);
        $this->resultJson->expects($saved ? self::never() : self::once())->method('setData')->willReturnSelf();
        $this->jsonFactory->expects($saved ? self::never() : self::once())
            ->method('create')->willReturn($this->resultJson);
        self::assertSame($saved ? $page : $this->resultJson, $this->addCommentController->execute());
        if ($saved) {
            $before['comment'] = 'Updated';
        }
        self::assertSame($before, $history->getData());
        self::assertSame('Magento_Sales::comment', AddComment::ADMIN_RESOURCE);
    }

    public static function edits(): array
    {
        return [
            'own note' => [2, true, true],
            'other author' => [2, false, false],
            'another order' => [3, true, false]
        ];
    }
}
