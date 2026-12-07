<?php
/**
 * RouterList model test class
 *
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\App\Test\Unit;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\RouterInterface;
use Magento\Framework\App\RouterList;
use Magento\Framework\ObjectManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class RouterListTest extends TestCase
{
    /**
     * @var RouterList
     */
    protected $model;

    /**
     * @var ObjectManagerInterface|MockObject
     */
    protected $objectManagerMock;

    /**
     * @var array
     */
    protected $routerList;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->routerList = [
            'adminRouter' => ['class' => 'AdminClass', 'disable' => true, 'sortOrder' => 10],
            'frontendRouter' => ['class' => 'FrontClass', 'disable' => false, 'sortOrder' => 10],
            'default' => ['class' => 'DefaultClass', 'disable' => false, 'sortOrder' => 5],
            'someRouter' => ['class' => 'SomeClass', 'disable' => false, 'sortOrder' => 10],
            'anotherRouter' => ['class' => 'AnotherClass', 'disable' => false, 'sortOrder' => 15]
        ];

        $this->objectManagerMock = $this->createMock(ObjectManagerInterface::class);
        $this->model = new RouterList($this->objectManagerMock, $this->routerList);
    }

    /**
     * @return void
     */
    public function testCurrent(): void
    {
        $expectedClass = new DefaultClass();
        $this->objectManagerMock
            ->method('create')
            ->with('DefaultClass')
            ->willReturn($expectedClass);

        $this->assertEquals($expectedClass, $this->model->current());
    }

    /**
     * @return void
     */
    public function testNext(): void
    {
        $expectedClass = new FrontClass();
        $this->objectManagerMock
            ->method('create')
            ->with('FrontClass')
            ->willReturn($expectedClass);

        $this->model->next();
        $this->assertEquals($expectedClass, $this->model->current());
    }

    /**
     * @return void
     */
    public function testValid(): void
    {
        $this->assertTrue($this->model->valid());
        $this->model->next();
        $this->assertTrue($this->model->valid());
        $this->model->next();
        $this->assertTrue($this->model->valid());
        $this->model->next();
        $this->assertTrue($this->model->valid());
        $this->model->next();
        $this->assertFalse($this->model->valid());
    }

    /**
     * @return void
     */
    public function testRewind(): void
    {
        $frontClass = new FrontClass();
        $defaultClass = new DefaultClass();

        $this->objectManagerMock
            ->method('create')
            ->willReturnCallback(
                function ($arg) use ($defaultClass, $frontClass) {
                    if ($arg == 'DefaultClass') {
                        return $defaultClass;
                    } elseif ($arg == 'FrontClass') {
                        return $frontClass;
                    }
                }
            );

        $this->assertEquals($defaultClass, $this->model->current());
        $this->model->next();
        $this->assertEquals($frontClass, $this->model->current());
        $this->model->rewind();
        $this->assertEquals($defaultClass, $this->model->current());
    }

    /**
     * @return void
     */
    public function testIterationSkipsRoutersWhoseConfigFlagIsNotSet(): void
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('isSetFlag')
            ->willReturnMap(
                [
                    ['router/first/enabled', 'store', null, false],
                    ['router/middle/enabled', 'store', null, false],
                    ['router/last/enabled', 'store', null, true],
                ]
            );
        $model = new RouterList(
            $this->objectManagerMock,
            [
                'first' => ['class' => 'FirstClass', 'sortOrder' => 10, 'ifconfig' => 'router/first/enabled'],
                'plain' => ['class' => 'PlainClass', 'sortOrder' => 20],
                'middle' => ['class' => 'MiddleClass', 'sortOrder' => 30, 'ifconfig' => 'router/middle/enabled'],
                'last' => ['class' => 'LastClass', 'sortOrder' => 40, 'ifconfig' => 'router/last/enabled'],
            ],
            $scopeConfig,
            'store'
        );
        $this->objectManagerMock->method('create')
            ->willReturnCallback(fn () => $this->createStub(RouterInterface::class));

        $iterated = [];
        foreach ($model as $routerId => $router) {
            $iterated[] = $routerId;
        }

        $this->assertSame(['plain', 'last'], $iterated);
    }

    /**
     * @return void
     */
    public function testConfigIsNotReadForRoutersWithoutConfigFlag(): void
    {
        $this->objectManagerMock->expects($this->never())->method('get');
        $this->objectManagerMock->method('create')
            ->willReturnCallback(fn () => $this->createStub(RouterInterface::class));

        $iterated = [];
        foreach ($this->model as $routerId => $router) {
            $iterated[] = $routerId;
        }

        $this->assertSame(['default', 'frontendRouter', 'someRouter', 'anotherRouter'], $iterated);
    }

    /**
     * @return void
     */
    public function testScopeConfigIsResolvedLazilyWhenNotInjected(): void
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects($this->once())
            ->method('isSetFlag')
            ->with('router/flagged/enabled', ScopeConfigInterface::SCOPE_TYPE_DEFAULT)
            ->willReturn(false);
        $this->objectManagerMock->expects($this->once())
            ->method('get')
            ->with(ScopeConfigInterface::class)
            ->willReturn($scopeConfig);
        $model = new RouterList(
            $this->objectManagerMock,
            ['flagged' => ['class' => 'FlaggedClass', 'sortOrder' => 10, 'ifconfig' => 'router/flagged/enabled']]
        );

        $model->rewind();

        $this->assertFalse($model->valid());
    }
}
