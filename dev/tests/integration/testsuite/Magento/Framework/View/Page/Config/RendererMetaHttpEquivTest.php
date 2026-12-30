<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\View\Page\Config;

use Magento\Framework\View\Layout\Element;
use Magento\Framework\View\Layout\Generator\Context as GeneratorContext;
use Magento\Framework\View\Layout\Reader\Context as ReaderContext;
use Magento\Framework\View\Page\Config\Generator\Head as HeadGenerator;
use Magento\Framework\View\Page\Config\Reader\Head as HeadReader;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Meta tags declared with http-equiv in the head of layout XML keep it
 */
#[
    AppArea('frontend'),
    AppIsolation(true),
]
class RendererMetaHttpEquivTest extends TestCase
{
    public function testHttpEquivMetaTagsAreRendered(): void
    {
        $html = $this->renderHeadMetadata(
            '<head><meta http-equiv="refresh" content="600"/><meta http-equiv="Content-Language" content="en"/></head>'
        );

        $this->assertStringContainsString('<meta http-equiv="refresh" content="600"/>', $html);
        $this->assertStringContainsString('<meta http-equiv="Content-Language" content="en"/>', $html);
        $this->assertStringNotContainsString('<meta name=""', $html);
    }

    public function testNamedMetaTagIsRendered(): void
    {
        $html = $this->renderHeadMetadata('<head><meta name="author" content="Test Author"/></head>');

        $this->assertStringContainsString('<meta name="author" content="Test Author"/>', $html);
    }

    /**
     * A name that looks like an http-equiv key is still a name, whatever is declared first
     */
    public function testNameLikeHttpEquivIsKept(): void
    {
        $httpEquiv = '<meta http-equiv="Content-Language" content="en"/>';
        $name = '<meta name="http-equiv:Content-Language" content="de"/>';

        $this->assertSame($name . "\n", $this->renderDeclared("<head>$name</head>"));
        $this->assertSame("$httpEquiv\n$name\n", $this->renderDeclared("<head>$httpEquiv$name</head>"));
        $this->assertSame("$name\n$httpEquiv\n", $this->renderDeclared("<head>$name$httpEquiv</head>"));
    }

    /**
     * Render the metadata of a layout XML head without the metadata that every page has
     *
     * @param string $headXml
     * @return string
     */
    private function renderDeclared(string $headXml): string
    {
        Bootstrap::getInstance()->reinitialize();
        Bootstrap::getInstance()->loadArea('frontend');
        $default = $this->renderHeadMetadata('<head/>');
        $html = $this->renderHeadMetadata($headXml);
        $this->assertStringStartsWith($default, $html);

        return substr($html, strlen($default));
    }

    /**
     * Read a layout XML head, apply it to the page config and render the metadata
     *
     * @param string $headXml
     * @return string
     */
    private function renderHeadMetadata(string $headXml): string
    {
        $objectManager = Bootstrap::getObjectManager();
        $readerContext = $objectManager->create(ReaderContext::class);
        $objectManager->get(HeadReader::class)->interpret($readerContext, new Element($headXml));
        $objectManager->get(HeadGenerator::class)->process($readerContext, $this->createStub(GeneratorContext::class));

        return $objectManager->create(Renderer::class)->renderMetadata();
    }
}
