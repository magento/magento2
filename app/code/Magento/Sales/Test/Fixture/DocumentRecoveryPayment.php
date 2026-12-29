<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Sales\Test\Fixture;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Event\ManagerInterface;
use Magento\Payment\Block\Form;
use Magento\Payment\Block\Info;
use Magento\Payment\Gateway\Config\Config;
use Magento\Payment\Gateway\Config\ConfigValueHandler;
use Magento\Payment\Gateway\Config\ValueHandlerInterface;
use Magento\Payment\Gateway\Config\ValueHandlerPoolInterface;
use Magento\Payment\Gateway\Data\PaymentDataObjectFactory;
use Magento\Payment\Model\InfoInterface;
use Magento\Payment\Model\Method\Adapter;
use Psr\Log\LoggerInterface;

/**
 * Simulated gateway with observable, non-transactional capture and refund calls.
 */
class DocumentRecoveryPayment extends Adapter
{
    /**
     * @var int
     */
    private static int $captures = 0;

    /**
     * @var int
     */
    private static int $refunds = 0;

    /**
     * @param ManagerInterface $eventManager
     * @param PaymentDataObjectFactory $paymentDataObjectFactory
     * @param ScopeConfigInterface $scopeConfig
     * @param LoggerInterface $logger
     */
    public function __construct(
        ManagerInterface $eventManager,
        PaymentDataObjectFactory $paymentDataObjectFactory,
        ScopeConfigInterface $scopeConfig,
        LoggerInterface $logger
    ) {
        $valueHandlerPool = new class (
            new ConfigValueHandler(new Config($scopeConfig, 'document_recovery'))
        ) implements ValueHandlerPoolInterface {
            /**
             * @param ConfigValueHandler $handler
             */
            public function __construct(private readonly ConfigValueHandler $handler)
            {
            }

            /**
             * @inheritdoc
             * @SuppressWarnings(PHPMD.UnusedFormalParameter)
             */
            public function get($field): ValueHandlerInterface
            {
                return $this->handler;
            }
        };
        parent::__construct(
            $eventManager,
            $valueHandlerPool,
            $paymentDataObjectFactory,
            'document_recovery',
            Form::class,
            Info::class,
            logger: $logger
        );
    }

    /**
     * @inheritdoc
     */
    public function canCapture()
    {
        return true;
    }

    /**
     * @inheritdoc
     */
    public function canRefund()
    {
        return true;
    }

    /**
     * @inheritdoc
     */
    public function canRefundPartialPerInvoice()
    {
        return true;
    }

    /**
     * @inheritdoc
     */
    public function capture(InfoInterface $payment, $amount)
    {
        self::$captures++;
        $payment->setTransactionId('document-recovery-capture');
        return $this;
    }

    /**
     * @inheritdoc
     */
    public function refund(InfoInterface $payment, $amount)
    {
        self::$refunds++;
        $payment->setTransactionId('document-recovery-refund');
        return $this;
    }

    /**
     * Clear observations between test operations, not between gateway instances.
     *
     * @return void
     */
    public static function resetCalls(): void
    {
        self::$captures = 0;
        self::$refunds = 0;
    }

    /**
     * Get the number of capture calls across gateway instances.
     *
     * @return int
     */
    public static function getCaptureCount(): int
    {
        return self::$captures;
    }

    /**
     * Get the number of refund calls across gateway instances.
     *
     * @return int
     */
    public static function getRefundCount(): int
    {
        return self::$refunds;
    }
}
