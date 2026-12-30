<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Archive\Test\Unit;

use Magento\Framework\Archive\Tar;
use Magento\Framework\Exception\LocalizedException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Unit test for Tar
 */
class TarTest extends TestCase
{
    /**
     * @var string
     */
    private string $tempDir;

    /**
     * @var Tar
     */
    private Tar $tar;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->tempDir = sys_get_temp_dir() . '/magento_archive_tar_test_' . uniqid();
        mkdir($this->tempDir . '/destination', 0777, true);
        $this->tar = new Tar();
    }

    /**
     * @inheritdoc
     */
    protected function tearDown(): void
    {
        parent::tearDown();

        if (is_dir($this->tempDir)) {
            $this->removeDirectory($this->tempDir);
        }
    }

    /**
     * Members whose name walks above the destination must not be written outside of it
     *
     * @param string $name
     * @param string $type
     * @param string $escapedPath
     * @return void
     */
    #[DataProvider('traversalMemberDataProvider')]
    public function testUnpackRejectsMemberOutsideDestination(
        string $name,
        string $type,
        string $escapedPath
    ): void {
        $archive = $this->tempDir . '/traversal.tar';
        file_put_contents($archive, $this->composeMember($name, 'owned', $type));

        $this->expectException(LocalizedException::class);

        try {
            $this->tar->unpack($archive, $this->tempDir . '/destination/nested/');
        } finally {
            $this->assertFalse(
                file_exists($this->tempDir . '/' . $escapedPath),
                $escapedPath . ' was written outside of the extraction directory'
            );
        }
    }

    /**
     * @return array
     */
    public static function traversalMemberDataProvider(): array
    {
        return [
            'file' => ['../../escaped.txt', '0', 'escaped.txt'],
            'directory' => ['../../escaped/inner/', '5', 'escaped'],
        ];
    }

    /**
     * Members that stay inside the destination are still unpacked
     *
     * @return void
     */
    public function testUnpackWritesMemberInsideDestination(): void
    {
        $archive = $this->tempDir . '/plain.tar';
        file_put_contents($archive, $this->composeMember('/app/etc/note.txt', 'kept'));

        $destination = $this->tempDir . '/destination/';
        $this->tar->unpack($archive, $destination);

        $this->assertStringEqualsFile($destination . 'app/etc/note.txt', 'kept');
    }

    /**
     * Build a single tarball member, header and padded body
     *
     * @param string $name
     * @param string $body
     * @param string $type
     * @return string
     */
    private function composeMember(string $name, string $body, string $type = '0'): string
    {
        $size = $type === '5' ? 0 : strlen($body);
        $header = str_pad($name, 100, "\0")
            . str_pad(sprintf('%07o', 0644), 8, "\0")
            . str_pad(sprintf('%07o', 0), 8, "\0")
            . str_pad(sprintf('%07o', 0), 8, "\0")
            . str_pad(sprintf('%011o', $size), 12, "\0")
            . str_pad(sprintf('%011o', time()), 12, "\0")
            . str_repeat(' ', 8)
            . $type
            . str_pad('', 100, "\0")
            . 'ustar  ';
        $header = str_pad($header, Tar::TAR_BLOCK_SIZE, "\0");

        $checksum = 0;
        for ($i = 0; $i < Tar::TAR_BLOCK_SIZE; $i++) {
            $checksum += ord($header[$i]);
        }
        $header = substr_replace($header, sprintf('%07o', $checksum) . "\0", 148, 8);

        $padded = $size === 0 ? '' : str_pad($body, Tar::TAR_BLOCK_SIZE, "\0");

        return $header . $padded . str_repeat("\0", Tar::TAR_BLOCK_SIZE * 2);
    }

    /**
     * Recursively remove a directory
     *
     * @param string $directory
     * @return void
     */
    private function removeDirectory(string $directory): void
    {
        foreach (array_diff(scandir($directory), ['.', '..']) as $entry) {
            $path = $directory . '/' . $entry;
            is_dir($path) ? $this->removeDirectory($path) : unlink($path);
        }
        rmdir($directory);
    }
}
