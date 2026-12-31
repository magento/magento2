<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Cms\Test\Unit\Block\Adminhtml\Page\Edit;

use Magento\Backend\Block\Widget\Context;
use Magento\Cms\Api\Data\PageInterface;
use Magento\Cms\Api\PageRepositoryInterface;
use Magento\Cms\Block\Adminhtml\Page\Edit\DeleteButton;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Escaper;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\UrlInterface;
use PHPUnit\Framework\TestCase;

class DeleteButtonTest extends TestCase
{
    private const DELETE_URL = 'https://example.com/admin/cms/page/delete/page_id/7/';

    public function testButtonRequiresDeletePermission(): void
    {
        $data = $this->createButton(true)->getButtonData();

        $this->assertEquals(__('Delete Page'), $data['label']);
        $this->assertStringContainsString(self::DELETE_URL, $data['on_click']);
        $this->assertSame('Magento_Cms::page_delete', $data['aclResource']);
    }

    public function testButtonIsNotAvailableForNewPage(): void
    {
        $this->assertSame([], $this->createButton(false)->getButtonData());
    }

    private function createButton(bool $isPageSaved): DeleteButton
    {
        $urlBuilder = $this->createStub(UrlInterface::class);
        $urlBuilder->method('getUrl')->willReturn(self::DELETE_URL);

        $context = $this->createStub(Context::class);
        $context->method('getRequest')->willReturn($this->createStub(RequestInterface::class));
        $context->method('getUrlBuilder')->willReturn($urlBuilder);
        $context->method('getEscaper')->willReturn(new Escaper());

        $pageRepository = $this->createStub(PageRepositoryInterface::class);
        if ($isPageSaved) {
            $page = $this->createStub(PageInterface::class);
            $page->method('getId')->willReturn(7);
            $pageRepository->method('getById')->willReturn($page);
        } else {
            $pageRepository->method('getById')->willThrowException(new NoSuchEntityException());
        }

        return new DeleteButton($context, $pageRepository);
    }
}
