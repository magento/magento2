<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Catalog\Test\Unit\Model\Product\Gallery;

use Magento\Catalog\Api\ProductAttributeRepositoryInterface;
use Magento\Catalog\Model\Product\Gallery\CreateHandler;
use Magento\Catalog\Model\Product\Gallery\DeleteValidator;
use Magento\Catalog\Model\Product\Media\Config;
use Magento\Catalog\Model\ResourceModel\Product\Gallery;
use Magento\Catalog\Model\ResourceModel\Product\MediaGalleryValue;
use Magento\Eav\Model\Config as EavConfig;
use Magento\Eav\Model\ResourceModel\AttributeValue;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\EntityManager\EntityMetadataInterface;
use Magento\Framework\Filesystem\Directory\ReadInterface;
use Magento\Framework\Filesystem\Directory\TargetDirectory;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\EntityManager\MetadataPool;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\WriteInterface;
use Magento\Framework\Filesystem\DriverInterface;
use Magento\Framework\Json\Helper\Data;
use Magento\MediaStorage\Helper\File\Storage\Database;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Magento\Catalog\Model\Product\Gallery\CreateHandler
 */
class CreateHandlerTest extends TestCase
{
    private const FILE = '/s/c/scooter.jpg';
    private const TMP_PATH = 'tmp/catalog/product/s/c/scooter.jpg';
    private const MEDIA_PATH = 'catalog/product/s/c/scooter.jpg';

    /**
     * @var WriteInterface|MockObject
     */
    private $mediaDirectory;

    /**
     * @var CreateHandler
     */
    private $createHandler;

    /**
     * @var ObjectManagerInterface|null
     */
    private $objectManagerBackup;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $metadataPool = $this->createMock(MetadataPool::class);
        $metadataPool->method('getMetadata')->willReturn($this->createMock(EntityMetadataInterface::class));

        $mediaConfig = $this->createMock(Config::class);
        $mediaConfig->method('getTmpMediaPath')->willReturnCallback(
            static fn (string $file): string => 'tmp/catalog/product/' . ltrim(str_replace('\\', '/', $file), '/')
        );
        $mediaConfig->method('getMediaPath')->willReturnCallback(
            static fn (string $file): string => 'catalog/product/' . ltrim(str_replace('\\', '/', $file), '/')
        );

        $driver = $this->createMock(DriverInterface::class);
        $driver->method('getRealPathSafety')->willReturnCallback(
            static fn (string $path): string => preg_replace('#[\\\\/]+#', '/', $path)
        );
        $this->mediaDirectory = $this->createMock(WriteInterface::class);
        $this->mediaDirectory->method('getDriver')->willReturn($driver);
        $this->mediaDirectory->method('getAbsolutePath')->willReturnCallback(
            static fn (string $path): string => '/media/' . $path
        );

        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->method('getDirectoryWrite')->willReturn($this->mediaDirectory);

        $fileStorageDb = $this->createMock(Database::class);
        $fileStorageDb->method('checkDbUsage')->willReturn(false);

