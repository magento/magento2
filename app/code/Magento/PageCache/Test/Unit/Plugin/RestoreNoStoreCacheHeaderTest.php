<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\PageCache\Test\Unit\Plugin;

use Laminas\Http\Header\HeaderInterface;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\PageCache\Model\Config;
use Magento\PageCache\Plugin\RestoreNoStoreCacheHeader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class RestoreNoStoreCacheHeaderTest extends TestCase
{
    private const NO_STORE = 'no-store, no-cache, must-revalidate, max-age=0';

    /**
     * @var Config|MockObject
     */
    private $config;

    /**
     * @var HttpResponse|MockObject
     */
    private $response;

    /**
     * @var RestoreNoStoreCacheHeader
     */
    private $plugin;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->config = $this->createMock(Config::class);
        $this->response = $this->createMock(HttpResponse::class);
        $this->plugin = new RestoreNoStoreCacheHeader($this->config);
    }

    /**
     * @return void
     */
    public function testKeepsHeaderWhenBfCacheEnabled(): void
    {
        $this->config->method('isBfCacheEnabled')->willReturn(true);
        $this->response->expects($this->never())->method('getHeader');
        $this->response->expects($this->never())->method('setHeader');

        $this->plugin->beforeSendResponse($this->response);
    }

    /**
     * @return void
     */
    public function testKeepsHeaderWhenHeadersSent(): void
    {
        $this->config->method('isBfCacheEnabled')->willReturn(false);
        $this->response->method('headersSent')->willReturn(true);
        $this->response->expects($this->never())->method('setHeader');

        $this->plugin->beforeSendResponse($this->response);
    }

    /**
     * @param string|null $cacheControl
     * @param bool $expectNoStore
     * @return void
     */
    #[DataProvider('cacheControlDataProvider')]
    public function testRestoresNoStoreWhenBfCacheDisabled(?string $cacheControl, bool $expectNoStore): void
    {
        $this->config->method('isBfCacheEnabled')->willReturn(false);
        $this->response->method('headersSent')->willReturn(false);

        $header = null;
        if ($cacheControl !== null) {
            $header = $this->createMock(HeaderInterface::class);
            $header->method('getFieldValue')->willReturn($cacheControl);
        }
        $this->response->method('getHeader')->with('Cache-Control')->willReturn($header ?? false);

        $this->response->expects($expectNoStore ? $this->once() : $this->never())
            ->method('setHeader')
            ->with('Cache-Control', self::NO_STORE, true);

        $this->plugin->beforeSendResponse($this->response);
    }

    /**
     * @return array
     */
    public static function cacheControlDataProvider(): array
    {
        return [
            'normalized bfcache header' => ['max-age=0, must-revalidate, no-cache', true],
            'unordered bfcache header' => ['no-cache, must-revalidate, max-age=0', true],
            'already no-store' => ['max-age=0, must-revalidate, no-cache, no-store', false],
            'public cacheable header' => ['public, max-age=86400, s-maxage=86400', false],
            'custom no-cache header' => ['no-cache', false],
            'no header' => [null, false],
        ];
    }
}
