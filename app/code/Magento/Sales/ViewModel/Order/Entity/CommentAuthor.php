<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Sales\ViewModel\Order\Entity;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Sales\Model\Order\Status\History;
use Magento\User\Model\UserFactory;

/**
 * Staff name for an order note, separate from its editable text.
 */
class CommentAuthor implements ArgumentInterface
{
    /**
     * @param UserFactory $userFactory
     */
    public function __construct(private readonly UserFactory $userFactory)
    {
    }

    /**
     * Resolve existing staff only; unknown and non-admin authors have no staff label.
     *
     * @param History $comment
     * @return string
     */
    public function getName(History $comment): string
    {
        if ((int) $comment->getUserType() !== UserContextInterface::USER_TYPE_ADMIN || !$comment->getUserId()) {
            return '';
        }
        $user = $this->userFactory->create()->load($comment->getUserId());
        return $user->getId() ? trim($user->getFirstname() . ' ' . $user->getLastname()) : '';
    }
}
