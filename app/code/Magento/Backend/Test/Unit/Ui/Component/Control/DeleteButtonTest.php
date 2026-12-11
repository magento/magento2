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
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class DeleteButtonTest extends TestCase
{
    /**
     * @var RequestInterface|MockObject
     */
    private $request;

    /**
     * @var UrlInterface|MockObject
     */
    private $urlBuilder;

    /**
     * @var DeleteButton
     */
    private $deleteButton;

    protected function setUp(): void
    {
        $this->request = $this->createMock(RequestInterface::class);
        $this->urlBuilder = $this->createMock(UrlInterface::class);
        $this->deleteButton = new DeleteButton(
            $this->request,
            $this->urlBuilder,
            new Escaper(),
            'Are you sure you want to delete this stock?',
            'stock_id',
            'inventory/stock/delete',
            20
        );
    }

    /**
     * A form for a new record has no ID, so it must not offer to delete one.
     *
     * @param string|null $id
     */
    #[DataProvider('missingIdDataProvider')]
    public function testGetButtonDataReturnsNoButtonWithoutId(?string $id): void
    {
        $this->request->method('getParam')->with('stock_id')->willReturn($id);
        $this->urlBuilder->expects($this->never())->method('getUrl');

        $this->assertSame([], $this->deleteButton->getButtonData());
    }

    /**
     * @return array
     */
    public static function missingIdDataProvider(): array
    {
        return [
            'no parameter' => [null],
            'empty parameter' => [''],
        ];
    }

    public function testGetButtonDataReturnsDeleteButtonForExistingRecord(): void
    {
        $this->request->method('getParam')->with('stock_id')->willReturn('5');
        $this->urlBuilder->method('getUrl')
            ->with('inventory/stock/delete')
            ->willReturn('https://example.com/admin/inventory/stock/delete/');

        $data = $this->deleteButton->getButtonData();

        $this->assertSame('Delete', (string)$data['label']);
        $this->assertSame('delete', $data['class']);
        $this->assertSame(20, $data['sort_order']);
        $this->assertSame(
            "deleteConfirm('Are\\u0020you\\u0020sure\\u0020you\\u0020want\\u0020to\\u0020delete\\u0020this"
            . "\\u0020stock\\u003F', 'https://example.com/admin/inventory/stock/delete/', {data:{stock_id:5}})",
            $data['on_click']
        );
    }
}
