<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Sales\Test\Unit\Model\Config\Backend\Grid;

use Magento\Framework\App\Cache\Type\Config as ConfigCache;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Event\Manager;
use Magento\Framework\Model\Context;
use Magento\Framework\Model\ResourceModel\Db\AbstractDb;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Sales\Model\Config\Backend\Grid\AsyncIndexing;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Unit test of backend model for global configuration value 'dev/grid/async_indexing'.
 */
class AsyncIndexingTest extends TestCase
{
    /**
     * @var AsyncIndexing
     */
    protected $object;

    /**
     * @var Config|MockObject
     */
    protected $config;

    /**
     * @var Context|MockObject
     */
    protected $context;

    /**
     * @var Manager|MockObject
     */
    protected $eventManager;

    /**
     * @var AbstractDb|MockObject
     */
    private $resource;

    /**
     * @var TypeListInterface|MockObject
     */
    private $cacheTypeList;

    protected function setUp(): void
    {
        $objectManager = new ObjectManager($this);

        $this->config = $this->createMock(Config::class);

        $this->eventManager = $this->createMock(Manager::class);

        $this->context = $this->createPartialMock(Context::class, ['getEventDispatcher']);
        $this->context->expects($this->any())->method('getEventDispatcher')->willReturn($this->eventManager);

        $this->resource = $this->createMock(AbstractDb::class);
        $this->cacheTypeList = $this->createMock(TypeListInterface::class);

        $this->object = $objectManager->getObject(
            AsyncIndexing::class,
            [
                'config' => $this->config,
                'context' => $this->context,
                'cacheTypeList' => $this->cacheTypeList,
                'resource' => $this->resource
            ]
        );
    }

    /**
     * @param int $value
     * @param int $oldValue
     * @param string $eventName
     * @return void
     */
    #[DataProvider('afterSaveDataProvider')]
    public function testAfterSave($value, $oldValue, $eventName)
    {
        $path = 'dev/grid/async_indexing';
        $scope = ScopeConfigInterface::SCOPE_TYPE_DEFAULT;

        $this->object->setData(['value' => $value, 'path' => $path, 'scope' => $scope]);

        $this->config->expects($this->once())->method('getValue')->with($path, $scope)->willReturn($oldValue);

        if ($value == $oldValue) {
            $this->eventManager->expects($this->never())->method('dispatch');
        } else {
            $this->eventManager->expects($this->once())->method('dispatch')->with($eventName);
        }

        $object = $this->object->afterSave();
        $this->assertEquals($this->object, $object);
    }

    public function testDisablingCleansConfigCacheOnceCommitted(): void
    {
        $this->object->setData(['value' => 0, 'path' => 'dev/grid/async_indexing']);
        $this->config->method('getValue')->willReturn(1);
        $this->resource->expects($this->once())->method('addCommitCallback')->willReturnCallback(
            function (callable $callback): AbstractDb {
                $this->cacheTypeList->expects($this->once())->method('cleanType')->with(ConfigCache::TYPE_IDENTIFIER);
                $callback();
                return $this->resource;
            }
        );

        $this->object->afterSave();
    }

    /**
     * @return array
     */
    public static function afterSaveDataProvider()
    {
        return [
            [0, 0, null],
            [1, 1, null],
            [0, 1, 'config_data_dev_grid_async_indexing_disabled'],
            [1, 0, 'config_data_dev_grid_async_indexing_enabled']
        ];
    }
}
