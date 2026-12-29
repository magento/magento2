<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Checkout\Test\Unit\ViewModel\Cart;

use Magento\Checkout\ViewModel\Cart\BlockVisibility;
use Magento\Framework\View\LayoutInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class BlockVisibilityTest extends TestCase
{
    private const BLOCK_NAME = 'checkout.cart.shipping';

    /**
     * @var LayoutInterface|MockObject
     */
    private $layoutMock;

    /**
     * @var BlockVisibility
     */
    private $viewModel;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->layoutMock = $this->createMock(LayoutInterface::class);
        $this->viewModel = new BlockVisibility($this->layoutMock);
    }

    /**
     * A block that is not in the layout has no properties to read and is not displayed.
     *
     * @return void
     */
    public function testIsNotDisplayedWhenBlockIsMissing(): void
    {
        $this->layoutMock->expects($this->once())
            ->method('isBlock')
            ->with(self::BLOCK_NAME)
            ->willReturn(false);
        $this->layoutMock->expects($this->never())->method('getElementProperty');

        $this->assertFalse($this->viewModel->isDisplayed(self::BLOCK_NAME));
    }

    /**
     * @param mixed $display
     * @param bool $expected
     * @return void
     */
    #[DataProvider('displayAttributeDataProvider')]
    public function testIsDisplayedDependsOnDisplayAttribute($display, bool $expected): void
    {
        $this->layoutMock->method('isBlock')->with(self::BLOCK_NAME)->willReturn(true);
        $this->layoutMock->expects($this->once())
            ->method('getElementProperty')
            ->with(self::BLOCK_NAME, 'display')
            ->willReturn($display);

        $this->assertSame($expected, $this->viewModel->isDisplayed(self::BLOCK_NAME));
    }

    /**
     * @return array
     */
    public static function displayAttributeDataProvider(): array
    {
        return [
            'attribute is not set' => [false, true],
            'attribute is null' => [null, true],
            'attribute is empty' => ['', true],
            'display="true"' => ['true', true],
            'display="1"' => ['1', true],
            'display="false"' => ['false', false],
            'display="0"' => ['0', false],
        ];
    }
}
