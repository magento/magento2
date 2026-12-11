<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Catalog\Test\Unit\ViewModel\Product;

use Magento\Catalog\Model\Product\Image\PlaceholderStoreQuery;
use Magento\Catalog\ViewModel\Product\Gallery;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Data\Collection;
use Magento\Framework\DataObject;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class GalleryTest extends TestCase
{
    /** @var ScopeConfigInterface|MockObject */
    private ScopeConfigInterface $scopeConfig;

    /** @var StoreManagerInterface|MockObject */
    private StoreManagerInterface $storeManager;

    /** @var \Magento\Catalog\Block\Product\View\Gallery|MockObject */
    private \Magento\Catalog\Block\Product\View\Gallery $block;

    /**
     * @var Gallery
     */
    private Gallery $galleryViewModel;

    /** @var PlaceholderStoreQuery|MockObject */
    private PlaceholderStoreQuery $placeholderStoreQuery;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $this->placeholderStoreQuery = $this->createMock(PlaceholderStoreQuery::class);
        $this->storeManager = $this->createMock(StoreManagerInterface::class);
        $this->block = $this->createMock(\Magento\Catalog\Block\Product\View\Gallery::class);

        $this->galleryViewModel = new Gallery(
            $this->scopeConfig,
            $this->storeManager,
            $this->block,
            $this->placeholderStoreQuery
        );
    }

    /**
     * @return void
     * @throws NoSuchEntityException
     */
    public function testGetMainProductImageReturnsMainImageMediumUrlWhenFound(): void
    {
        $image1 = $this->createImageMock('https://example.com/img1.jpg');
        $image2 = $this->createImageMock('https://example.com/img2.jpg');

        $galleryImages = $this->createGalleryImagesMock([$image1, $image2], $image1);

        $this->block->expects(self::once())
            ->method('getGalleryImages')
            ->willReturn($galleryImages);

        $this->block->method('isMainImage')
            ->willReturnCallback(function ($image) use ($image2) {
                return $image === $image2;
            });

        $galleryImages->expects(self::never())->method('getFirstItem');

        $store = $this->createStub(StoreInterface::class);
        $this->storeManager->expects(self::once())->method('getStore')->willReturn($store);
        $this->placeholderStoreQuery->expects(self::once())->method('get')
            ->with(self::identicalTo($store))->willReturn('');
        $result = $this->galleryViewModel->getMainProductImage();

        self::assertSame('https://example.com/img2.jpg', $result);
    }

    /**
     * @return void
     * @throws NoSuchEntityException
     */
    public function testGetMainProductImageFallsBackToFirstItemWhenNoMainImageMatches(): void
    {
        $image1 = $this->createImageMock('https://example.com/img1.jpg');
        $image2 = $this->createImageMock('https://example.com/img2.jpg');

        $galleryImages = $this->createGalleryImagesMock([$image1, $image2], $image1);
        $this->block->expects(self::exactly(2))
            ->method('getGalleryImages')
            ->willReturn($galleryImages);

        $this->block->method('isMainImage')->willReturn(false);
        $galleryImages->expects(self::once())
            ->method('getFirstItem')
            ->willReturn($image1);

        $store = $this->createStub(StoreInterface::class);
        $this->storeManager->expects(self::once())->method('getStore')->willReturn($store);
        $this->placeholderStoreQuery->expects(self::once())->method('get')
            ->with(self::identicalTo($store))->willReturn('');
        $result = $this->galleryViewModel->getMainProductImage();

        self::assertSame('https://example.com/img1.jpg', $result);
    }

    /**
     * @return void
     * @throws NoSuchEntityException
     */
    public function testGetMainProductImageAppendsStoreCodeWhenStoreInUrlEnabled(): void
    {
        $image = $this->createImageMock('https://example.com/img.jpg');
        $galleryImages = $this->createGalleryImagesMock([$image], $image);
        $galleryImages->expects(self::never())->method('getFirstItem');

        $this->block->expects(self::once())
            ->method('getGalleryImages')
            ->willReturn($galleryImages);

        $this->block->expects(self::once())
            ->method('isMainImage')
            ->with($image)
            ->willReturn(true);

        $store = $this->createStub(StoreInterface::class);
        $store->method('getCode')->willReturn('secondview');

        $this->storeManager->expects(self::once())
            ->method('getStore')
            ->willReturn($store);

        $this->placeholderStoreQuery->expects(self::once())->method('get')
            ->with(self::identicalTo($store))->willReturn('?___store=secondview');
        $result = $this->galleryViewModel->getMainProductImage();

        self::assertSame('https://example.com/img.jpg?___store=secondview', $result);
    }

    /**
     * Keep the main image URL unchanged when placeholders match.
     *
     * @return void
     */
    public function testGetMainProductImageOmitsStoreCodeWhenPlaceholderMatches(): void
    {
        $image = $this->createImageMock('https://example.com/img.jpg');
        $galleryImages = $this->createGalleryImagesMock([$image], $image);
        $galleryImages->expects(self::never())->method('getFirstItem');
        $this->block->expects(self::once())->method('getGalleryImages')->willReturn($galleryImages);
        $this->block->method('isMainImage')->with($image)->willReturn(true);
        $store = $this->createStub(StoreInterface::class);
        $store->method('getCode')->willReturn('secondview');
        $this->storeManager->expects(self::once())->method('getStore')->willReturn($store);
        $this->placeholderStoreQuery->expects(self::once())->method('get')
            ->with(self::identicalTo($store))->willReturn('');

        self::assertSame('https://example.com/img.jpg', $this->galleryViewModel->getMainProductImage());
    }

    /**
     * Create image mock object
     *
     * @param string $mediumUrl
     * @return DataObject|MockObject
     * @throws Exception
     */
    private function createImageMock(string $mediumUrl): DataObject|MockObject
    {
        $image = $this->createStub(DataObject::class);
        $image->method('getData')->willReturnMap([['medium_image_url', null, $mediumUrl]]);

        return $image;
    }

    /**
     * Create image collection mock object
     *
     * @param array $items
     * @param DataObject|MockObject $firstItem
     * @return MockObject
     * @throws Exception
     */
    private function createGalleryImagesMock(array $items, DataObject|MockObject $firstItem): MockObject
    {
        $galleryImages = $this->createMock(Collection::class);
        $galleryImages->method('getItems')->willReturn($items);
        $galleryImages->method('getFirstItem')->willReturn($firstItem);

        return $galleryImages;
    }
}
