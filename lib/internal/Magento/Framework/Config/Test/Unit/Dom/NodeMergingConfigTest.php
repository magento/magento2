<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Config\Test\Unit\Dom;

use Magento\Framework\Config\Dom\NodeMergingConfig;
use Magento\Framework\Config\Dom\NodePathMatcher;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Test for
 *
 * @see NodeMergingConfig
 */
class NodeMergingConfigTest extends TestCase
{
    /**
     * @var NodeMergingConfig
     */
    protected $object;

    /**
     * @var NodePathMatcher|MockObject
     */
    protected $nodePathMatcher;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->nodePathMatcher = $this->createMock(NodePathMatcher::class);
        $this->object = new NodeMergingConfig(
            $this->nodePathMatcher,
            ['/root/one' => 'name', '/root/two' => 'id', '/root/three' => 'key']
        );
    }

    /**
     * @return void
     */
    public function testGetIdAttributeMatched(): void
    {
        $xpath = '/root/two[@attr="value"]';
        $this->nodePathMatcher
            ->method('match')
            ->willReturnCallback(
                function ($arg1, $arg2) use ($xpath) {
                    if ($arg1 == '/root/one' && $arg2 == $xpath) {
                        return false;
                    } elseif ($arg1 == '/root/two' && $arg2 == $xpath) {
                        return true;
                    }
                }
            );
        $this->assertEquals('id', $this->object->getIdAttribute($xpath));
    }

    /**
     * @return void
     */
    public function testGetIdAttributeNotMatched(): void
    {
        $xpath = '/root/four[@attr="value"]';
        $this->nodePathMatcher
            ->method('match')
            ->willReturnCallback(
                function ($arg1, $arg2) use ($xpath) {
                    if ($arg1 == '/root/one' && $arg2 == $xpath) {
                        return false;
                    } elseif ($arg1 == '/root/two' && $arg2 == $xpath) {
                        return false;
                    } elseif ($arg1 == '/root/three' && $arg2 == $xpath) {
                        return false;
                    }
                }
            );
        $this->assertNull($this->object->getIdAttribute($xpath));
    }

    public function testGetIdAttributeMatchesPathOnce(): void
    {
        $this->nodePathMatcher->expects($this->exactly(4))
            ->method('match')
            ->willReturnCallback(static fn (string $pattern, string $path): bool => $pattern === $path);

        foreach (['first call', 'second call'] as $message) {
            $this->assertSame('name', $this->object->getIdAttribute('/root/one'), $message);
            $this->assertNull($this->object->getIdAttribute('/root/none'), $message);
        }
    }
}
