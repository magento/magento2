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
 * Scripts declared in the head of layout XML keep their type
 */
#[
    AppArea('frontend'),
    AppIsolation(true),
]
class RendererScriptTypeTest extends TestCase
{
    public function testDeclaredScriptTypeIsKept(): void
    {
        $html = $this->renderHeadAssets('<head><script src="Magento_Theme::js/module.js" type="module"/></head>');

        $this->assertMatchesRegularExpression(
            '#<script type="module" src="[^"]+/Magento_Theme/js/module\.js"></script>#',
            $html
        );
    }

    public function testScriptWithoutTypeGetsDefaultType(): void
    {
        $html = $this->renderHeadAssets('<head><script src="Magento_Theme::js/classic.js"/></head>');

        $this->assertMatchesRegularExpression(
            '#<script type="text/javascript" src="[^"]+/Magento_Theme/js/classic\.js"></script>#',
            $html
        );
    }

    /**
     * Read a layout XML head, apply it to the page config and render the head assets
     *
     * @param string $headXml
     * @return string
     */
    private function renderHeadAssets(string $headXml): string
    {
        $objectManager = Bootstrap::getObjectManager();
        $readerContext = $objectManager->create(ReaderContext::class);
        $objectManager->get(HeadReader::class)->interpret($readerContext, new Element($headXml));
        $objectManager->get(HeadGenerator::class)->process($readerContext, $this->createStub(GeneratorContext::class));
        $renderer = $objectManager->create(Renderer::class);

        return $renderer->renderAssets($renderer->getAvailableResultGroups());
    }
}
