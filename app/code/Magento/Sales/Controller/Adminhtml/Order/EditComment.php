<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Sales\Controller\Adminhtml\Order;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Api\OrderStatusHistoryRepositoryInterface;
use Magento\Sales\Helper\SalesEntityCommentValidator;

/**
 * Update only the text of an existing order note.
 */
class EditComment extends \Magento\Sales\Controller\Adminhtml\Order implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'Magento_Sales::comment';

    /**
     * Save the edited order note and reload the history block.
     *
     * @return \Magento\Framework\Controller\ResultInterface
     */
    public function execute()
    {
        $order = $this->_initOrder();
        if (!$order) {
            return $this->resultRedirectFactory->create()->setPath('sales/*/');
        }
        try {
            $data = $this->getRequest()->getPost('comment');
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
            return $this->resultPageFactory->create();
        } catch (LocalizedException $exception) {
            $response = ['error' => true, 'message' => $exception->getMessage()];
        } catch (\Exception $exception) {
            $response = ['error' => true, 'message' => __('We cannot update the order comment.')];
        }
        return $this->resultJsonFactory->create()->setData($response);
    }
}
