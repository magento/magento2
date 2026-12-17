<?php
/** Copyright 2026 Adobe. All Rights Reserved. */
declare(strict_types=1);

namespace Magento\Sales\Test\Unit\Controller\Adminhtml\Order;

use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\Result\Page;
use Magento\Framework\View\Result\PageFactory;
use Magento\Sales\Api\OrderStatusHistoryRepositoryInterface;
use Magento\Sales\Controller\Adminhtml\Order\EditComment;
use Magento\Sales\Helper\SalesEntityCommentValidator;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Status\History;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EditCommentTest extends TestCase
{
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
        $order = $this->createMock(Order::class);
        $order->method('getEntityId')->willReturn(2);
        $order->expects(self::never())->method('save');
        $request = $this->createMock(Http::class);
        $request->expects(self::once())->method('getPost')->with('comment')->willReturn([
            'comment_id' => 4, 'comment' => ' Updated ', 'user_id' => 99, 'user_type' => 99,
            'status' => 'complete', 'is_visible_on_front' => 0, 'is_customer_notified' => 0
        ]);
        $repository = $this->createMock(OrderStatusHistoryRepositoryInterface::class);
        $repository->method('get')->with(4)->willReturn($history);
        $repository->expects($saved ? self::once() : self::never())->method('save')->with($history);
        $validator = $this->createStub(SalesEntityCommentValidator::class);
        $validator->method('isEditCommentAllowed')->willReturn($authorAllowed);
        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturnMap([
            [OrderStatusHistoryRepositoryInterface::class, $repository],
            [SalesEntityCommentValidator::class, $validator]
        ]);
        $objectManager->expects(self::never())->method('create');
        $page = $this->createStub(Page::class);
        $pageFactory = $this->createStub(PageFactory::class);
        $pageFactory->method('create')->willReturn($page);
        $json = $this->createStub(Json::class);
        $json->method('setData')->willReturnSelf();
        $jsonFactory = $this->createStub(JsonFactory::class);
        $jsonFactory->method('create')->willReturn($json);
        $controller = $this->getMockBuilder(EditComment::class)->disableOriginalConstructor()
            ->onlyMethods(['_initOrder', 'getRequest'])->getMock();
        $controller->expects(self::once())->method('_initOrder')->willReturn($order);
        $controller->expects(self::once())->method('getRequest')->willReturn($request);
        foreach (['_objectManager' => $objectManager, 'resultPageFactory' => $pageFactory,
            'resultJsonFactory' => $jsonFactory] as $property => $value) {
            (new \ReflectionProperty(EditComment::class, $property))->setValue($controller, $value);
        }
        self::assertSame($saved ? $page : $json, $controller->execute());
        if ($saved) {
            $before['comment'] = 'Updated';
        }
        self::assertSame($before, $history->getData());
        self::assertSame('Magento_Sales::comment', EditComment::ADMIN_RESOURCE);
    }

    public static function edits(): array
    {
        return ['own note' => [2, true, true], 'other author' => [2, false, false],
            'another order' => [3, true, false]];
    }
}
