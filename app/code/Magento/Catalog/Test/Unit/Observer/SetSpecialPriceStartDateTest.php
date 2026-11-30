<?php
/**
 * Copyright 2020 Adobe
 * All Rights Reserved.
 */

declare(strict_types=1);

namespace Magento\Catalog\Test\Unit\Observer;

use Magento\Catalog\Model\Product;
use Magento\Catalog\Observer\SetSpecialPriceStartDate;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\Stdlib\DateTime\Timezone;
use Magento\Framework\TestFramework\Unit\Helper\MockCreationTrait;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit test for \Magento\Catalog\Observer\SetSpecialPriceStartDate
 */
class SetSpecialPriceStartDateTest extends TestCase
{
    use MockCreationTrait;
    /**
     * Testable Object
     *
     * @var SetSpecialPriceStartDate
     */
    private $observer;

    /**
     * @var ObjectManager
     */
    private $objectManager;

    /**
     * @var Observer|MockObject
     */
    private $observerMock;

    /**
     * @var Event|MockObject
     */
    private $eventMock;

    /**
     * @var Product|MockObject
     */
    private $productMock;

    /**
     * @var Timezone|MockObject
     */
    private $timezone;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->objectManager = new ObjectManager($this);
        $this->observerMock = $this->createMock(Observer::class);
        $this->timezone = $this->createMock(Timezone::class);

        $this->eventMock = $this->createPartialMockWithReflection(
            Event::class,
            ['setProductMock', 'getProduct']
        );
        $eventProduct = null;
        $this->eventMock->method('setProductMock')->willReturnCallback(function ($product) use (&$eventProduct) {
            $eventProduct = $product;
        });
        $this->eventMock->method('getProduct')->willReturnCallback(function () use (&$eventProduct) {
            return $eventProduct;
        });

        $this->productMock = $this->createPartialMock(
            Product::class,
            ['getSpecialPrice', 'getSpecialFromDate', 'setData']
        );

        $this->observer = $this->objectManager->getObject(
            SetSpecialPriceStartDate::class,
            [
                'localeDate' => $this->timezone
            ]
        );
    }

    /**
     * An empty start date uses the earliest store-view date, not the default timezone.
     */
    public function testExecuteModifySpecialFromDate(): void
    {
        $laterStore = $this->createMock(Store::class);
        $earlierStore = $this->createMock(Store::class);
        $storeManager = $this->createMock(StoreManagerInterface::class);
        $storeManager->method('getStores')->willReturn([$laterStore, $earlierStore]);

        $this->timezone->expects($this->exactly(2))
            ->method('scopeDate')
            ->willReturnCallback(function ($store) use ($laterStore) {
                $day = $store === $laterStore ? '2026-01-02' : '2026-01-01';
                return new \DateTime($day . ' 00:00:00');
            });
        $this->timezone->expects($this->never())->method('date');

        $this->observer = $this->objectManager->getObject(
            SetSpecialPriceStartDate::class,
            [
                'localeDate' => $this->timezone,
                'storeManager' => $storeManager,
            ]
        );

        $this->observerMock
            ->expects($this->once())
            ->method('getEvent')
            ->willReturn($this->eventMock);
        $this->eventMock->setProductMock($this->productMock);

        $this->productMock->expects($this->once())->method('getSpecialPrice')->willReturn(15);
        $this->productMock->expects($this->once())->method('getSpecialFromDate')->willReturn(null);
        $this->productMock->expects($this->once())
            ->method('setData')
            ->with('special_from_date', '2026-01-01 00:00:00');

        $this->observer->execute($this->observerMock);
    }

    /**
     * Test observer doesn't modify special_from_date when it's already set
     */
    public function testExecuteDoesNotModifyExistingSpecialFromDate(): void
    {
        $specialPrice = 15;
        $existingSpecialFromDate = '2023-01-01 00:00:00';

        $this->observerMock
            ->expects($this->once())
            ->method('getEvent')
            ->willReturn($this->eventMock);

        $this->eventMock->setProductMock($this->productMock);

        $this->productMock
            ->expects($this->once())
            ->method('getSpecialPrice')
            ->willReturn($specialPrice);

        $this->productMock
            ->expects($this->once())
            ->method('getSpecialFromDate')
            ->willReturn($existingSpecialFromDate);

        $this->productMock
            ->expects($this->never())
            ->method('setData');

        $this->timezone
            ->expects($this->never())
            ->method('date');

        $this->observer->execute($this->observerMock);
    }

    /**
     * Test observer doesn't set special_from_date when special price is not set
     */
    public function testExecuteDoesNotSetSpecialFromDateWithoutSpecialPrice(): void
    {
        $specialPrice = null;

        $this->observerMock
            ->expects($this->once())
            ->method('getEvent')
            ->willReturn($this->eventMock);

        $this->eventMock->setProductMock($this->productMock);

        $this->productMock
            ->expects($this->once())
            ->method('getSpecialPrice')
            ->willReturn($specialPrice);

        $this->productMock
            ->expects($this->never())
            ->method('getSpecialFromDate');

        $this->productMock
            ->expects($this->never())
            ->method('setData');

        $this->observer->execute($this->observerMock);
    }
}
