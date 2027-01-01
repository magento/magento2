<?php
/**
 * Copyright 2027 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Csp\Test\Unit\Model;

use Magento\Csp\Model\BlockCache;
use Magento\Csp\Model\Collector\DynamicCollector;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Framework\App\CacheInterface;
use Magento\Framework\Serialize\Serializer\Serialize;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class BlockCacheTest extends TestCase
{
    /** @var CacheInterface&MockObject */
    private $cache;

    /** @var DynamicCollector&MockObject */
    private $dynamicCollector;

    /** @var Serialize&MockObject */
    private $serializer;

    /** @var BlockCache */
    private BlockCache $model;

    protected function setUp(): void
    {
        $this->cache = $this->createMock(CacheInterface::class);
        $this->dynamicCollector = $this->createMock(DynamicCollector::class);
        $this->serializer = $this->createPartialMock(Serialize::class, ['unserialize']);
        $this->model = new BlockCache($this->cache, $this->dynamicCollector, $this->serializer);
    }

    #[DataProvider('htmlDataProvider')]
    public function testHtmlIsNotUnserialized($html): void
    {
        $this->cache->method('load')->willReturn($html);
        $this->serializer->expects($this->never())->method('unserialize');
        $this->dynamicCollector->expects($this->never())->method('add');

        $this->assertSame($html, $this->model->load('id'));
    }

    public static function htmlDataProvider(): array
    {
        return [[false], [''], ['0'], ['<div>a</div>'], ["\n  <p>a</p>"], [' text']];
    }

    public function testOtherTextIsReturnedAsIs(): void
    {
        $this->cache->method('load')->willReturn('a: text');
        $this->serializer->expects($this->once())->method('unserialize')
            ->willThrowException(new \InvalidArgumentException('Corrupted'));

        $this->assertSame('a: text', $this->model->load('id'));
    }

    public function testPoliciesAreSavedAndRestoredWithHtml(): void
    {
        $policy = new FetchPolicy('style-src', false, ['a.com'], [], false, false, false, [], ['x=' => 'sha256']);
        $saved = null;
        $this->cache->method('save')->willReturnCallback(
            function ($data) use (&$saved) {
                $saved = $data;
                return true;
            }
        );
        $this->cache->method('load')->willReturnCallback(
            function () use (&$saved) {
                return $saved;
            }
        );
        $this->serializer->method('unserialize')->willReturnCallback(
            fn ($data) => (new Serialize())->unserialize($data)
        );
        $this->dynamicCollector->method('collect')->willReturn([$policy]);
        $this->dynamicCollector->expects($this->once())->method('add')->with($policy);

        $this->model->save(' <p>a</p>', 'id');

        $this->assertSame(' <p>a</p>', $this->model->load('id'));
    }
}
