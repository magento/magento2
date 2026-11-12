<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Sales\Test\Fixture;

use Magento\Directory\Helper\Data as DirectoryHelper;
use Magento\Framework\Api\AttributeValueFactory;
use Magento\Framework\Api\ExtensionAttributesFactory;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Data\Collection\AbstractDb;
use Magento\Framework\Model\Context;
use Magento\Framework\Model\ResourceModel\AbstractResource;
use Magento\Framework\Registry;
use Magento\Payment\Helper\Data as PaymentData;
use Magento\Payment\Model\InfoInterface;
use Magento\Payment\Model\Method\AbstractMethod;
use Magento\Payment\Model\Method\Logger;

/**
 * Simulated gateway with observable, non-transactional capture and refund calls.
 */
class DocumentRecoveryPayment extends AbstractMethod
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
     * @param Context $context
     * @param Registry $registry
     * @param ExtensionAttributesFactory $extensionFactory
     * @param AttributeValueFactory $customAttributeFactory
     * @param PaymentData $paymentData
     * @param ScopeConfigInterface $scopeConfig
     * @param Logger $logger
     * @param AbstractResource|null $resource
     * @param AbstractDb|null $resourceCollection
     * @param array $data
     * @param DirectoryHelper|null $directory
     * @SuppressWarnings(PHPMD.ExcessiveParameterList)
     */
    public function __construct(
        Context $context,
        Registry $registry,
        ExtensionAttributesFactory $extensionFactory,
        AttributeValueFactory $customAttributeFactory,
        PaymentData $paymentData,
        ScopeConfigInterface $scopeConfig,
        Logger $logger,
        ?AbstractResource $resource = null,
        ?AbstractDb $resourceCollection = null,
        array $data = [],
        ?DirectoryHelper $directory = null
    ) {
        $this->_code = 'document_recovery';
        $this->_canCapture = true;
        $this->_canRefund = true;
        $this->_canRefundInvoicePartial = true;
        parent::__construct(
            $context,
            $registry,
            $extensionFactory,
            $customAttributeFactory,
            $paymentData,
            $scopeConfig,
            $logger,
            $resource,
            $resourceCollection,
            $data,
            $directory
        );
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
