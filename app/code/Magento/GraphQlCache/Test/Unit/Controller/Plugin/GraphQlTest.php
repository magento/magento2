<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\GraphQlCache\Test\Unit\Controller\Plugin;

use Magento\Framework\App\FrontControllerInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Response\Http as ResponseHttp;
use Magento\Framework\Controller\ResultInterface;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\Registry;
use Magento\GraphQl\Controller\HttpRequestProcessor;
use Magento\GraphQlCache\Controller\Plugin\GraphQl;
use Magento\GraphQlCache\Model\CacheableQuery;
use Magento\GraphQlCache\Model\CacheId\CacheIdCalculator;
use Magento\PageCache\Model\Config;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class GraphQlTest extends TestCase
{
    /**
     * @var CacheableQuery|MockObject
     */
    private CacheableQuery|MockObject $cacheableQueryMock;

    /**
     * @var Config|MockObject
     */
    private Config|MockObject $configMock;

    /**
     * @var CacheIdCalculator|MockObject
     */
    private CacheIdCalculator|MockObject $cacheIdCalculatorMock;

    /**
     * @var HttpRequestProcessor|MockObject
     */
    private HttpRequestProcessor|MockObject $requestProcessorMock;

    /**
     * @var Registry|MockObject
     */
    private Registry|MockObject $registryMock;

    /**
     * @var GraphQl
     */
    private GraphQl $graphQl;

    protected function setUp(): void
    {
        $this->cacheableQueryMock = $this->createMock(CacheableQuery::class);
        $this->cacheIdCalculatorMock = $this->createMock(CacheIdCalculator::class);
        $this->configMock = $this->createMock(Config::class);
        $this->requestProcessorMock = $this->createMock(HttpRequestProcessor::class);
        $this->registryMock = $this->createMock(Registry::class);
        $this->graphQl = new GraphQl(
            $this->cacheableQueryMock,
            $this->cacheIdCalculatorMock,
            $this->configMock,
            $this->requestProcessorMock,
            $this->registryMock,
        );
    }

    public function testBeforeDispatch(): void
    {
        $subject = $this->createMock(FrontControllerInterface::class);
        $requestMock = $this->createMock(Http::class);
        $this->graphQl->beforeDispatch($subject, $requestMock);
    }

    public function testBeforeDispatchInvalidRequest(): void
    {
        $subject = $this->createMock(FrontControllerInterface::class);
        $requestMock = $this->createMock(Http::class);
        $this->requestProcessorMock->expects(self::once())
            ->method('validateRequest')
            ->willThrowException(new GraphQlInputException(__('Something went wrong')));
        $this->requestProcessorMock->expects(self::never())->method('processHeaders');
        $this->graphQl->beforeDispatch($subject, $requestMock);
    }

    /**
     * @return array
     */
    public static function builtInCacheDataProvider(): array
    {
        $token = ['Authorization' => 'Bearer abc'];

        return [
            'guest' => [Config::BUILT_IN, [], true],
            'guest with the ID of the response' => [Config::BUILT_IN, ['X-Magento-Cache-Id' => 'id'], true],
            'guest with another ID' => [Config::BUILT_IN, ['X-Magento-Cache-Id' => 'old'], false],
            'token without an ID' => [Config::BUILT_IN, $token, false],
            'token with the ID of the response' => [Config::BUILT_IN, $token + ['X-Magento-Cache-Id' => 'id'], true],
            'token with another ID' => [Config::BUILT_IN, $token + ['X-Magento-Cache-Id' => 'old'], false],
            'Varnish, which has its own rules' => [Config::VARNISH, $token, true],
        ];
    }

    /**
     * @param int $cacheType
     * @param array $headers
     * @param bool $isKept
     */
    #[DataProvider('builtInCacheDataProvider')]
    public function testResponseIsKeptOnlyForItsCacheId(int $cacheType, array $headers, bool $isKept): void
    {
        $request = $this->createMock(Http::class);
        $request->method('getContent')->willReturn('');
        $request->method('getHeader')->willReturnCallback(static fn (string $name) => $headers[$name] ?? false);
        $this->configMock->method('isEnabled')->willReturn(true);
        $this->configMock->method('getType')->willReturn($cacheType);
        $this->cacheIdCalculatorMock->method('getCacheId')->willReturn('id');
        $this->cacheableQueryMock->method('shouldPopulateCacheHeadersWithTags')->willReturn(true);
        $this->cacheableQueryMock->method('getCacheTags')->willReturn(['tag']);
        $response = $this->createMock(ResponseHttp::class);
        $response->expects($isKept ? self::once() : self::never())->method('setPublicHeaders');
        $response->expects($isKept ? self::never() : self::once())->method('setNoCacheHeaders');
        $result = $this->createMock(ResultInterface::class);

        $this->graphQl->beforeDispatch($this->createMock(FrontControllerInterface::class), $request);
        self::assertSame($result, $this->graphQl->afterRenderResult($result, $result, $response));
    }

    public function testResponseOfInvalidRequestWithTokenIsNotKept(): void
    {
        $request = $this->createMock(Http::class);
        $request->method('getContent')->willReturn('');
        $request->method('getHeader')
            ->willReturnCallback(static fn (string $name) => $name === 'Authorization' ? 'Bearer abc' : false);
        $this->requestProcessorMock->method('validateRequest')
            ->willThrowException(new GraphQlInputException(__('Something went wrong')));
        $this->configMock->method('isEnabled')->willReturn(true);
        $this->configMock->method('getType')->willReturn(Config::BUILT_IN);
        $this->cacheableQueryMock->method('shouldPopulateCacheHeadersWithTags')->willReturn(true);
        $response = $this->createMock(ResponseHttp::class);
        $response->expects(self::never())->method('setPublicHeaders');
        $response->expects(self::once())->method('setNoCacheHeaders');
        $result = $this->createMock(ResultInterface::class);

        $this->graphQl->beforeDispatch($this->createMock(FrontControllerInterface::class), $request);
        $this->graphQl->afterRenderResult($result, $result, $response);
    }
}
