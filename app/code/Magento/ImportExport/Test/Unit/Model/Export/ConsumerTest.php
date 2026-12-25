<?php
/**
 * Copyright 2022 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\ImportExport\Test\Unit\Model\Export;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Escaper;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\Filesystem\Io\File;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\Notification\NotifierInterface;
use Magento\ImportExport\Api\Data\LocalizedExportInfoInterface;
use Magento\ImportExport\Api\ExportManagementInterface;
use Magento\ImportExport\Model\Export\Attempt;
use Magento\ImportExport\Model\Export\Consumer;
use Magento\ImportExport\Model\Export\ConfigInterface;
use Magento\ImportExport\Model\Export\FileInfo;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class ConsumerTest extends TestCase
{
    /**
     * @var MockObject|LoggerInterface
     */
    private $loggerMock;

    /**
     * @var ExportManagementInterface|MockObject
     */
    private $exportManagementMock;

    /**
     * @var Filesystem|MockObject
     */
    private $filesystemMock;

    /**
     * @var NotifierInterface|MockObject
     */
    private $notifierMock;

    /**
     * @var Consumer
     */
    private $consumer;

    protected function setUp(): void
    {
        $this->loggerMock = $this->createMock(LoggerInterface::class);
        $this->exportManagementMock = $this->createMock(ExportManagementInterface::class);
        $this->filesystemMock = $this->createMock(Filesystem::class);
        $this->notifierMock = $this->createMock(NotifierInterface::class);
        $attemptMock = $this->createConfiguredMock(Attempt::class, ['start' => false, 'temporaryPath' => null]);
        $this->consumer = new Consumer(
            $this->loggerMock,
            $this->exportManagementMock,
            $this->filesystemMock,
            $this->notifierMock,
            new FileInfo(
                $this->createConfiguredMock(ConfigInterface::class, ['getFileFormats' => ['csv' => []]]),
                $this->createConfiguredMock(File::class, ['getPathInfo' => ['extension' => 'csv']]),
                $attemptMock
            ),
            $attemptMock,
            new Escaper()
        );
    }

    public function testProcess()
    {
        $exportInfoMock = $this->createMock(LocalizedExportInfoInterface::class);
        $exportInfoMock->expects($this->atLeastOnce())
            ->method('getFileName')
            ->willReturn('file_name.csv');

        $data = '1,2,3';
        $this->exportManagementMock->expects($this->once())
            ->method('export')
            ->with($exportInfoMock)
            ->willReturn($data);

        $directoryMock = $this->createMock(WriteInterface::class);
        $this->filesystemMock->expects($this->once())
            ->method('getDirectoryWrite')
            ->with(DirectoryList::VAR_IMPORT_EXPORT)
            ->willReturn($directoryMock);
        $directoryMock->expects($this->once())
            ->method('writeFile')
            ->with('export/file_name.csv', $data)
            ->willReturn(5);

        $this->notifierMock->expects($this->once())
            ->method('addNotice')
            ->with(
                __('Your export file is ready'),
                __('The export file "%1" is ready on the Export page.', 'file_name.csv')
            )
            ->willReturn($this->notifierMock);

        $this->consumer->process($exportInfoMock);
    }

    public function testProcessPublishesTemporaryFileForQueueFlow(): void
    {
        $exportInfoMock = $this->createMock(LocalizedExportInfoInterface::class);
        $exportInfoMock->expects($this->atLeastOnce())
            ->method('getFileName')
            ->willReturn('file_name.csv');

        $this->exportManagementMock->expects($this->once())
            ->method('export')
            ->with($exportInfoMock)
            ->willReturn('__RESULT_WRITTEN_TO_FILE__');

        $directoryMock = $this->createMock(WriteInterface::class);
        $this->filesystemMock->expects($this->once())
            ->method('getDirectoryWrite')
            ->with(DirectoryList::VAR_IMPORT_EXPORT)
            ->willReturn($directoryMock);
        $directoryMock->expects($this->once())
            ->method('isFile')
            ->with('export/file_name.csv.tmp')
            ->willReturn(true);
        $directoryMock->expects($this->once())
            ->method('renameFile')
            ->with('export/file_name.csv.tmp', 'export/file_name.csv')
            ->willReturn(true);

        $this->notifierMock->expects($this->once())
            ->method('addNotice')
            ->with(
                __('Your export file is ready'),
                __('The export file "%1" is ready on the Export page.', 'file_name.csv')
            )
            ->willReturn($this->notifierMock);

        $this->consumer->process($exportInfoMock);
    }
}
