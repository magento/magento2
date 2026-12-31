<?php
/**
 * Copyright 2017 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Config\Test\Unit\App\Config\Type\System;

use Magento\Config\App\Config\Type\System\Reader;
use Magento\Framework\App\Config\ConfigSourceInterface;
use Magento\Framework\App\Config\Initial;
use Magento\Framework\App\Config\Spi\PostProcessorInterface;
use Magento\Framework\App\Config\Spi\PreProcessorInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Store\Model\Config\Processor\Fallback;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ReaderTest extends TestCase
{
    /**
     * @var ConfigSourceInterface|MockObject
     */
    private $source;

    /**
     * @var Fallback|MockObject
     */
    private $fallback;

    /**
     * @var PreProcessorInterface|MockObject
     */
    private $preProcessor;

    /**
     * @var PostProcessorInterface|MockObject
     */
    private $postProcessor;

    /**
     * @var Initial|MockObject
     */
    private $initialConfig;

    /**
     * @var Reader
     */
    private $model;

    protected function setUp(): void
    {
        $helper = new ObjectManager($this);

        $this->source = $this->createMock(ConfigSourceInterface::class);
        $this->fallback = $this->createMock(Fallback::class);
        $this->preProcessor = $this->createMock(PreProcessorInterface::class);
        $this->postProcessor = $this->createMock(PostProcessorInterface::class);
        $this->initialConfig = $this->createMock(Initial::class);

        $this->model = $helper->getObject(
            Reader::class,
            [
                'source' => $this->source,
                'fallback' => $this->fallback,
                'preProcessor' => $this->preProcessor,
                'postProcessor' => $this->postProcessor,
                'initialConfig' => $this->initialConfig
            ]
        );
    }

    public function testGetCachedWithLoadDefaultScopeData()
    {
        $data = [
            'default' => [],
            'websites' => [],
            'stores' => []
        ];
        $this->source->expects($this->once())
            ->method('get')
            ->willReturn($data);
        $this->preProcessor->expects($this->once())
            ->method('process')
            ->with($data)
            ->willReturn($data);
        $this->fallback->expects($this->once())
            ->method('process')
            ->with($data)
            ->willReturn($data);
        $this->initialConfig->expects($this->never())->method('reload');
        $this->assertEquals($data, $this->model->read());
    }

    public function testReloadInitialConfig()
    {
        $this->initialConfig->expects($this->once())->method('reload');
        $this->model->reloadInitialConfig();
    }

    /**
     * A Proxy generated before reloadInitialConfig() existed inherits the method and never calls the constructor
     *
     * @return void
     */
    public function testReloadInitialConfigWorksOnOutdatedGeneratedProxy(): void
    {
        $initialConfig = $this->createMock(\Magento\Framework\App\Config\Initial::class);
        $initialConfig->expects($this->once())->method('reload');
        $objectManager = $this->createMock(\Magento\Framework\ObjectManagerInterface::class);
        $objectManager->method('get')
            ->with(\Magento\Framework\App\Config\Initial::class)
            ->willReturn($initialConfig);
        $outdatedProxy = (new \ReflectionClass(Reader::class))->newInstanceWithoutConstructor();

        $previous = (new \ReflectionProperty(\Magento\Framework\App\ObjectManager::class, '_instance'))->getValue();
        \Magento\Framework\App\ObjectManager::setInstance($objectManager);
        try {
            $outdatedProxy->reloadInitialConfig();
        } finally {
            (new \ReflectionProperty(\Magento\Framework\App\ObjectManager::class, '_instance'))
                ->setValue(null, $previous);
        }
    }
}
