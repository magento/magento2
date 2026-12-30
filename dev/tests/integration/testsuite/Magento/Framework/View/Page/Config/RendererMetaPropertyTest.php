<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\View\Page\Config;

use Magento\Framework\Config\Dom;
use Magento\Framework\Config\Dom\UrnResolver;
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
 * Meta tags declared with property in the head of layout XML are valid and keep it
 */
#[
    AppArea('frontend'),
    AppIsolation(true),
]
class RendererMetaPropertyTest extends TestCase
{
    private const HEAD_XML = '<head>'
        . '<meta property="og:site_name" content="Test Store"/>'
        . '<meta property="fb:app_id" content="1234"/>'
        . '</head>';

    public function testPropertyMetaTagIsValidInPageLayout(): void
    {
        $dom = new \DOMDocument();
        $dom->loadXML('<page>' . self::HEAD_XML . '</page>');
        $schema = Bootstrap::getObjectManager()->get(UrnResolver::class)
            ->getRealPath('urn:magento:framework:View/Layout/etc/page_configuration.xsd');

        $this->assertSame([], Dom::validateDomDocument($dom, $schema));
    }

    public function testPropertyMetaTagsAreRenderedWithProperty(): void
    {
        $html = $this->renderHeadMetadata(self::HEAD_XML);

        $this->assertStringContainsString('<meta property="og:site_name" content="Test Store"/>', $html);
        $this->assertStringContainsString('<meta property="fb:app_id" content="1234"/>', $html);
    }

    /**
     * A name that looks like a property key is still a name, whatever is declared first
     */
    public function testNameLikePropertyIsKept(): void
    {
        $property = '<meta property="fb:app_id" content="1234"/>';
        $name = '<meta name="property:fb:app_id" content="5678"/>';

        $this->assertSame($name . "\n", $this->renderDeclared("<head>$name</head>"));
        $this->assertSame("$property\n$name\n", $this->renderDeclared("<head>$property$name</head>"));
        $this->assertSame("$name\n$property\n", $this->renderDeclared("<head>$name$property</head>"));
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
