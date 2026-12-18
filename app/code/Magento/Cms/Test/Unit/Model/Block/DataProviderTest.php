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
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Ui\DataProvider\Modifier\PoolInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit test for the CMS block admin form data provider.
 */
class DataProviderTest extends TestCase
{
    /**
     * @var CollectionFactory|MockObject
     */
    private $collectionFactory;

    /**
     * @var Collection|MockObject
     */
    private $collection;

    /**
     * @var DataPersistorInterface|MockObject
     */
    private $dataPersistor;

    /**
     * @var PoolInterface|MockObject
     */
    private $pool;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->collection = $this->createMock(Collection::class);
        $this->collectionFactory = $this->createMock(CollectionFactory::class);
        $this->collectionFactory->method('create')->willReturn($this->collection);
        $this->dataPersistor = $this->createMock(DataPersistorInterface::class);
        $this->pool = $this->createMock(PoolInterface::class);
    }

    /**
     * Draft data of a new block (no ID yet) must be restored under the empty-string key
     * instead of being discarded, so a failed save does not lose the merchant input.
     *
     * @return void
     */
    public function testGetDataRestoresNewBlockDraftFromPersistor(): void
    {
        $draft = [
            'block_id' => null,
            'title' => 'Contact Us Info',
            'identifier' => 'contact-us-info',
            'content' => '<p>Draft content</p>',
            'is_active' => '1',
        ];
        $this->preparePersistor($draft, null);

        $result = $this->createDataProvider()->getData();

        $this->assertSame(['' => $draft], $result);
    }

    /**
     * Draft data of an existing block must still be restored under its ID.
     *
     * @return void
     */
    public function testGetDataRestoresExistingBlockDraftFromPersistor(): void
    {
        $draft = [
            'block_id' => '5',
            'title' => 'Contact Us Info',
            'identifier' => 'contact-us-info',
        ];
        $this->preparePersistor($draft, '5');

        $result = $this->createDataProvider()->getData();

        $this->assertSame(['5' => $draft], $result);
    }

    /**
     * Without persistor data only the collection items are returned.
     *
     * @return void
     */
    public function testGetDataWithoutPersistorData(): void
    {
        $this->collection->method('getItems')->willReturn([]);
        $this->dataPersistor->method('get')->with('cms_block')->willReturn(null);
        $this->dataPersistor->expects($this->never())->method('clear');

        $result = $this->createDataProvider()->getData();

        $this->assertNull($result);
    }

    /**
     * Prepare the collection and persistor mocks for a restored draft.
     *
     * @param array $draft
     * @param string|null $blockId
     * @return void
     */
    private function preparePersistor(array $draft, ?string $blockId): void
    {
        $block = $this->createMock(Block::class);
        $block->method('setData')->with($draft)->willReturnSelf();
        $block->method('getId')->willReturn($blockId);
        $block->method('getData')->willReturn($draft);

        $this->collection->method('getItems')->willReturn([]);
        $this->collection->method('getNewEmptyItem')->willReturn($block);
        $this->dataPersistor->method('get')->with('cms_block')->willReturn($draft);
        $this->dataPersistor->expects($this->once())->method('clear')->with('cms_block');
    }

    /**
     * Create the data provider under test.
     *
     * @return DataProvider
     */
    private function createDataProvider(): DataProvider
    {
        $objectManager = new ObjectManager($this);

        return $objectManager->getObject(
            DataProvider::class,
            [
                'name' => 'cms_block_form_data_source',
                'primaryFieldName' => 'block_id',
                'requestFieldName' => 'block_id',
                'blockCollectionFactory' => $this->collectionFactory,
                'dataPersistor' => $this->dataPersistor,
                'pool' => $this->pool,
            ]
        );
    }
}
