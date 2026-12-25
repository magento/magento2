<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\ImportExport\Test\Unit\Model\Export;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Escaper;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\Filesystem\Driver\File;
use Magento\Framework\Notification\NotifierInterface;
use Magento\ImportExport\Api\Data\LocalizedExportInfoInterface;
use Magento\ImportExport\Model\Export\Attempt;
use Magento\ImportExport\Model\ResourceModel\Export\Attempt as AttemptResource;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class AttemptTest extends TestCase
{
    public function testFailedAttemptRemovesOwnedStagingOutput(): void
    {
        $identity = hash('sha256', 'attempt');
        $fileName = 'catalog_product_20260601_120000.csv';
        $row = [];

        $resource = $this->createMock(AttemptResource::class);
        $resource->expects(self::once())->method('claim')->willReturnCallback(
            static function (array $data) use (&$row): bool {
                $row = $data + ['owner_stopped' => 0, 'cleanup_state' => 'pending', 'notified_state' => null];
                return true;
            }
        );
        $resource->expects(self::exactly(2))->method('lock')->willReturnCallback(
            static function (string $attemptId, callable $callback) use ($identity, &$row): void {
                self::assertSame($identity, $attemptId);
                $callback($row);
            }
        );
        $resource->expects(self::exactly(3))->method('update')->willReturnCallback(
            static function (string $attemptId, array $data) use ($identity, &$row): int {
                self::assertSame($identity, $attemptId);
                $row = array_replace($row, $data);
                return 1;
            }
        );

        $directory = $this->createMock(WriteInterface::class);
        $directory->method('getDriver')->willReturn(new File());
        $directory->expects(self::once())->method('isFile')->willReturn(true);
        $directory->expects(self::once())->method('delete')->with(
            $this->callback(static fn (string $path): bool => str_starts_with($path, 'export/'))
        );
        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->expects(self::once())->method('getDirectoryWrite')
            ->with(DirectoryList::VAR_IMPORT_EXPORT)->willReturn($directory);

        $notifier = $this->createMock(NotifierInterface::class);
        $notifier->expects(self::once())->method('addCritical');
        $attempt = new Attempt(
            $resource,
            $filesystem,
            $notifier,
            $this->createMock(LoggerInterface::class),
            new Escaper()
        );
        $exportInfo = $this->createConfiguredMock(LocalizedExportInfoInterface::class, [
            'getFileName' => $fileName,
            'getEntity' => 'catalog_product',
        ]);
        $attempt->capture($identity, 'message-1', 1, 'message-code');

        self::assertTrue($attempt->start($exportInfo));
        $attempt->failed();

        self::assertSame('failed', $row['state']);
        self::assertSame('complete', $row['cleanup_state']);
    }
}
