<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Catalog\Test\Unit\Block\Product\View;

use Magento\Catalog\Block\Product\Context;
use Magento\Catalog\Block\Product\View\Gallery;
use Magento\Catalog\Helper\Image;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Gallery\ImagesConfigFactoryInterface;
use Magento\Catalog\Model\Product\Image\PlaceholderStoreQuery;
use Magento\Catalog\Model\Product\Image\UrlBuilder;
use Magento\Catalog\Model\Product\Type\AbstractType;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Data\Collection;
use Magento\Framework\DataObject;
use Magento\Framework\Json\EncoderInterface;
use Magento\Framework\Registry;
use Magento\Framework\Stdlib\ArrayUtils;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Store\Model\Store;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class GalleryTest extends TestCase
{
    /**
     * @var Gallery
     */
    protected $model;

    /**
     * @var Context|MockObject
     */
    protected $context;

    /**
     * @var ArrayUtils|MockObject
     */
    protected $arrayUtils;

    /**
     * @var Image|MockObject
     */
    protected $imageHelper;

    /**
     * @var Registry|MockObject
     */
    protected $registry;

    /**
     * @var EncoderInterface|MockObject
     */
    protected $jsonEncoderMock;

    /**
     * @var ImagesConfigFactoryInterface|MockObject
     */
    protected $imagesConfigFactoryMock;

    /**
     * @var Collection|MockObject
     */
    protected $galleryImagesConfigMock;

    /**
     * @var  UrlBuilder|MockObject
     */
    private $urlBuilder;

    /**
     * @var ScopeConfigInterface|MockObject
     */
    private ScopeConfigInterface $_scopeConfig;

    /** @var PlaceholderStoreQuery|MockObject */
    private PlaceholderStoreQuery $placeholderStoreQuery;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->registry = $this->createMock(Registry::class);
        $this->_scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $this->placeholderStoreQuery = $this->createMock(PlaceholderStoreQuery::class);
        $this->context = $this->createConfiguredStub(
            Context::class,
            [
                'getRegistry' => $this->registry,
                'getScopeConfig' => $this->_scopeConfig
            ]
        );

        $this->arrayUtils = $this->createStub(ArrayUtils::class);
        $this->jsonEncoderMock = $this->createStub(EncoderInterface::class);
        $this->imagesConfigFactoryMock = $this->getImagesConfigFactory();
        $this->urlBuilder = $this->createStub(UrlBuilder::class);

        $objectManager = new ObjectManager($this);
        $this->model =  $objectManager->getObject(Gallery::class, [
            'context' => $this->context,
            'arrayUtils' => $this->arrayUtils,
            'jsonEncoder' => $this->jsonEncoderMock,
            'urlBuilder' => $this->urlBuilder,
            'imagesConfigFactory' => $this->imagesConfigFactoryMock,
            'placeholderStoreQuery' => $this->placeholderStoreQuery
        ]);
    }

    /**
     * @return void
     */
    public function testGetGalleryImagesJsonWithLabel(): void
    {
        $this->prepareGetGalleryImagesJsonMocks();
        $this->placeholderStoreQuery->expects(self::once())->method('get')->willReturn('');
        $json = $this->model->getGalleryImagesJson();
        $decodedJson = json_decode($json, true);
        $this->assertEquals('product_page_image_small_url', $decodedJson[0]['thumb']);
        $this->assertEquals('product_page_image_medium_url', $decodedJson[0]['img']);
        $this->assertEquals('product_page_image_large_url', $decodedJson[0]['full']);
        $this->assertEquals('test_label', $decodedJson[0]['caption']);
        $this->assertEquals('2', $decodedJson[0]['position']);
        $this->assertFalse($decodedJson[0]['isMain']);
        $this->assertEquals('test_media_type', $decodedJson[0]['type']);
        $this->assertEquals('test_video_url', $decodedJson[0]['videoUrl']);
    }

    /**
     * @return void
     */
    public function testGetGalleryImagesJsonWithoutLabel(): void
    {
        $this->prepareGetGalleryImagesJsonMocks(false);
        $this->placeholderStoreQuery->expects(self::once())->method('get')->willReturn('');
        $json = $this->model->getGalleryImagesJson();
        $decodedJson = json_decode($json, true);
        $this->assertEquals('test_product_name', $decodedJson[0]['caption']);
    }

    /**
     * Append the store code to gallery URLs only when required.
     *
     * @param string $suffix
     * @return void
     */
    #[DataProvider('storeQueryDataProvider')]
    public function testGetGalleryImagesJsonWithStoreQuery(string $suffix): void
    {
        $this->prepareGetGalleryImagesJsonMocks();
        $store = $this->model->getProduct()->getStore();
        $store->method('getCode')->willReturn('secondview');
        $this->placeholderStoreQuery->expects(self::once())->method('get')
            ->with(self::identicalTo($store))->willReturn($suffix);

        $images = json_decode($this->model->getGalleryImagesJson(), true);

        self::assertSame('product_page_image_small_url' . $suffix, $images[0]['thumb']);
        self::assertSame('product_page_image_medium_url' . $suffix, $images[0]['img']);
        self::assertSame('product_page_image_large_url' . $suffix, $images[0]['full']);
    }

    /**
     * Supply store query conditions and expected suffixes.
     *
     * @return array
     */
    public static function storeQueryDataProvider(): array
    {
        return [
            'different placeholder' => ['?___store=secondview'],
            'same placeholder' => [''],
        ];
    }

    /**
     * @return void
     */
    private function prepareGetGalleryImagesJsonMocks($hasLabel = true): void
    {
        $storeMock = $this->createStub(Store::class);

        $productMock = $this->createStub(Product::class);

        $productTypeMock = $this->createMock(AbstractType::class);
        $productTypeMock->expects($this->any())
            ->method('getStoreFilter')
            ->with($productMock)
            ->willReturn($storeMock);

        $productMock->method('getTypeInstance')->willReturn($productTypeMock);
        $productMock->method('getStore')->willReturn($storeMock);
        $productMock->method('getMediaGalleryImages')
            ->willReturn($this->getImagesCollectionWithPopulatedDataObject($hasLabel));
        $productMock->method('getName')->willReturn('test_product_name');

        $this->registry->expects($this->any())
            ->method('registry')
            ->with('product')
            ->willReturn($productMock);

        $this->imageHelper = $this->createPartialMock(Image::class, ['init', 'setImageFile', 'getUrl']);

        $this->imageHelper->expects($this->any())
            ->method('init')
            ->willReturnMap([
                [$productMock, 'product_page_image_small', [], $this->imageHelper],
                [$productMock, 'product_page_image_medium_no_frame', [], $this->imageHelper],
                [$productMock, 'product_page_image_large_no_frame', [], $this->imageHelper],
            ])
            ->willReturnSelf();
        $this->imageHelper->expects($this->any())
            ->method('setImageFile')
            ->with('test_file')
            ->willReturnSelf();
        $this->urlBuilder
            ->method('getUrl')
            ->willReturnOnConsecutiveCalls(
                'product_page_image_small_url',
                'product_page_image_medium_url',
                'product_page_image_large_url'
            );

        $this->galleryImagesConfigMock->expects($this->exactly(2))
            ->method('getItems')
            ->willReturn($this->getGalleryImagesConfigItems());
    }

    /**
     * @return void
     */
    public function testGetGalleryImages(): void
    {
        $productMock = $this->createStub(Product::class);
        $productTypeMock = $this->createMock(AbstractType::class);
        $productTypeMock->expects(static::once())
            ->method('getStoreFilter')
            ->with($productMock)
            ->willReturn($this->createStub(Store::class));

        $imagesCollection = $this->createConfiguredStub(
            Collection::class,
            ['getIterator' => new \ArrayIterator([new DataObject(['file' => 'test_file'])])]
        );

        $productMock->method('getTypeInstance')->willReturn($productTypeMock);
        $productMock->method('getMediaGalleryImages')->willReturn($imagesCollection);
        $this->registry->expects(static::once())
            ->method('registry')
            ->with('product')
            ->willReturn($productMock);
        $this->galleryImagesConfigMock->expects(static::exactly(1))
            ->method('getItems')
            ->willReturn($this->getGalleryImagesConfigItems());

        $this->placeholderStoreQuery->expects(self::never())->method('get');
        $images = $this->model->getGalleryImages();
        static::assertInstanceOf(Collection::class, $images);
    }

    /**
     * getImagesConfigFactory
     *
     * @return ImagesConfigFactoryInterface
     */
    private function getImagesConfigFactory(): ImagesConfigFactoryInterface
    {
        $this->galleryImagesConfigMock = $this->createConfiguredMock(
            Collection::class,
            ['getIterator' => new \ArrayIterator($this->getGalleryImagesConfigItems())]
        );
        $galleryImagesConfigFactoryMock = $this->createConfiguredStub(
            ImagesConfigFactoryInterface::class,
            ['create' => $this->galleryImagesConfigMock]
        );

        return $galleryImagesConfigFactoryMock;
    }

    /**
     * getGalleryImagesConfigItems
     *
     * @return array
     */
    private function getGalleryImagesConfigItems(): array
    {
        return  [
            new DataObject([
                'image_id' => 'product_page_image_small',
                'data_object_key' => 'small_image_url',
                'json_object_key' => 'thumb'
            ]),
            new DataObject([
                'image_id' => 'product_page_image_medium',
                'data_object_key' => 'medium_image_url',
                'json_object_key' => 'img'
            ]),
            new DataObject([
                'image_id' => 'product_page_image_large',
                'data_object_key' => 'large_image_url',
                'json_object_key' => 'full'
            ])
        ];
    }

    /**
     * @return Collection
     */
    private function getImagesCollectionWithPopulatedDataObject($hasLabel): Collection
    {
        $collectionMock = $this->createStub(Collection::class);

        $items = [
            new DataObject([
                'file' => 'test_file',
                'label' => ($hasLabel ? 'test_label' : ''),
                'position' => '2',
                'media_type' => 'external-test_media_type',
                "video_url" => 'test_video_url'
            ]),
        ];

        $collectionMock->method('getIterator')->willReturn(new \ArrayIterator($items));

        return $collectionMock;
    }
}
