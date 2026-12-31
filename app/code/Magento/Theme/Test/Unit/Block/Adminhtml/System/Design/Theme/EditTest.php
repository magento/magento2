<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Theme\Test\Unit\Block\Adminhtml\System\Design\Theme;

use Magento\Backend\Block\Widget\Button\ButtonList;
use Magento\Backend\Block\Widget\Context;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Escaper;
use Magento\Framework\Registry;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Helper\SecureHtmlRenderer;
use Magento\Framework\View\LayoutInterface;
use Magento\Theme\Block\Adminhtml\System\Design\Theme\Edit;
use Magento\Theme\Model\Theme;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class EditTest extends TestCase
{
    #[DataProvider('childThemesDataProvider')]
    public function testDeleteButtonSendsPostRequest(bool $hasChildThemes): void
    {
        $deleteUrl = 'https://example.com/admin/system_design_theme/delete/id/5/';

        $objectManager = new ObjectManager($this);
        $objectManager->prepareObjectManager([
            [SecureHtmlRenderer::class, $this->createStub(SecureHtmlRenderer::class)]
        ]);

        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturnMap([['id', null, '5']]);

        $urlBuilder = $this->createStub(UrlInterface::class);
        $urlBuilder->method('getUrl')->willReturn($deleteUrl);

        $theme = $this->createStub(Theme::class);
        $theme->method('getId')->willReturn(5);
        $theme->method('isEditable')->willReturn(true);
        $theme->method('isDeletable')->willReturn(true);
        $theme->method('hasChildThemes')->willReturn($hasChildThemes);

        $registry = $this->createStub(Registry::class);
        $registry->method('registry')->willReturnMap([['current_theme', $theme]]);

        $deleteHandlers = [];
        $buttonList = $this->createStub(ButtonList::class);
        $buttonList->method('add')->willReturnCallback(
            function (string $buttonId, array $data) use (&$deleteHandlers): void {
                if ($buttonId === 'delete') {
                    $deleteHandlers[] = $data['onclick'];
                }
            }
        );
        $buttonList->method('update')->willReturnCallback(
            function (string $buttonId, string $key, string $data) use (&$deleteHandlers): void {
                if ($buttonId === 'delete' && $key === 'onclick') {
                    $deleteHandlers[] = $data;
                }
            }
        );

        $context = $objectManager->getObject(
            Context::class,
            [
                'request' => $request,
                'urlBuilder' => $urlBuilder,
                'escaper' => new Escaper(),
                'buttonList' => $buttonList
            ]
        );
        $block = $objectManager->getObject(Edit::class, ['context' => $context, 'registry' => $registry]);
        $block->setLayout($this->createStub(LayoutInterface::class));

        $this->assertCount($hasChildThemes ? 2 : 1, $deleteHandlers);
        $this->assertStringEndsWith("'" . $deleteUrl . "', {data: {}})", end($deleteHandlers));
    }

    public static function childThemesDataProvider(): array
    {
        return [
            'without child themes' => [false],
            'with child themes' => [true],
        ];
    }
}
