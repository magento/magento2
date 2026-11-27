<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\ImportExport\Model\Export;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Escaper;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\MessageQueue\MessageLockException;
use Magento\Framework\Notification\NotifierInterface;
use Magento\ImportExport\Api\Data\LocalizedExportInfoInterface;
use Magento\ImportExport\Model\ResourceModel\Export\Attempt as AttemptResource;
use Psr\Log\LoggerInterface;

class Attempt
{
    public const RUN_TOKEN_ENV = 'MAGENTO_CONSUMER_RUN_ID';
    private const HEARTBEAT_INTERVAL = 30;
    private const UNCONFIRMED_INTERVAL = 600;

    private ?array $pending = null;
    private ?array $current = null;
    private float $nextHeartbeat = 0;

    public function __construct(
        private readonly AttemptResource $resource,
        private readonly Filesystem $filesystem,
        private readonly NotifierInterface $notifier,
        private readonly LoggerInterface $logger,
        private readonly Escaper $escaper
    ) {
    }

    public function identity(string $connection, string $queue, string $messageId): string
    {
        return hash('sha256', $connection . "\0" . $queue . "\0" . $messageId);
    }

    public function exists(string $identity): bool
    {
        return $this->resource->find($identity) !== null;
    }

    public function capture(string $identity, string $messageId, int $lockId, string $messageCode): void
    {
        $this->pending = [
            'attempt_id' => $identity,
            'message_id' => $messageId,
            'queue_lock_id' => $lockId,
            'message_code' => $messageCode,
        ];
    }

    public function start(LocalizedExportInfoInterface $exportInfo): bool
    {
        if ($this->pending === null) {
            return false;
        }
        $data = $this->pending;
        $this->pending = null;
        $token = bin2hex(random_bytes(16));
        $runToken = (string)getenv(self::RUN_TOKEN_ENV);
        $data += [
            'owner_token' => $token,
            'run_token' => preg_match('/\A[0-9a-f]{32}\z/', $runToken) ? $runToken : bin2hex(random_bytes(16)),
            'owner_host' => gethostname() ?: '',
            'file_name' => (string)$exportInfo->getFileName(),
            'entity' => (string)$exportInfo->getEntity(),
            'temp_path' => 'export/' . $token . '.tmp',
            'state' => 'running',
            'updated_at' => gmdate('Y-m-d H:i:s'),
        ];
        if (!$this->resource->claim($data)) {
            $this->resource->releaseMessageLock((int)$data['queue_lock_id'], (string)$data['message_code']);
            throw new MessageLockException(__('This export request has already been accepted for processing.'));
        }
        $this->current = $data;
        $this->nextHeartbeat = microtime(true) + self::HEARTBEAT_INTERVAL;
        return true;
    }

    public function temporaryPath(string $fileName): ?string
    {
        return $this->current !== null && $this->current['file_name'] === $fileName
            ? $this->current['temp_path']
            : null;
    }

    public function heartbeat(): void
    {
        if ($this->current === null || microtime(true) < $this->nextHeartbeat) {
            return;
        }
        $this->updateOwned(['updated_at' => gmdate('Y-m-d H:i:s')], ['running']);
        $this->nextHeartbeat = microtime(true) + self::HEARTBEAT_INTERVAL;
    }

    public function publishing(): void
    {
        if ($this->current !== null) {
            $this->updateOwned(['state' => 'publishing', 'updated_at' => gmdate('Y-m-d H:i:s')], ['running']);
            $this->current['state'] = 'publishing';
        }
    }

    public function succeeded(): void
    {
        if ($this->current !== null) {
            $this->updateOwned(['state' => 'succeeded', 'updated_at' => gmdate('Y-m-d H:i:s')], ['publishing']);
            $this->current['state'] = 'succeeded';
            $this->notify($this->current['attempt_id']);
        }
    }

    public function failed(): void
    {
        if ($this->current === null || $this->current['state'] === 'succeeded') {
            return;
        }
        $state = $this->current['state'] === 'publishing' ? 'unknown' : 'failed';
        $this->updateOwned(
            ['state' => $state, 'updated_at' => gmdate('Y-m-d H:i:s')],
            ['running', 'publishing']
        );
        $this->current['state'] = $state;
        $this->notify($this->current['attempt_id']);
    }

