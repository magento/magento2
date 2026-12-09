<?php
/**
 * Copyright 2018 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Catalog\Test\Unit\Block\Product;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Api\Data\StoreInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Magento\Catalog\Block\Product\Image;
use Magento\Catalog\Block\Product\ImageFactory;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Image\ParamsBuilder;
use Magento\Catalog\Model\Product\Image\PlaceholderStoreQuery;
use Magento\Catalog\Model\View\Asset\Image as ViewAssetImage;
use Magento\Catalog\Model\View\Asset\ImageFactory as ViewAssetImageFactory;
use Magento\Catalog\Model\View\Asset\PlaceholderFactory;
use Magento\Framework\Config\View;
use Magento\Framework\ObjectManager\ObjectManager;
use Magento\Framework\View\ConfigInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class ImageFactoryTest extends TestCase
{
    /** @var  ParamsBuilder|MockObject */
    private $paramsBuilder;

    /** @var  View|MockObject */
    private $viewConfig;

    /** @var  ObjectManager|MockObject */
    private $objectManager;

    /**
     * @var ImageFactory|MockObject
     */
    private $model;

    /**
     * @var ViewAssetImageFactory|MockObject
     */
    private $viewAssetImageFactory;

    /**
     * @var ScopeConfigInterface|MockObject
     */
    private ScopeConfigInterface $scopeConfig;

    /** @var PlaceholderStoreQuery|MockObject */
    private PlaceholderStoreQuery $placeholderStoreQuery;

    protected function setUp(): void
    {
        $this->viewConfig = $this->createStub(View::class);
        $configInterface = $this->createStub(ConfigInterface::class);
        $configInterface->method('getViewConfig')->willReturn($this->viewConfig);
        $this->viewAssetImageFactory = $this->createStub(ViewAssetImageFactory::class);
        $this->paramsBuilder = $this->createStub(ParamsBuilder::class);
        $this->objectManager = $this->createMock(ObjectManager::class);
        $this->scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $this->placeholderStoreQuery = $this->createMock(PlaceholderStoreQuery::class);
        $objectManager = new \Magento\Framework\TestFramework\Unit\Helper\ObjectManager($this);
        $this->model = $objectManager->getObject(
            ImageFactory::class,
            [
                'objectManager' => $this->objectManager,
                'presentationConfig' => $configInterface,
                'viewAssetImageFactory' => $this->viewAssetImageFactory,
                'viewAssetPlaceholderFactory' => $this->createStub(PlaceholderFactory::class),
                'imageParamsBuilder' => $this->paramsBuilder,
                'scopeConfig' => $this->scopeConfig,
                'placeholderStoreQuery' => $this->placeholderStoreQuery
            ]
        );
    }

    /**
     * @param array $data
     */
    #[DataProvider('createDataProvider')]
    public function testCreate($data, $expected)
    {
        $product = $this->createStub(Product::class);
        $product->method('getStore')->willReturn($this->createStub(StoreInterface::class));
        $product->method('getName')->willReturn($data['product']['name']);
        $product->method('getData')->willReturnOnConsecutiveCalls(
            $data['product']['image_type'],
            $data['product']['image_type_label']
        );
        $imageBlock = $this->createStub(Image::class);
        $this->viewConfig->method('getMediaAttributes')->willReturn($data['viewImageConfig']);
        $this->viewConfig->method('getVarValue')->willReturn($data['frame']);
        $this->viewAssetImageFactory->method('create')->willReturn(
            $viewAssetImage = $this->createStub(ViewAssetImage::class)
        );
        $this->paramsBuilder->method('build')->willReturn($data['imageParamsBuilder']);
        $viewAssetImage->method('getUrl')->willReturn($data['url']);

        $this->objectManager->expects(self::once())
            ->method('create')
            ->with(Image::class, $expected)
            ->willReturn($imageBlock);
        $this->placeholderStoreQuery->expects(self::once())->method('get')->willReturn('');
        $actual = $this->model->create($product, 'image_id', $data['custom_attributes']);
        self::assertInstanceOf(Image::class, $actual);
    }

    /**
     * Append the store code only when the placeholder requires store resolution.
     *
     * @param string $suffix
     * @param string $expectedUrl
     * @return void
     */
    #[DataProvider('storeQueryDataProvider')]
    public function testCreateWithStoreQuery(string $suffix, string $expectedUrl): void
    {
        $testData = self::getTestDataWithoutAttributes();
        $data = $testData['data'];
        $expected = $testData['expected'];
        $expected['data']['image_url'] = $expectedUrl;
        $product = $this->createStub(Product::class);
        $product->method('getData')->willReturnMap([
            ['image_type', null, 'test_image_path'],
            ['image_type_label', null, 'test_image_label']
        ]);
        $store = $this->createStub(StoreInterface::class);
        $store->method('getCode')->willReturn('secondview');
        $product->method('getStore')->willReturn($store);
        $this->viewConfig->method('getMediaAttributes')->willReturn($data['viewImageConfig']);
        $this->paramsBuilder->method('build')->willReturn($data['imageParamsBuilder']);
        $asset = $this->createStub(ViewAssetImage::class);
        $asset->method('getUrl')->willReturn($data['url']);
        $this->viewAssetImageFactory->method('create')->willReturn($asset);
        $this->placeholderStoreQuery->expects(self::once())->method('get')
            ->with(self::identicalTo($store))->willReturn($suffix);
        $imageBlock = $this->createStub(Image::class);
        $this->objectManager->expects(self::once())->method('create')
            ->with(Image::class, $expected)->willReturn($imageBlock);

        self::assertSame($imageBlock, $this->model->create($product, 'image_id', []));
    }

    /**
     * Supply store query conditions and expected URLs.
     *
     * @return array
     */
    public static function storeQueryDataProvider(): array
    {
        return [
            'different placeholder' => ['?___store=secondview', 'test_url_1?___store=secondview'],
            'same placeholder' => ['', 'test_url_1'],
        ];
    }

    /**
     * @return array
     */
    public static function createDataProvider(): array
    {
        return [
            self::getTestDataWithoutAttributes(),
            self::getTestDataWithAttributes(),
            self::getTestDataWithoutDimensions()
        ];
    }

    /**
     * @return array
     */
    private static function getTestDataWithoutAttributes(): array
    {
        return [
            'data' => [
                'viewImageConfig' => [
                    'width' => 100,
                    'height' => 100,
                    'constrain_only' => false,
                    'aspect_ratio' => false,
                    'frame' => false,
                    'transparency' => false,
                    'background' => '255,255,255',
                    'type' => 'image_type' //thumbnail,small_image,image,swatch_image,swatch_thumb
                ],
                'imageParamsBuilder' => [
                    'image_width' => 100,
                    'image_height' => 100,
                    'constrain_only' => false,
                    'keep_aspect_ratio' => false,
                    'keep_frame' => false,
                    'keep_transparency' => false,
                    'background' => '255,255,255',
                    'image_type' => 'image_type', //thumbnail,small_image,image,swatch_image,swatch_thumb
                    'quality' => 80, // <===
                    'angle' => null // <===
                ],
                'product' => [
                    'image_type_label' => 'test_image_label',
                    'name' => 'test_product_name',
                    'image_type' => 'test_image_path'
                ],
                'url' => 'test_url_1',
                'frame' => 'test_frame',
                'custom_attributes' => [],
            ],
            'expected' => [
                'data' => [
                    'template' => 'Magento_Catalog::product/image_with_borders.phtml',
                    'image_url' => 'test_url_1',
                    'width' => 100,
                    'height' => 100,
                    'label' => 'test_image_label',
                    'ratio' => 1,
                    'custom_attributes' => [],
                    'product_id' => null,
                    'class' => 'product-image-photo'
                ],
            ],
        ];
    }

    /**
     * @return array
     */
    private static function getTestDataWithAttributes(): array
    {
        return [
            'data' => [
                'viewImageConfig' => [
                    'width' => 100,
                    'height' => 50, // <===
                    'constrain_only' => false,
                    'aspect_ratio' => false,
                    'frame' => true, // <===
                    'transparency' => false,
                    'background' => '255,255,255',
                    'type' => 'image_type' //thumbnail,small_image,image,swatch_image,swatch_thumb
                ],
                'imageParamsBuilder' => [
                    'image_width' => 100,
                    'image_height' => 50,
                    'constrain_only' => false,
                    'keep_aspect_ratio' => false,
                    'keep_frame' => true,
                    'keep_transparency' => false,
                    'background' => '255,255,255',
                    'image_type' => 'image_type', //thumbnail,small_image,image,swatch_image,swatch_thumb
                    'quality' => 80,
                    'angle' => null
                ],
                'product' => [
                    'image_type_label' => null, // <==
                    'name' => 'test_product_name',
                    'image_type' => 'test_image_path'
                ],
                'url' => 'test_url_2',
                'frame' => 'test_frame',
                'custom_attributes' => [
                    'name_1' => 'value_1',
                    'name_2' => 'value_2',
                    'class' => 'my-class'
                ],
            ],
            'expected' => [
                'data' => [
                    'template' => 'Magento_Catalog::product/image_with_borders.phtml',
                    'image_url' => 'test_url_2',
                    'width' => 100,
                    'height' => 50,
                    'label' => 'test_product_name',
                    'ratio' => 0.5, // <==
                    'custom_attributes' => [
                        'name_1' => 'value_1',
                        'name_2' => 'value_2',
                    ],
                    'product_id' => null,
                    'class' => 'my-class'
                ],
            ],
        ];
    }

    /**
     * @return array
     */
    private static function getTestDataWithoutDimensions(): array
    {
        $data = self::getTestDataWithoutAttributes();

        $data['data']['imageParamsBuilder']['image_width'] = null;
        $data['data']['imageParamsBuilder']['image_height'] = null;

        $data['expected']['data']['width'] = null;
        $data['expected']['data']['height'] = null;
        $data['expected']['data']['ratio'] = 1.0;

        return $data;
    }
}
