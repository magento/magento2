<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Cms\Test\Unit\Model\Block;

use Magento\Cms\Model\Block;
use Magento\Cms\Model\Block\DataProvider;
use Magento\Cms\Model\ResourceModel\Block\Collection;
use Magento\Cms\Model\ResourceModel\Block\CollectionFactory;
use Magento\Framework\App\ErrorHandler;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Ui\DataProvider\Modifier\PoolInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class DataProviderTest extends TestCase
{
    /**
     * @var DataProvider
     */
    private $model;

    /**
     * @var MockObject
     */
    private $collectionFactoryMock;

    /**
     * @var MockObject
     */
    private $collectionMock;

    /**
     * @var MockObject
     */
    private $dataPersistorMock;

    protected function setUp(): void
    {
        $this->collectionFactoryMock = $this->createPartialMock(
            CollectionFactory::class,
            ['create']
        );
        $this->collectionMock = $this->createMock(Collection::class);
        $this->collectionFactoryMock->expects($this->once())->method('create')->willReturn($this->collectionMock);
        $this->dataPersistorMock = $this->createMock(DataPersistorInterface::class);
        $poolMock = $this->createStub(PoolInterface::class);

        $this->model = new DataProvider(
            'Name',
            'Primary',
            'Request',
            $this->collectionFactoryMock,
            $this->dataPersistorMock,
            [],
            [],
            $poolMock
        );
    }

    public function testGetData(): void
    {
        $blockId = 42;
        $blockData = ['title' => 'CMS Block'];

        $blockMock = $this->createMock(Block::class);
        $this->collectionMock->expects($this->once())->method('getItems')->willReturn([$blockMock]);

        $blockMock->expects($this->atLeastOnce())->method('getId')->willReturn($blockId);
        $blockMock->expects($this->once())->method('getData')->willReturn($blockData);
        $this->dataPersistorMock->expects($this->once())->method('get')->with('cms_block')->willReturn(null);

        $this->assertEquals([$blockId => $blockData], $this->model->getData());
        // Load from object-cache the second time
        $this->assertEquals([$blockId => $blockData], $this->model->getData());
    }

    public function testGetDataIfBlockPersisted(): void
    {
        $blockId = 42;
        $blockData = ['title' => 'CMS Block'];
        $this->collectionMock->expects($this->once())->method('getItems')->willReturn([]);

        $persistedData = ['key' => 'value'];
        $this->dataPersistorMock->expects($this->once())
            ->method('get')
            ->with('cms_block')
            ->willReturn($persistedData);
        $this->dataPersistorMock->expects($this->once())
            ->method('clear')
            ->with('cms_block');

        $newBlockMock = $this->createMock(Block::class);
        $newBlockMock->expects($this->atLeastOnce())->method('setData')->with($persistedData)->willReturnSelf();
        $newBlockMock->expects($this->atLeastOnce())->method('getId')->willReturn($blockId);
        $newBlockMock->expects($this->once())->method('getData')->willReturn($blockData);
        $this->collectionMock->expects($this->once())->method('getNewEmptyItem')->willReturn($newBlockMock);

        $this->assertEquals([$blockId => $blockData], $this->model->getData());
        // Load from object-cache the second time
        $this->assertEquals([$blockId => $blockData], $this->model->getData());
    }

    public function testGetDataRestoresPersistedBlockWithoutId(): void
    {
        $blockData = ['title' => 'CMS Block'];
        $block = $this->createMock(Block::class);
        $block->expects($this->once())->method('setData')->with($blockData)->willReturnSelf();
        $block->method('getId')->willReturn(null);
        $block->method('getData')->willReturn($blockData);
        $this->collectionMock->method('getItems')->willReturn([]);
        $this->collectionMock->expects($this->once())->method('getNewEmptyItem')->willReturn($block);
        $this->dataPersistorMock->method('get')->with('cms_block')->willReturn($blockData);
        $this->dataPersistorMock->expects($this->once())->method('clear')->with('cms_block');

        $previousErrorReporting = error_reporting(error_reporting() | E_DEPRECATED);
        set_error_handler([new ErrorHandler(), 'handler'], E_DEPRECATED);
        try {
            $result = $this->model->getData();
        } finally {
            restore_error_handler();
            error_reporting($previousErrorReporting);
        }

        $this->assertSame(['' => $blockData], $result);
    }
}