    public function clear(): void
    {
        $this->pending = null;
        $this->current = null;
    }

    public function stopped(string $runToken): void
    {
        if (!preg_match('/\A[0-9a-f]{32}\z/', $runToken)) {
            return;
        }
        $row = $this->resource->stopRun($runToken);
        if ($row !== null) {
            $this->resource->update(
                $row['attempt_id'],
                ['state' => $row['state'] === 'publishing' ? 'unknown' : 'failed'],
                ['state = ?' => $row['state'], 'owner_token = ?' => $row['owner_token']]
            );
            $this->cleanup($row['attempt_id']);
            $this->notify($row['attempt_id']);
        }
    }

    public function reconcile(): void
    {
        $cutoff = gmdate('Y-m-d H:i:s', time() - self::UNCONFIRMED_INTERVAL);
        foreach ($this->resource->pendingNotifications($cutoff) as $identity) {
            $this->notify($identity);
        }
        foreach ($this->resource->pendingCleanup() as $identity) {
            $this->cleanup($identity);
        }
    }

    private function updateOwned(array $data, array $states): void
    {
        $count = $this->resource->update(
            $this->current['attempt_id'],
            $data,
            [
                'owner_token = ?' => $this->current['owner_token'],
                'owner_stopped = ?' => 0,
                'state IN (?)' => $states,
            ]
        );
        if ($count !== 1) {
            throw new LocalizedException(__('The export attempt is no longer owned by this worker.'));
        }
    }

    private function notify(string $identity): void
    {
        try {
            $this->resource->lock($identity, function (array $row): void {
                $state = $row['state'];
                if (in_array($state, ['running', 'publishing'], true)) {
                    if ($row['updated_at'] >= gmdate('Y-m-d H:i:s', time() - self::UNCONFIRMED_INTERVAL)) {
                        return;
                    }
                    $state = 'unconfirmed';
                }
                if ($row['notified_state'] === $state) {
                    return;
                }
                $fileName = $this->escaper->escapeHtml($row['file_name']);
                if ($state === 'succeeded') {
                    $this->notifier->addNotice(
                        __('Your export file is ready'),
                        __('The export file "%1" is ready on the Export page.', $fileName)
                    );
                } elseif ($state === 'failed') {
                    $this->notifier->addCritical(
                        __('Error during export process occurred'),
                        __(
                            'The export "%1" did not complete. Start a new export. '
                            . 'If the problem continues, ask your system administrator to check the logs.',
                            $fileName
                        )
                    );
                } else {
                    $this->notifier->addMinor(
                        __('Export outcome could not be confirmed'),
                        __(
                            'We could not confirm whether the export "%1" completed. '
                            . 'Check the Export page before starting another export.',
                            $fileName
                        )
                    );
                }
                $this->resource->update($row['attempt_id'], ['notified_state' => $state]);
            });
        } catch (\Throwable $exception) {
            $this->logger->critical('Export notification remains pending.', ['exception' => $exception]);
        }
    }

    private function cleanup(string $identity): void
    {
        try {
            $this->resource->lock($identity, function (array $row): void {
                if (!(bool)$row['owner_stopped']) {
                    return;
                }
                if ($row['state'] !== 'succeeded') {
                    $this->resource->releaseMessageLock((int)$row['queue_lock_id'], $row['message_code']);
                }
                $data = ['cleanup_checked_at' => gmdate('Y-m-d H:i:s')];
                $directory = $this->filesystem->getDirectoryWrite(DirectoryList::VAR_IMPORT_EXPORT);
                // A stopped process does not prove that a remote storage request has finished.
                if ($row['state'] !== 'unknown'
                    && $row['owner_host'] !== ''
                    && $row['owner_host'] === gethostname()
                    && get_class($directory->getDriver()) === File::class
                ) {
                    if ($directory->isFile($row['temp_path'])) {
                        $directory->delete($row['temp_path']);
                    }
                    $data['cleanup_state'] = 'complete';
                }
                $this->resource->update($row['attempt_id'], $data);
            });
        } catch (\Throwable $exception) {
            $this->logger->critical('Export cleanup remains pending.', ['exception' => $exception]);
        }
    }
}
