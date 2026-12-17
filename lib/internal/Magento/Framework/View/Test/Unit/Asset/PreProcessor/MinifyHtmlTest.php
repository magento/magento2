<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\View\Test\Unit\Asset\PreProcessor;

use Magento\Framework\App\State;
use Magento\Framework\Code\Minifier\AdapterInterface;
use Magento\Framework\View\Asset\ConfigInterface;
use Magento\Framework\View\Asset\PreProcessor\Chain;
use Magento\Framework\View\Asset\PreProcessor\MinifyHtml;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

/**
 * Unit test for Magento\Framework\View\Asset\PreProcessor\MinifyHtml
 */
class MinifyHtmlTest extends TestCase
{
    /**
     * @var AdapterInterface|MockObject
     */
    private $adapterMock;

    /**
     * @var ConfigInterface&Stub
     */
    private $assetConfigMock;

    /**
     * @var State&Stub
     */
    private $appStateMock;

    /**
     * @var Chain|MockObject
     */
    private $chainMock;

    /**
     * @var MinifyHtml
     */
    private $model;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->adapterMock = $this->createMock(AdapterInterface::class);
        $this->assetConfigMock = $this->createStub(ConfigInterface::class);
        $this->appStateMock = $this->createStub(State::class);
        $this->chainMock = $this->createMock(Chain::class);

        $this->model = new MinifyHtml($this->adapterMock, $this->assetConfigMock, $this->appStateMock);
    }

    /**
     * @return void
     */
    public function testProcessMinifiesContentWhenEnabled(): void
    {
        $this->appStateMock->method('getMode')->willReturn(State::MODE_PRODUCTION);
        $this->assetConfigMock->method('isMinifyHtml')->willReturn(true);
        $this->chainMock->method('getContent')->willReturn("<div>\n    <span></span>\n</div>");
        $this->adapterMock->expects($this->once())
            ->method('minify')
            ->with("<div>\n    <span></span>\n</div>")
            ->willReturn('<div> <span></span> </div>');
        $this->chainMock->expects($this->once())
            ->method('setContent')
            ->with('<div> <span></span> </div>');

        $this->model->process($this->chainMock);
    }

    /**
     * @param string $mode
     * @param bool $isMinifyHtml
     * @return void
     */
    #[DataProvider('skippedDataProvider')]
    public function testProcessSkipsMinification(string $mode, bool $isMinifyHtml): void
    {
        $this->appStateMock->method('getMode')->willReturn($mode);
        $this->assetConfigMock->method('isMinifyHtml')->willReturn($isMinifyHtml);
        $this->adapterMock->expects($this->never())->method('minify');
        $this->chainMock->expects($this->never())->method('setContent');

        $this->model->process($this->chainMock);
    }

    /**
     * @return array
     */
    public static function skippedDataProvider(): array
    {
        return [
            'developer mode with minification enabled' => [State::MODE_DEVELOPER, true],
            'production mode with minification disabled' => [State::MODE_PRODUCTION, false],
            'default mode with minification disabled' => [State::MODE_DEFAULT, false],
        ];
    }
}
