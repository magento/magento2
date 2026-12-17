<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Backend\Test\Unit\Ui\Component\Control;

use Magento\Backend\Ui\Component\Control\DeleteButton;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Escaper;
use Magento\Framework\UrlInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DeleteButtonTest extends TestCase
{
    /**
     * @param mixed $id
     */
    #[DataProvider('missingIdProvider')]
    public function testGetButtonDataReturnsEmptyWhenIdMissing($id): void
    {
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturn($id);
        // Match Escaper: null becomes '', which used to make the missing-ID check always pass.
        $escaper = $this->createStub(Escaper::class);
        $escaper->method('escapeHtml')->willReturnCallback(
            static fn ($value) => $value === null ? '' : (string)$value
        );
        $escaper->method('escapeJs')->willReturnCallback(
            static fn ($value) => $value === null ? '' : (string)$value
        );
        $urlBuilder = $this->createMock(UrlInterface::class);
        $urlBuilder->expects($this->never())->method('getUrl');

        $button = new DeleteButton(
            $request,
            $urlBuilder,
            $escaper,
            'Are you sure?',
            'stock_id',
            'inventory/stock/delete',
            30
        );

        $this->assertSame([], $button->getButtonData());
    }

    /**
     * @return array
     */
    public static function missingIdProvider(): array
    {
        return [
            'null' => [null],
            'empty string' => [''],
        ];
    }

    public function testGetButtonDataReturnsButtonWhenIdPresent(): void
    {
        $data = $this->buttonWithId('5')->getButtonData();

        $this->assertSame('Delete', (string)$data['label']);
        $this->assertSame('delete', $data['class']);
        $this->assertSame(30, $data['sort_order']);
        $this->assertSame(
            "deleteConfirm('Are you sure?', 'http://host/inventory/stock/delete/', {data:{stock_id:5}})",
            $data['on_click']
        );
    }

    public function testGetButtonDataReturnsButtonWhenIdIsZero(): void
    {
        $data = $this->buttonWithId('0')->getButtonData();

        $this->assertNotSame([], $data);
        $this->assertSame(
            "deleteConfirm('Are you sure?', 'http://host/inventory/stock/delete/', {data:{stock_id:0}})",
            $data['on_click']
        );
    }

    /**
     * @param string $id
     * @return DeleteButton
     */
    private function buttonWithId(string $id): DeleteButton
    {
        $request = $this->createStub(RequestInterface::class);
        $request->method('getParam')->willReturn($id);
        $escaper = $this->createStub(Escaper::class);
        $escaper->method('escapeHtml')->willReturnArgument(0);
        $escaper->method('escapeJs')->willReturnArgument(0);
        $urlBuilder = $this->createStub(UrlInterface::class);
        $urlBuilder->method('getUrl')->willReturn('http://host/inventory/stock/delete/');

        return new DeleteButton(
            $request,
            $urlBuilder,
            $escaper,
            'Are you sure?',
            'stock_id',
            'inventory/stock/delete',
            30
        );
    }
}