        $this->createHandler = new CreateHandler(
            $metadataPool,
            $this->createMock(ProductAttributeRepositoryInterface::class),
            $this->createMock(Gallery::class),
            $this->createMock(Data::class),
            $mediaConfig,
            $filesystem,
            $fileStorageDb,
            $this->createMock(StoreManagerInterface::class),
            $this->createMock(DeleteValidator::class),
            $this->createMock(MediaGalleryValue::class),
            $this->createMock(AttributeValue::class),
            $this->createMock(EavConfig::class)
        );
    }

    /**
     * @inheritdoc
     */
    protected function tearDown(): void
    {
        if ($this->objectManagerBackup !== null) {
            ObjectManager::setInstance($this->objectManagerBackup);
        }
    }

    /**
     * Mock the object manager used by the uploader to look up existing file names.
     *
     * @param string[] $existingAbsolutePaths
     * @return void
     */
    private function mockExistingFiles(array $existingAbsolutePaths): void
    {
        $directoryRead = $this->createMock(ReadInterface::class);
        $directoryRead->method('isExist')->willReturnCallback(
            static fn (string $path): bool => in_array($path, $existingAbsolutePaths, true)
        );
        $filesystem = $this->createMock(Filesystem::class);
        $filesystem->method('getDirectoryRead')->willReturn($directoryRead);
        $targetDirectory = $this->createMock(TargetDirectory::class);
        $targetDirectory->method('getDirectoryRead')->willReturn($directoryRead);

        $objectManager = $this->createMock(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturnMap(
            [[Filesystem::class, $filesystem], [TargetDirectory::class, $targetDirectory]]
        );
        try {
            $this->objectManagerBackup = ObjectManager::getInstance();
        } catch (\RuntimeException $e) {
            $this->objectManagerBackup = null;
        }
        ObjectManager::setInstance($objectManager);
    }

    /**
     * An uploaded image identical to the stored one with the same name reuses the stored file.
     *
     * @return void
     */
    public function testMoveImageFromTmpReusesIdenticalExistingImage(): void
    {
        $this->mockFiles('same-content', 'same-content');

        $this->mediaDirectory->expects($this->never())->method('renameFile');
        $this->mediaDirectory->expects($this->once())->method('delete')->with(self::TMP_PATH);

        $this->assertSame(self::FILE, $this->moveImageFromTmp(self::FILE . '.tmp'));
    }

    /**
     * An uploaded image that differs from the stored one with the same name is stored under a new name.
     *
     * @return void
     */
    public function testMoveImageFromTmpKeepsDifferentImageSeparate(): void
    {
        $this->mockFiles('new-content', 'old-content');
        $this->mockExistingFiles(['/media/' . self::MEDIA_PATH]);

        $this->mediaDirectory->expects($this->never())->method('delete');
        $this->mediaDirectory->expects($this->once())
            ->method('renameFile')
            ->with(self::TMP_PATH, 'catalog/product/s/c/scooter_1.jpg');

        $this->assertSame('/s/c/scooter_1.jpg', $this->moveImageFromTmp(self::FILE . '.tmp'));
    }

    /**
     * An uploaded image without a stored counterpart is moved from the tmp directory as before.
     *
     * @return void
     */
    public function testMoveImageFromTmpMovesNewImage(): void
    {
        $this->mediaDirectory->method('isFile')->willReturnMap(
            [[self::TMP_PATH, true], [self::MEDIA_PATH, false]]
        );
        $this->mockExistingFiles([]);

        $this->mediaDirectory->expects($this->never())->method('readFile');
        $this->mediaDirectory->expects($this->once())
            ->method('renameFile')
            ->with(self::TMP_PATH, self::MEDIA_PATH);

        $this->assertSame(self::FILE, $this->moveImageFromTmp(self::FILE . '.tmp'));
    }

    /**
     * Mock the tmp and the stored image with the given content.
     *
     * @param string $tmpContent
     * @param string $existingContent
     * @return void
     */
    private function mockFiles(string $tmpContent, string $existingContent): void
    {
        $this->mediaDirectory->method('isFile')->willReturn(true);
        $this->mediaDirectory->method('stat')->willReturnMap(
            [
                [self::TMP_PATH, ['size' => strlen($tmpContent)]],
                [self::MEDIA_PATH, ['size' => strlen($existingContent)]],
            ]
        );
        $this->mediaDirectory->method('readFile')->willReturnMap(
            [
                [self::TMP_PATH, null, null, $tmpContent],
                [self::MEDIA_PATH, null, null, $existingContent],
            ]
        );
    }

    /**
     * Call the protected moveImageFromTmp() method.
     *
     * @param string $file
     * @return string
     */
    private function moveImageFromTmp(string $file): string
    {
        $method = new \ReflectionMethod(CreateHandler::class, 'moveImageFromTmp');

        return $method->invoke($this->createHandler, $file);
    }
}
