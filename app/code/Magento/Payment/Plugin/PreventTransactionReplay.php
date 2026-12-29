<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Payment\Plugin;

use Magento\Framework\DB\TransactionCallback;
use Magento\Payment\Model\InfoInterface;
use Magento\Payment\Model\MethodInterface;

/**
 * Provider operations cannot be rolled back, so a running database transaction must not be replayed after one.
 *
 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
 */
class PreventTransactionReplay
{
    /**
     * Prevent replay before an order.
     *
     * @param MethodInterface $subject
     * @param InfoInterface $payment
     * @param float $amount
     * @return void
     */
    public function beforeOrder(MethodInterface $subject, InfoInterface $payment, $amount): void
    {
        $this->preventReplay($subject);
    }

    /**
     * Prevent replay before an authorization.
     *
     * @param MethodInterface $subject
     * @param InfoInterface $payment
     * @param float $amount
     * @return void
     */
    public function beforeAuthorize(MethodInterface $subject, InfoInterface $payment, $amount): void
    {
        $this->preventReplay($subject);
    }

    /**
     * Prevent replay before a capture.
     *
     * @param MethodInterface $subject
     * @param InfoInterface $payment
     * @param float $amount
     * @return void
     */
    public function beforeCapture(MethodInterface $subject, InfoInterface $payment, $amount): void
    {
        $this->preventReplay($subject);
    }

    /**
     * Prevent replay before a refund.
     *
     * @param MethodInterface $subject
     * @param InfoInterface $payment
     * @param float $amount
     * @return void
     */
    public function beforeRefund(MethodInterface $subject, InfoInterface $payment, $amount): void
    {
        $this->preventReplay($subject);
    }

    /**
     * Prevent replay before a cancellation.
     *
     * @param MethodInterface $subject
     * @param InfoInterface $payment
     * @return void
     */
    public function beforeCancel(MethodInterface $subject, InfoInterface $payment): void
    {
        $this->preventReplay($subject);
    }

    /**
     * Prevent replay before a void.
     *
     * @param MethodInterface $subject
     * @param InfoInterface $payment
     * @return void
     */
    public function beforeVoid(MethodInterface $subject, InfoInterface $payment): void
    {
        $this->preventReplay($subject);
    }

    /**
     * Prevent replay before a payment acceptance.
     *
     * @param MethodInterface $subject
     * @param InfoInterface $payment
     * @return void
     */
    public function beforeAcceptPayment(MethodInterface $subject, InfoInterface $payment): void
    {
        $this->preventReplay($subject);
    }

    /**
     * Prevent replay before a payment denial.
     *
     * @param MethodInterface $subject
     * @param InfoInterface $payment
     * @return void
     */
    public function beforeDenyPayment(MethodInterface $subject, InfoInterface $payment): void
    {
        $this->preventReplay($subject);
    }

    /**
     * Prevent replay before a provider initialization.
     *
     * @param MethodInterface $subject
     * @param string $paymentAction
     * @param object $stateObject
     * @return void
     */
    public function beforeInitialize(MethodInterface $subject, $paymentAction, $stateObject): void
    {
        $this->preventReplay($subject);
    }

    /**
     * Offline methods do not contact a provider.
     *
     * @param MethodInterface $subject
     * @return void
     */
    private function preventReplay(MethodInterface $subject): void
    {
        if (!$subject->isOffline()) {
            // phpstan:ignore phpStaticMethodCalls (Running transactions are tracked by the framework callback.)
            TransactionCallback::preventReplay();
        }
    }
}
