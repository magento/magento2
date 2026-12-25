<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\ImportExport\Model\ResourceModel\Export;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;

class Attempt
{
    private const TABLE = 'importexport_export_attempt';

    /**
     * @param ResourceConnection $resource
     */
    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /**
     * Find an export attempt by its durable identity.
     *
     * @param string $identity
     * @return array|null
     */
    public function find(string $identity): ?array
    {
        $connection = $this->connection();
        return $connection->fetchRow(
            $connection->select()->from($this->table())->where('attempt_id = ?', $identity)
        ) ?: null;
    }

    /**
     * Claim an identity without replacing its existing owner.
     *
     * @param array $data
     * @return bool
     */
    public function claim(array $data): bool
    {
        $this->connection()->insertOnDuplicate($this->table(), $data, ['attempt_id']);
        return ($this->find($data['attempt_id'])['owner_token'] ?? null) === $data['owner_token'];
    }

    /**
     * Update an attempt with optional ownership and state conditions.
     *
     * @param string $identity
     * @param array $data
     * @param array $conditions
     * @return int
     */
    public function update(string $identity, array $data, array $conditions = []): int
    {
        return $this->connection()->update(
            $this->table(),
            $data,
            ['attempt_id = ?' => $identity] + $conditions
        );
    }

    /**
     * Run a callback while holding an exclusive lock on the attempt.
     *
     * @param string $identity
     * @param callable $callback
     * @return void
     * @throws \Throwable
     */
    public function lock(string $identity, callable $callback): void
    {
        $connection = $this->connection();
        $connection->beginTransaction();
        try {
            $row = $connection->fetchRow(
                $connection->select()->from($this->table())->where('attempt_id = ?', $identity)->forUpdate(true)
            );
            if ($row) {
                $callback($row);
            }
            $connection->commit();
        } catch (\Throwable $exception) {
            $connection->rollBack();
            throw $exception;
        }
    }

    /**
     * Mark a managed run stopped and return an active attempt.
     *
     * @param string $runToken
     * @return array|null
     */
    public function stopRun(string $runToken): ?array
    {
        $connection = $this->connection();
        $connection->update($this->table(), ['owner_stopped' => 1], ['run_token = ?' => $runToken]);
        return $connection->fetchRow(
            $connection->select()->from($this->table())
                ->where('run_token = ?', $runToken)
                ->where('state IN (?)', ['running', 'publishing'])
                ->limit(1)
        ) ?: null;
    }

    /**
     * Get a bounded batch of terminal or stale attempts awaiting notification.
     *
     * @param string $cutoff
     * @return string[]
     */
    public function pendingNotifications(string $cutoff): array
    {
        $connection = $this->connection();
        $terminal = "(state IN ('succeeded', 'failed', 'unknown')"
            . ' AND (notified_state IS NULL OR notified_state <> state))';
        $stale = "(state IN ('running', 'publishing') AND notified_state IS NULL AND "
            . $connection->quoteInto('updated_at < ?', $cutoff) . ')';
        return $connection->fetchCol(
            $connection->select()->from($this->table(), ['attempt_id'])
                ->where($terminal . ' OR ' . $stale)->order('updated_at ASC')->limit(100)
        );
    }

    /**
     * Get a bounded batch of stopped attempts awaiting safe cleanup.
     *
     * @return string[]
     */
    public function pendingCleanup(): array
    {
        $connection = $this->connection();
        return $connection->fetchCol(
            $connection->select()->from($this->table(), ['attempt_id'])
                ->where('owner_stopped = ?', 1)
                ->where('cleanup_state = ?', 'pending')
                ->order('cleanup_checked_at ASC')->limit(100)
        );
    }

    /**
     * Release only the native queue lock captured by this attempt.
     *
     * @param int $lockId
     * @param string $messageCode
     * @return void
     */
    public function releaseMessageLock(int $lockId, string $messageCode): void
    {
        $this->connection()->delete(
            $this->resource->getTableName('queue_lock'),
            ['id = ?' => $lockId, 'message_code = ?' => $messageCode]
        );
    }

    /**
     * Get the connection shared by attempt state and native queue locks.
     *
     * @return AdapterInterface
     */
    private function connection(): AdapterInterface
    {
        return $this->resource->getConnection();
    }

    /**
     * Resolve the export attempt table name.
     *
     * @return string
     */
    private function table(): string
    {
        return $this->resource->getTableName(self::TABLE);
    }
}
