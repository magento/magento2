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
 * SVG files declared in the head of layout XML keep their attributes and are not preloaded as fonts
 */
#[
    AppArea('frontend'),
    AppIsolation(true),
]
class RendererSvgLinkTest extends TestCase
{
    public function testSvgLinkKeepsDeclaredAttributes(): void
    {
        $html = $this->renderHeadAssets(
            '<head><link src="Magento_Theme::images/favicon.svg" rel="icon" type="image/svg+xml"/></head>'
        );

        $this->assertMatchesRegularExpression(
            '#<link rel="icon" type="image/svg\+xml" href="[^"]+/Magento_Theme/images/favicon\.svg" />#',
            $html
        );
    }

    public function testFontIsPreloaded(): void
    {
        $html = $this->renderHeadAssets('<head><font src="Magento_Theme::fonts/test.woff2"/></head>');

        $this->assertMatchesRegularExpression(
            '#<link rel="preload" as="font" crossorigin="anonymous" href="[^"]+/Magento_Theme/fonts/test\.woff2" />#',
            $html
        );
    }

    public function testSvgFontIsPreloadedNextToSvgIcon(): void
    {
        $html = $this->renderHeadAssets(
            '<head><font src="Magento_Theme::fonts/display.svg"/>'
            . '<link src="Magento_Theme::images/favicon.svg" rel="icon" type="image/svg+xml"/></head>'
        );

        $this->assertMatchesRegularExpression(
            '#<link rel="preload" as="font" crossorigin="anonymous" href="[^"]+/Magento_Theme/fonts/display\.svg" />#',
            $html
        );
        $this->assertMatchesRegularExpression(
            '#<link rel="icon" type="image/svg\+xml" href="[^"]+/Magento_Theme/images/favicon\.svg" />#',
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
