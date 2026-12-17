<?php
/**
 * Copyright 2025 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Sales\Helper;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\App\Helper\AbstractHelper;
use Magento\Framework\App\Helper\Context;
use Magento\Sales\Api\Data\CreditmemoCommentInterface;
use Magento\Sales\Api\Data\InvoiceCommentInterface;
use Magento\Sales\Api\Data\OrderStatusHistoryInterface as OrderHistory;
use Magento\Sales\Api\Data\ShipmentCommentInterface;

/**
 * Sales module base helper
 */
class SalesEntityCommentValidator extends AbstractHelper
{
    /**
     * UserContextInterface
     *
     * @var UserContextInterface
     */
    private UserContextInterface $userContext;

    /**
     * @param Context $context
     * @param UserContextInterface $userContext
     */
    public function __construct(
        Context $context,
        UserContextInterface $userContext
    ) {
        $this->userContext = $userContext;
        parent::__construct(
            $context
        );
    }

    /**
     * Check whether sales entity comments are allowed to edit or not
     *
     * @param CreditmemoCommentInterface|InvoiceCommentInterface|ShipmentCommentInterface|OrderHistory $salesEntityComment
     * @return bool
     */
    public function isEditCommentAllowed(
        CreditmemoCommentInterface|InvoiceCommentInterface|ShipmentCommentInterface|OrderHistory $salesEntityComment
    ): bool {
        if ($salesEntityComment instanceof OrderHistory &&
            (!$salesEntityComment->getData('user_id') || !$salesEntityComment->getData('user_type'))) {
            return false;
        }
        if (!empty($salesEntityComment->getId())) {
            if ($salesEntityComment->getData('user_id') != $this->userContext->getUserId() ||
                $salesEntityComment->getData('user_type') != $this->userContext->getUserType()) {
                return false;
            }
        }

        return true;
    }
}
