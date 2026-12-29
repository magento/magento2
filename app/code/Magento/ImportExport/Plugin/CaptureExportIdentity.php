<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\ImportExport\Plugin;

use Magento\Framework\MessageQueue\Consumer\ConfigInterface;
use Magento\Framework\MessageQueue\EnvelopeInterface;
use Magento\Framework\MessageQueue\MessageController;
use Magento\Framework\MessageQueue\MessageLockException;
use Magento\ImportExport\Model\Export\Attempt;

class CaptureExportIdentity
{
    /**
     * @param Attempt $attempt
     * @param ConfigInterface $consumerConfig
     */
    public function __construct(
        private readonly Attempt $attempt,
        private readonly ConfigInterface $consumerConfig
    ) {
    }

    /**
     * Capture native export lock ownership without changing other consumers.
     *
     * @param MessageController $subject
     * @param callable $proceed
     * @param EnvelopeInterface $envelope
     * @param string $consumerName
     * @return mixed
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function aroundLock(
        MessageController $subject,
        callable $proceed,
        EnvelopeInterface $envelope,
        $consumerName
    ) {
        $properties = $envelope->getProperties();
        if ($consumerName !== 'exportProcessor'
            || ($properties['topic_name'] ?? null) !== 'import_export.export'
            || empty($properties['message_id'])
        ) {
            return $proceed($envelope, $consumerName);
        }
        $consumer = $this->consumerConfig->getConsumer($consumerName);
        $identity = $this->attempt->identity(
            (string)$consumer->getConnection(),
            (string)$consumer->getQueue(),
            (string)$properties['message_id']
        );
        if ($this->attempt->exists($identity)) {
            throw new MessageLockException(__('This export request has already been accepted for processing.'));
        }
        $lock = $proceed($envelope, $consumerName);
        $this->attempt->capture(
            $identity,
            (string)$properties['message_id'],
            (int)$lock->getId(),
            (string)$lock->getMessageCode()
        );
        return $lock;
    }
}
