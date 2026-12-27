<?php declare(strict_types=1);
/**
 * Copyright 2020 Adobe
 * All Rights Reserved.
 */
namespace Magento\Framework\Filesystem\Test\Unit\Directory;

use Magento\Framework\Exception\ValidatorException;
use Magento\Framework\Filesystem\Directory\PathValidator;
use Magento\Framework\Filesystem\Driver\File;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class PathValidatorTest extends TestCase
{
    /**
     * \Magento\Framework\Filesystem\Driver
     *
     * @var MockObject
     */
    protected $driver;

    /**
     * @var PathValidator
     */
    protected $pathValidator;

    /**
     * Set up
     */
    protected function setUp(): void
    {
        $this->driver = $this->createMock(File::class);
        $this->pathValidator = new PathValidator(
            $this->driver
        );
    }

    /**
     * Tear down
     */
    protected function tearDown(): void
    {
        $this->pathValidator = null;
    }

    /**
     * @param string $directoryPath
     * @param string $path
     * @param string $scheme
     * @param bool $absolutePath
     * @param string $prefix     */
    #[DataProvider('validateDataProvider')]
    public function testValidate($directoryPath, $path, $scheme, $absolutePath, $prefix)
    {
        $this->driver->expects($this->exactly(2))
            ->method('getRealPathSafety')
            ->willReturnMap(
                [
                    [$directoryPath, rtrim($directoryPath, DIRECTORY_SEPARATOR)],
                    [null, $prefix . $directoryPath . ltrim($path, DIRECTORY_SEPARATOR)],
                ]
            );

        $this->assertNull(
            $this->pathValidator->validate($directoryPath, $path, $scheme, $absolutePath)
        );
    }

    /**
     * @return array
     */
    public static function validateDataProvider()
    {
        return [
            ['/directory/path/', '/directory/path/', '/', false, '/://'],
            ['/directory/path/', '/var/.regenerate', null, false, ''],
            ['/directory/path/', '/var/image - 1.jpg', null, false, ''],
        ];
    }

    /**
     * Ensures paths matching a sibling directory with the same prefix are rejected.
     *
     * @param string $directoryPath
     * @param string $path
     * @param string $resolvedPath
     * @param bool $absolutePath
     * @return void
     */
    #[DataProvider('siblingPrefixDataProvider')]
    public function testValidateThrowsExceptionOnSiblingDirectoryPrefix(
        string $directoryPath,
        string $path,
        string $resolvedPath,
        bool $absolutePath
    ): void {
        $this->driver->expects($this->exactly(2))
            ->method('getRealPathSafety')
            ->willReturnMap(
                [
                    [$directoryPath, rtrim($directoryPath, DIRECTORY_SEPARATOR)],
                    [
                        $absolutePath ? $path : null,
                        $resolvedPath,
                    ],
                ]
            );

        $this->expectException(ValidatorException::class);
        $this->pathValidator->validate($directoryPath, $path, null, $absolutePath);
    }

    /**
     * @return array
     */
    public static function siblingPrefixDataProvider(): array
    {
        return [
            [
                '/directory/path/',
                '../path_sibling/file.txt',
                '/directory/path_sibling/file.txt',
                false,
            ],
            [
                '/directory/path/',
                '/directory/path_sibling/file.txt',
                '/directory/path_sibling/file.txt',
                true,
            ],
        ];
    }
}
