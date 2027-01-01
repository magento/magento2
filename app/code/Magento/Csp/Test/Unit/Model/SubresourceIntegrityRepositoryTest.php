<?php
/**
 * Copyright 2024 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Csp\Test\Unit\Model;

use Magento\Csp\Model\SubresourceIntegrity;
use Magento\Csp\Model\SubresourceIntegrity\HashListStorageInterface;
use Magento\Csp\Model\SubresourceIntegrity\StorageInterface;
use Magento\Csp\Model\SubresourceIntegrityFactory;
use Magento\Csp\Model\SubresourceIntegrityRepository;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Serialize\SerializerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Unit Test for Class @see Magento\Csp\Model\SubresourceIntegrityRepository
 *
 */
class SubresourceIntegrityRepositoryTest extends TestCase
{
    /**
     * @var string
     */
    private string $context = "test";

    /**
     * @var MockObject
     */
    private MockObject $cacheMock;

    /**
     * @var MockObject
     */
    private MockObject $serializerMock;

    /**
     * @var MockObject
     */
    private MockObject $storage;

    /**
     * @var MockObject
     */
    private MockObject $integrityFactoryMock;

    /**
     * @var MockObject
     */
    private MockObject $loggerMock;

    /**
     * @var SubresourceIntegrityRepository|null
     */
    private ?SubresourceIntegrityRepository $subresourceIntegrityRepository = null;

    /**
     * Initialize dependencies
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->cacheMock = $this->createMock(CacheInterface::class);
        $this->serializerMock = $this->createMock(SerializerInterface::class);
        $this->integrityFactoryMock = $this->createMock(SubresourceIntegrityFactory::class);
        $this->storage = $this->createMock(StorageInterface::class);
        $this->loggerMock = $this->createMock(LoggerInterface::class);

        $this->subresourceIntegrityRepository = new SubresourceIntegrityRepository(
            $this->cacheMock,
            $this->serializerMock,
            $this->integrityFactoryMock,
            $this->context,
            $this->storage,
            $this->loggerMock
        );
    }

    /**
     * Test save repository
     *
     * @return void
     */
    public function testSave(): void
    {
        $data = new SubresourceIntegrity(
            [
                'hash' => 'testhash',
                'path' => 'js/jquery.js'
            ]
        );

        $expected[$data->getPath()] = $data->getHash();
        $serialized = json_encode($expected);

        $this->storage->expects($this->once())
            ->method('load')
            ->with($this->context)
            ->willReturn(null);

        $this->serializerMock->expects($this->never())
            ->method('unserialize');

        $this->serializerMock->expects($this->once())
            ->method('serialize')
            ->with($expected)
            ->willReturn($serialized);

        $this->storage->expects($this->once())
            ->method('save')
            ->with($serialized, $this->context)
            ->willReturn(true);

        $this->assertTrue(
            $this->subresourceIntegrityRepository->save($data)
        );
    }

    /**
     * Test that cache saves in bunch
     *
     * @return void
     */
    public function testSaveBunch(): void
    {
        $bunch = [
            new SubresourceIntegrity(
                [
                    'hash' => 'testhash',
                    'path' => 'js/jquery.js'
                ]
            ),
            new SubresourceIntegrity(
                [
                    'hash' => 'testhash2',
                    'path' => 'js/test.js'
                ]
            )
        ];

        $expected = [];

        foreach ($bunch as $integrity) {
            $expected[$integrity->getPath()] = $integrity->getHash();
        }

        $serializedBunch = json_encode($expected);

        $this->storage->expects($this->once())
            ->method('load')
            ->with($this->context)
            ->willReturn(null);

        $this->serializerMock->expects($this->never())
            ->method('unserialize');

        $this->serializerMock->expects($this->once())
            ->method('serialize')
            ->with($expected)
            ->willReturn($serializedBunch);

        $this->storage->expects($this->once())
            ->method('save')
            ->with($serializedBunch, $this->context)
            ->willReturn(true);

        $this->assertTrue(
            $this->subresourceIntegrityRepository->saveBunch($bunch)
        );
    }

    /**
     * Test storage with a list of hashes
     */
    public function testHashListStorage(): void
    {
        $storage = $this->createMock(HashListStorageInterface::class);
        $storage->expects($this->once())
            ->method('loadHashes')
            ->with($this->context)
            ->willReturn(['a.js' => 'sha256-a']);
        $storage->expects($this->never())->method('load');
        $this->serializerMock->expects($this->never())->method('unserialize');

        $repository = new SubresourceIntegrityRepository(
            $this->cacheMock,
            $this->serializerMock,
            $this->integrityFactoryMock,
            $this->context,
            $storage,
            $this->loggerMock
        );

        $this->assertSame('sha256-a', $repository->getByPath('a.js')->getHash());
        $this->assertCount(1, $repository->getAll());
    }

    /**
     * Test storage with serialized hashes
     */
    public function testSerializedStorage(): void
    {
        $this->storage->expects($this->once())->method('load')->willReturn('serialized');
        $this->serializerMock->expects($this->once())
            ->method('unserialize')
            ->with('serialized')
            ->willReturn(['a.js' => 'sha256-a']);

        $this->assertSame('sha256-a', $this->subresourceIntegrityRepository->getByPath('a.js')->getHash());
    }
}
