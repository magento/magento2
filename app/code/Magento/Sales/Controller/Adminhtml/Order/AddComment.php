<?php
/**
 * Copyright 2014 Adobe
 * All Rights Reserved.
 */
namespace Magento\Sales\Controller\Adminhtml\Order;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderStatusHistoryRepositoryInterface;
use Magento\Sales\Helper\SalesEntityCommentValidator;
use Magento\Sales\Model\Order\Email\Sender\OrderCommentSender;

/**
 * Class AddComment
 *
 * Add order comments and edit comments written by the current administrator.
 */
class AddComment extends \Magento\Sales\Controller\Adminhtml\Order implements HttpPostActionInterface
{
    /**
     * Authorization level of a basic admin session
     *
     * @see _isAllowed()
     */
    public const ADMIN_RESOURCE = 'Magento_Sales::comment';

    /**
     * ACL resource needed to send comment email notification
     */
    public const ADMIN_SALES_EMAIL_RESOURCE = 'Magento_Sales::emails';

    /**
     * Save an order comment and refresh the history block.
     *
     * @return \Magento\Framework\Controller\ResultInterface
     */
    public function execute()
    {
        $order = $this->_initOrder();
        if ($order) {
            $errorMessage = __('We cannot add order history.');
            try {
                $edit = $this->getRequest()->getPost('comment');
                if ($edit !== null) {
                    $errorMessage = __('We cannot update the order comment.');
                    $this->editComment($order, (array) $edit);
                    return $this->resultPageFactory->create();
                }

                $data = $this->getRequest()->getPost('history');
                if (empty($data['comment']) && $data['status'] == $order->getDataByKey('status')) {
                    $error = 'Please provide a comment text or ' .
                        'update the order status to be able to submit a comment for this order.';
                    throw new LocalizedException(__($error));
                }

                $orderStatus = $this->getOrderStatus($order, $data['status']);
                $order->setStatus($orderStatus);
                $notify = $data['is_customer_notified'] ?? false;
                $visible = $data['is_visible_on_front'] ?? false;

                if ($notify && !$this->_authorization->isAllowed(self::ADMIN_SALES_EMAIL_RESOURCE)) {
                    $notify = false;
                }

                $comment = trim(strip_tags($data['comment']));
                $history = $order->addStatusHistoryComment($comment, $orderStatus);
                $history->setIsVisibleOnFront($visible);
                $history->setIsCustomerNotified($notify);
                $history->save();

                $order->save();
                /** @var OrderCommentSender $orderCommentSender */
                $orderCommentSender = $this->_objectManager
                    ->create(\Magento\Sales\Model\Order\Email\Sender\OrderCommentSender::class);

                $orderCommentSender->send($order, $notify, $comment);

                return $this->resultPageFactory->create();
            } catch (LocalizedException $e) {
                $response = ['error' => true, 'message' => $e->getMessage()];
            } catch (\Exception $e) {
                $response = ['error' => true, 'message' => $errorMessage];
            }
            if (is_array($response)) {
                $resultJson = $this->resultJsonFactory->create();
                $resultJson->setData($response);
                return $resultJson;
            }
        }
        return $this->resultRedirectFactory->create()->setPath('sales/*/');
    }

    /**
     * Save only the text of an existing note.
     *
     * @param OrderInterface $order
     * @param array $data
     * @return void
     * @throws LocalizedException
     */
    private function editComment(OrderInterface $order, array $data): void
    {
        $text = trim(strip_tags((string) ($data['comment'] ?? '')));
        if ($text === '') {
            throw new LocalizedException(__('The comment is missing. Enter and try again.'));
        }

        $repository = $this->_objectManager->get(OrderStatusHistoryRepositoryInterface::class);
        $history = $repository->get((int) ($data['comment_id'] ?? 0));
        $validator = $this->_objectManager->get(SalesEntityCommentValidator::class);
        if ((int) $history->getParentId() !== (int) $order->getEntityId() ||
            !$validator->isEditCommentAllowed($history)) {
            throw new LocalizedException(__('You are not allowed to edit this comment.'));
        }

        $history->setComment($text);
        $repository->save($history);
    }

    /**
     * Get order status to set
     *
     * @param OrderInterface $order
     * @param string $historyStatus
     * @return string
     */
    private function getOrderStatus(OrderInterface $order, string $historyStatus): string
    {
        $config = $order->getConfig();
        if ($config === null) {
            return $historyStatus;
        }
        $statuses = $config->getStateStatuses($order->getState());

        if (!isset($statuses[$historyStatus])) {
            return $order->getDataByKey('status');
        }
        return $historyStatus;
    }
}
