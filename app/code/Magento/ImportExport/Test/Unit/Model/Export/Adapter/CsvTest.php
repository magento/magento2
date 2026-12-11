<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\ImportExport\Test\Unit\Model\Export\Adapter;

use Magento\Framework\Filesystem;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\Filesystem\File\Write;
use Magento\ImportExport\Model\Export\Adapter\Csv;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CsvTest extends TestCase
{
    public function testOrdinaryCompletionReturnsContents(): void
    {
        $directory = $this->createMock(WriteInterface::class);
        $file = $this->createMock(Write::class);
        $file->expects(self::once())->method('flush');
        $file->expects(self::once())->method('close');
        $directory->expects(self::once())->method('readFile')
            ->with('export/probe.csv.tmp')
            ->willReturn("sku\nprobe\n");
        $directory->expects(self::never())->method('stat');

        self::assertSame("sku\nprobe\n", $this->createWriter($directory, $file)->getContents());
    }

    #[DataProvider('fileCompletionDataProvider')]
    public function testFileCompletionDoesNotReadContents(int $size, string $expected): void
    {
        $directory = $this->createMock(WriteInterface::class);
        $file = $this->createMock(Write::class);
        $file->expects(self::once())->method('flush');
        $file->expects(self::once())->method('close');
        $directory->expects(self::never())->method('readFile');
        $directory->expects(self::once())->method('stat')
            ->with('export/probe.csv.tmp')
            ->willReturn(['size' => $size]);
        $writer = $this->createWriter($directory, $file, true);

        self::assertSame($expected, $writer->getContents());
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function fileCompletionDataProvider(): array
    {
        return [
            'empty' => [0, ''],
            'nonempty' => [10, '__RESULT_WRITTEN_TO_FILE__'],
            'larger than PHP memory' => [3221225472, '__RESULT_WRITTEN_TO_FILE__']
        ];
    }

    public function testTemporaryFileIsDeletedAfterContentsAreRead(): void
    {
        $directory = $this->createMock(WriteInterface::class);
        $file = $this->createMock(Write::class);
        $directory->expects(self::once())->method('readFile')
            ->with('importexport_probe')
            ->willReturn("sku\nprobe\n");
        $directory->expects(self::once())->method('delete')->with('importexport_probe');
        $writer = $this->createWriter($directory, $file, false, 'importexport_probe');

        self::assertSame("sku\nprobe\n", $writer->getContents());
        unset($writer);
    }

    public function testTemporaryFileIsDeletedOnceAfterExplicitDestruct(): void
    {
        $directory = $this->createMock(WriteInterface::class);
        $file = $this->createMock(Write::class);
        $directory->expects(self::once())->method('delete')->with('importexport_probe');
        $writer = $this->createWriter($directory, $file, false, 'importexport_probe');

        $writer->destruct();
        unset($writer);
    }

    public function testExportFileIsKeptAfterContentsAreRead(): void
    {
        $directory = $this->createMock(WriteInterface::class);
        $file = $this->createMock(Write::class);
        $directory->expects(self::once())->method('readFile')->willReturn("sku\nprobe\n");
        $directory->expects(self::never())->method('delete');
        $writer = $this->createWriter($directory, $file);

        self::assertSame("sku\nprobe\n", $writer->getContents());
        unset($writer);
    }

    private function createWriter(
        WriteInterface $directory,
        Write $file,
        bool $fileExport = false,
        string $destination = 'export/probe.csv.tmp'
    ): Csv {
        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->method('getDirectoryWrite')->willReturn($directory);
        $directory->method('isWritable')->willReturn(true);
        $directory->method('openFile')->with($destination, 'w')->willReturn($file);

        return new Csv($filesystem, $destination, DirectoryList::VAR_IMPORT_EXPORT, $fileExport);
    }
}
