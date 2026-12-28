<?php
/**
 * Copyright 2017 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Tax\Test\Unit\Model\System\Message\Notification;

use Magento\Framework\TestFramework\Unit\Helper\MockCreationTrait;
use Magento\Framework\UrlInterface;
use Magento\Store\Api\Data\WebsiteInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Tax\Model\Config as TaxConfig;
use Magento\Tax\Model\System\Message\Notification\DiscountErrors as DiscountErrorsNotification;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Test class for @see \Magento\Tax\Model\System\Message\Notification\DiscountErrors
 */
class DiscountErrorsTest extends TestCase
{
    use MockCreationTrait;

    /**
     * @var DiscountErrorsNotification
     */
    private $discountErrorsNotification;

    /**
     * @var StoreManagerInterface|MockObject
     */
    private $storeManagerMock;

    /**
     * @var UrlInterface|MockObject
     */
    private $urlBuilderMock;

    /**
     * @var TaxConfig|MockObject
     */
    private $taxConfigMock;

    protected function setUp(): void
    {
        parent::setUp();

        $websiteMock = $this->createMock(WebsiteInterface::class);
        $websiteMock->expects($this->any())->method('getName')->willReturn('testWebsiteName');
        $storeMock = $this->createPartialMockWithReflection(
            Store::class,
            ['getWebsite', 'getName']
        );
        $storeMock->expects($this->any())->method('getName')->willReturn('testStoreName');
        $storeMock->expects($this->any())->method('getWebsite')->willReturn($websiteMock);
        $this->storeManagerMock = $this->createMock(StoreManagerInterface::class);
        $this->storeManagerMock->expects($this->any())->method('getStores')->willReturn([$storeMock]);

        $this->urlBuilderMock = $this->createMock(UrlInterface::class);
        $this->taxConfigMock = $this->createMock(TaxConfig::class);
        $this->discountErrorsNotification = new DiscountErrorsNotification(
            $this->storeManagerMock,
            $this->urlBuilderMock,
            $this->taxConfigMock
        );
    }

    public function testIsDisplayed(): void
    {
        $this->taxConfigMock->expects($this->any())->method('applyTaxAfterDiscount')->willReturn(false);
        $this->taxConfigMock->expects($this->any())->method('isWrongDiscountSettingsIgnored')->willReturn(false);
        $this->assertTrue($this->discountErrorsNotification->isDisplayed());
    }

    public function testIsDisplayedIgnoreWrongConfiguration(): void
    {
        $this->storeManagerMock->expects($this->never())->method('getStores');
        $this->storeManagerMock->expects($this->never())->method('getWebsites');
        $this->taxConfigMock->expects($this->any())->method('applyTaxAfterDiscount')->willReturn(false);
        $this->taxConfigMock->expects($this->exactly(2))->method('isWrongDiscountSettingsIgnored')->willReturn(true);
        $this->assertFalse($this->discountErrorsNotification->isDisplayed());
        $this->assertSame('', $this->discountErrorsNotification->getText());
    }

    public function testGetText(): void
    {
        $this->taxConfigMock->expects($this->any())->method('applyTaxAfterDiscount')->willReturn(false);
        $this->taxConfigMock->expects($this->any())->method('isWrongDiscountSettingsIgnored')->willReturn(false);
        $this->urlBuilderMock->expects($this->any())
            ->method('getUrl')
            ->with('tax/tax/ignoreTaxNotification', ['section' => 'discount'])
            ->willReturn('http://example.com');
        $this->discountErrorsNotification->isDisplayed();
        $this->assertEquals(
            '<strong>With customer tax applied “Before Discount”, the final discount calculation may not match '
            . 'customers’ expectations. </strong><p>Store(s) affected: testWebsiteName (testStoreName)'
            . '</p><p>Click on the link to <a href="http://example.com">ignore this notification</a></p>',
            $this->discountErrorsNotification->getText()
        );
    }

    /**
     * The website-scoped discount setting must be evaluated once per website.
     */
    public function testSettingsEvaluatedOncePerWebsite(): void
    {
        $websiteId = 1;
        $website = $this->createMock(WebsiteInterface::class);
        $website->expects($this->any())->method('getName')->willReturn('testWebsiteName');
        $storeMocks = [];
        foreach (['storeA', 'storeB', 'storeC'] as $storeName) {
            $store = $this->createPartialMockWithReflection(
                Store::class,
                ['getWebsiteId', 'getWebsite', 'getName']
            );
            $store->expects($this->once())->method('getWebsiteId')->willReturn($websiteId);
            $store->expects($this->once())->method('getWebsite')->willReturn($website);
            $store->expects($this->once())->method('getName')->willReturn($storeName);
            $storeMocks[] = $store;
        }
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->expects($this->once())->method('getStores')->willReturn($storeMocks);
        $taxConfig = $this->createMock(TaxConfig::class);
        $taxConfig->expects($this->once())->method('isWrongDiscountSettingsIgnored')->willReturn(false);
        $taxConfig->expects($this->once())->method('applyTaxAfterDiscount')->willReturn(false);
        $notification = new DiscountErrorsNotification($storeManager, $this->urlBuilderMock, $taxConfig);
        $this->assertTrue($notification->isDisplayed());
    }
}
