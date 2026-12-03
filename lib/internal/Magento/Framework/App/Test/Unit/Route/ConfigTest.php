<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\App\Test\Unit\Route;

use Magento\Framework\App\AreaList;
use Magento\Framework\App\Route\Config;
use Magento\Framework\App\Route\Config\Reader;
use Magento\Framework\Config\CacheInterface;
use Magento\Framework\Config\ScopeInterface;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ConfigTest extends TestCase
{
    /**
     * @var Config
     */
    protected $_config;

    /**
     * @var Reader|MockObject
     */
    protected $_readerMock;

    /**
     * @var MockObject
     */
    protected $_cacheMock;

    /**
     * @var ScopeInterface
     */
    protected $_configScopeMock;

    /**
     * @var MockObject
     */
    protected $_areaList;

    /**
     * @var SerializerInterface|MockObject
     */
    private $serializerMock;

    protected function setUp(): void
    {
        $this->_readerMock = $this->createMock(Reader::class);
        $this->_cacheMock = $this->createMock(CacheInterface::class);
        $this->_configScopeMock = $this->createStub(ScopeInterface::class);
        $this->_areaList = $this->createMock(AreaList::class);
        $this->_configScopeMock
            ->method('getCurrentScope')
            ->willReturn('areaCode');
        $objectManager = new ObjectManager($this);
        $this->_config = $objectManager->getObject(
            Config::class,
            [
                'reader' => $this->_readerMock,
                'cache' => $this->_cacheMock,
                'configScope' => $this->_configScopeMock,
                'areaList' => $this->_areaList
            ]
        );
        $this->serializerMock = $this->createMock(SerializerInterface::class);
        $objectManager->setBackwardCompatibleProperty($this->_config, 'serializer', $this->serializerMock);
    }

    public function testGetRouteFrontNameIfCacheIfRouterIdNotExist()
    {
        $this->_cacheMock->expects($this->once())
            ->method('load')
            ->with('areaCode::RoutesConfig')
            ->willReturn('serializedData');
        $this->serializerMock->expects($this->once())
            ->method('unserialize')
            ->with('serializedData')
            ->willReturn(['anotherRoute' => ['frontName' => 'anotherFrontName']]);
        $this->_readerMock->expects($this->never())->method('read');
        $this->_areaList->expects($this->never())->method('getDefaultRouter');
        $this->assertEquals('routerCode', $this->_config->getRouteFrontName('routerCode'));
    }

    public function testGetRouteByFrontName()
    {
        $data = ['routerCode' => ['frontName' => 'routerName']];
        $this->_cacheMock->expects($this->once())
            ->method('load')
            ->with('areaCode::RoutesConfig')
            ->willReturn('serializedData');
        $this->serializerMock->expects($this->once())
            ->method('unserialize')
            ->with('serializedData')
            ->willReturn($data);
        $this->_readerMock->expects($this->never())->method('read');
        $this->_areaList->expects($this->never())->method('getDefaultRouter');
        $this->assertEquals('routerCode', $this->_config->getRouteByFrontName('routerName'));
    }

    public function testGetRouteByFrontNameNoRoutes()
    {
        $this->_cacheMock->expects($this->once())
            ->method('load')
            ->with('areaCode::RoutesConfig')
            ->willReturn('serializedData');
        $this->serializerMock->expects($this->once())
            ->method('unserialize')
            ->with('serializedData')
            ->willReturn([]);
        $this->_readerMock->expects($this->never())->method('read');
        $this->_areaList->expects($this->never())->method('getDefaultRouter');
        $this->assertFalse($this->_config->getRouteByFrontName('routerName'));
    }

    #[DataProvider('getRouteByFrontNameNoCacheDataProvider')]
    public function testGetRouteByFrontNameNoCache(
        string $scope,
        ?string $defaultRouter,
        array $routers,
        array $routes,
        string|false $expectedRoute
    ): void {
        $cacheId = $scope . '::RoutesConfig';
        $serializedData = json_encode($routes);

        $this->_cacheMock->expects($this->once())
            ->method('load')
            ->with($cacheId)
            ->willReturn(false);
        $this->_readerMock->expects($this->once())
            ->method('read')
            ->with($scope)
            ->willReturn($routers);
        $this->_areaList->expects($this->once())
            ->method('getDefaultRouter')
            ->with($scope)
            ->willReturn($defaultRouter);
        $this->serializerMock->expects($this->once())
            ->method('serialize')
            ->with($routes)
            ->willReturn($serializedData);
        $this->_cacheMock->expects($this->once())
            ->method('save')
            ->with($serializedData, $cacheId);

        $this->assertSame($expectedRoute, $this->_config->getRouteByFrontName('routerName', $scope));
    }

    /**
     * @return array
     */
    public static function getRouteByFrontNameNoCacheDataProvider(): array
    {
        $routes = [
            'routerCode' => [
                'frontName' => 'routerName',
            ],
        ];

        return [
            'configured default router' => [
                'frontend',
                'standard',
                ['standard' => ['routes' => $routes]],
                $routes,
                'routerCode',
            ],
            'missing default router' => ['webapi_rest', null, [], [], false],
            'default router without routes' => ['frontend', 'standard', [], [], false],
        ];
    }

    public function testGetModulesByFrontName()
    {
        $data = ['routerCode' => ['frontName' => 'routerName', 'modules' => ['Module1']]];

        $this->_cacheMock->expects($this->once())
            ->method('load')
            ->with('areaCode::RoutesConfig')
            ->willReturn('serializedData');
        $this->serializerMock->expects($this->once())
            ->method('unserialize')
            ->with('serializedData')
            ->willReturn($data);
        $this->_readerMock->expects($this->never())->method('read');
        $this->_areaList->expects($this->never())->method('getDefaultRouter');
        $this->assertEquals(['Module1'], $this->_config->getModulesByFrontName('routerName'));
    }
}
