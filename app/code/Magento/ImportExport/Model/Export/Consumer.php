<?php
/**
 * Copyright 2019 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\ImportExport\Model\Export;

use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Escaper;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\App\ObjectManager;
use Magento\ImportExport\Api\Data\LocalizedExportInfoInterface;
use Magento\ImportExport\Api\ExportManagementInterface;
use Magento\Framework\Notification\NotifierInterface;

/**
 * Consumer for export message.
 *
 * Keep the existing constructor contract while coordinating tracked and legacy exports.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class Consumer
{
    /**
     * Internal marker returned by export model for queue flow direct-to-file writes.
     */
    private const RESULT_WRITTEN_TO_FILE = '__RESULT_WRITTEN_TO_FILE__';

    /**
     * @var NotifierInterface
     */
    private $notifier;

    /**
     * @var \Psr\Log\LoggerInterface
     */
    private $logger;

    /**
     * @var ExportManagementInterface
     */
    private $exportManager;

    /**
     * @var Filesystem
     */
    private $filesystem;

    /**
     * @var FileInfo
     */
    private $fileInfo;

    /**
     * @var Attempt
     */
    private Attempt $attempt;

    /**
     * @var Escaper
     */
    private Escaper $escaper;

    /**
     * Consumer constructor.
     * @param \Psr\Log\LoggerInterface $logger
     * @param ExportManagementInterface $exportManager
     * @param Filesystem $filesystem
     * @param NotifierInterface $notifier
     * @param FileInfo|null $fileInfo
     * @param Attempt|null $attempt
     * @param Escaper|null $escaper
     */
    public function __construct(
        \Psr\Log\LoggerInterface $logger,
        ExportManagementInterface $exportManager,
        Filesystem $filesystem,
        NotifierInterface $notifier,
        ?FileInfo $fileInfo = null,
        ?Attempt $attempt = null,
        ?Escaper $escaper = null
    ) {
        $this->logger = $logger;
        $this->exportManager = $exportManager;
        $this->filesystem = $filesystem;
        $this->notifier = $notifier;
        $this->fileInfo = $fileInfo ?? ObjectManager::getInstance()->get(FileInfo::class);
        $this->attempt = $attempt ?? ObjectManager::getInstance()->get(Attempt::class);
        $this->escaper = $escaper ?? ObjectManager::getInstance()->get(Escaper::class);
    }

    /**
     * Consumer logic.
     *
     * @param LocalizedExportInfoInterface $exportInfo
     * @return void
     */
    public function process(LocalizedExportInfoInterface $exportInfo)
    {
        $tracked = $this->attempt->start($exportInfo);
        $fileName = '';
        try {
            $fileName = $exportInfo->getFileName();
            $data = $this->exportManager->export($exportInfo);
            $directory = $this->filesystem->getDirectoryWrite(DirectoryList::VAR_IMPORT_EXPORT);
            if ($data !== self::RESULT_WRITTEN_TO_FILE) {
                if ($tracked) {
                    $directory->writeFile($this->fileInfo->getInProgressFilePath($fileName), $data);
                    $this->publishFile($directory, $fileName);
                } else {
                    $directory->writeFile('export/' . $fileName, $data);
                }
            } else {
                $this->publishFile($directory, $fileName);
            }

            if ($tracked) {
                $this->attempt->succeeded();
            } else {
                $this->notifier->addNotice(
                    __('Your export file is ready'),
                    __(
                        'The export file "%1" is ready on the Export page.',
                        $this->escaper->escapeHtml($fileName)
                    )
                );
            }
        } catch (LocalizedException | FileSystemException $exception) {
            if ($tracked) {
                $this->attempt->failed();
            } else {
                $this->notifier->addCritical(
                    __('Error during export process occurred'),
                    __(
                        'The export "%1" did not complete. Start a new export. '
                        . 'If the problem continues, ask your system administrator to check the logs.',
                        $this->escaper->escapeHtml($fileName)
                    )
                );
            }
            $this->logger->critical('Something went wrong while export process. ' . $exception->getMessage());
        } catch (\Throwable $exception) {
            if ($tracked) {
                $this->attempt->failed();
            }
            throw $exception;
        } finally {
            $this->attempt->clear();
        }
    }

    /**
     * Publish temporary export file to its final location.
     *
     * @param WriteInterface $directory
     * @param string $fileName
     * @return void
     * @throws FileSystemException
     * @throws LocalizedException
     */
    private function publishFile(WriteInterface $directory, string $fileName): void
    {
        $inProgressFilePath = $this->fileInfo->getInProgressFilePath($fileName);
        $targetFilePath = 'export/' . $fileName;
        if (!$directory->isFile($inProgressFilePath)) {
            throw new LocalizedException(__('Export file was not created.'));
        }

        $this->attempt->publishing();
        $directory->renameFile($inProgressFilePath, $targetFilePath);
    }
}
