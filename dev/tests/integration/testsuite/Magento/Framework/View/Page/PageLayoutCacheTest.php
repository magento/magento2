<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\View\Page;

use Magento\Framework\App\Cache\Type\Layout as LayoutCache;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\Framework\View\Page\Layout\Reader as PageLayoutReader;
use Magento\Framework\View\Result\Page;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Pages which differ only in their page layout must not share the cached structure of elements
 */
class PageLayoutCacheTest extends TestCase
{
    /**
     * @var ObjectManagerInterface
     */
    private $objectManager;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->objectManager = Bootstrap::getObjectManager();
        $this->objectManager->get(LayoutCache::class)->clean();
    }

    /**
     * @magentoAppArea frontend
     * @magentoAppIsolation enabled
     * @magentoCache layout enabled
     *
     * @param string[] $pageLayouts
     * @return void
     */
    #[DataProvider('pageLayoutsDataProvider')]
    public function testSidebarFollowsPageLayout(array $pageLayouts): void
    {
        foreach ($pageLayouts as $entityId => $pageLayout) {
            $layout = $this->createPageLayout($pageLayout, (string)$entityId);

            $this->assertSame(
                $pageLayout !== '1column',
                $layout->hasElement('div.sidebar.main'),
                "Page $entityId with the page layout '$pageLayout' has a wrong structure"
            );
        }
    }

    /**
     * @return array
     */
    public static function pageLayoutsDataProvider(): array
    {
        return [
            'one column first' => [['1column', '2columns-left', '1column', '2columns-left']],
            'two columns first' => [['2columns-left', '1column', '2columns-left', '1column']],
        ];
    }

    /**
     * Create the layout of a page the way CMS pages, products and categories do
     *
     * The page layout reader keeps the page layouts it has read, so every page needs its own, like in a new request.
     *
     * @param string $pageLayout
     * @param string $entityId
     * @return LayoutInterface
     */
    private function createPageLayout(string $pageLayout, string $entityId): LayoutInterface
    {
        $page = $this->objectManager->create(
            Page::class,
            [
                'isIsolated' => true,
                'pageLayoutReader' => $this->objectManager->create(PageLayoutReader::class),
            ]
        );
        $page->getConfig()->setPageLayout($pageLayout);
        $page->addHandle('default');
        $page->addPageLayoutHandles(['id' => $entityId], 'cms_page_view');

        return $page->getLayout();
    }
}
