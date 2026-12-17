<?php
/**
 * Copyright 2018 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Catalog\Test\Unit\Block\Product;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\Store;
use PHPUnit\Framework\Attributes\DataProvider;
use Magento\Catalog\Block\Product\Image;
use Magento\Catalog\Block\Product\ImageFactory;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Image\ParamsBuilder;
use Magento\Catalog\Model\View\Asset\Image as ViewAssetImage;
use Magento\Catalog\Model\View\Asset\ImageFactory as ViewAssetImageFactory;
use Magento\Catalog\Model\View\Asset\Placeholder;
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

    /**
     * @var PlaceholderFactory|MockObject
     */
    private $viewAssetPlaceholderFactory;

    protected function setUp(): void
    {
        $this->viewConfig = $this->createMock(View::class);
        $configInterface = $this->createMock(ConfigInterface::class);
        $configInterface->method('getViewConfig')->willReturn($this->viewConfig);
        $this->viewAssetImageFactory = $this->createMock(ViewAssetImageFactory::class);
        $this->viewAssetPlaceholderFactory = $this->createMock(PlaceholderFactory::class);
        $this->paramsBuilder = $this->createMock(ParamsBuilder::class);
        $this->objectManager = $this->createMock(ObjectManager::class);
        $this->scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $objectManager = new \Magento\Framework\TestFramework\Unit\Helper\ObjectManager($this);
        $this->model = $objectManager->getObject(
            ImageFactory::class,
            [
                'objectManager' => $this->objectManager,
                'presentationConfig' => $configInterface,
                'viewAssetImageFactory' => $this->viewAssetImageFactory,
                'viewAssetPlaceholderFactory' => $this->viewAssetPlaceholderFactory,
                'imageParamsBuilder' => $this->paramsBuilder,
                'scopeConfig' => $this->scopeConfig
            ]
        );
    }

    /**
     * @param array $data
     */
    #[DataProvider('createDataProvider')]
    public function testCreate($data, $expected)
    {
        $product = $this->createMock(Product::class);
        $product->method('getName')->willReturn($data['product']['name']);
        $product->method('getData')->willReturnOnConsecutiveCalls(
            $data['product']['image_type'],
            $data['product']['image_type_label']
        );
        $imageBlock = $this->createMock(Image::class);
        $this->viewConfig->method('getMediaAttributes')->willReturn($data['viewImageConfig']);
        $this->viewConfig->method('getVarValue')->willReturn($data['frame']);
        $this->viewAssetImageFactory->method('create')->willReturn(
            $viewAssetImage = $this->createMock(ViewAssetImage::class)
        );
        $this->paramsBuilder->method('build')->willReturn($data['imageParamsBuilder']);
        $viewAssetImage->method('getUrl')->willReturn($data['url']);

        $this->objectManager->expects(self::once())
            ->method('create')
            ->with(Image::class, $expected)
            ->willReturn($imageBlock);
        $this->scopeConfig->expects(self::once())
            ->method('isSetFlag')
            ->with(Store::XML_PATH_STORE_IN_URL)
            ->willReturn(true);
        $product->expects(self::never())->method('getStore');
        $actual = $this->model->create($product, 'image_id', $data['custom_attributes']);
        self::assertInstanceOf(Image::class, $actual);
    }

    /**
     * Placeholder image URL must keep the store parameter only when store codes are added to URLs
     *
     * @param string|null $imagePath
     * @param bool $isStoreCodeInUrl
     * @param string $expectedUrl
     * @return void
     */
    #[DataProvider('createPlaceholderDataProvider')]
    public function testCreatePlaceholder(?string $imagePath, bool $isStoreCodeInUrl, string $expectedUrl): void
    {
        $data = self::getTestDataWithoutAttributes();
        $expected = $data['expected'];
        $expected['data']['image_url'] = $expectedUrl;

        $store = $this->createMock(Store::class);
        $store->method('getCode')->willReturn('second_store');
        $product = $this->createMock(Product::class);
        $product->method('getName')->willReturn($data['data']['product']['name']);
        $product->method('getData')->willReturnOnConsecutiveCalls(
            $imagePath,
            $data['data']['product']['image_type_label']
        );
        $product->expects($isStoreCodeInUrl ? self::once() : self::never())
            ->method('getStore')
            ->willReturn($store);

        $this->viewConfig->method('getMediaAttributes')->willReturn($data['data']['viewImageConfig']);
        $this->paramsBuilder->method('build')->willReturn($data['data']['imageParamsBuilder']);

        $placeholder = $this->createMock(Placeholder::class);
        $placeholder->method('getUrl')->willReturn('placeholder_url');
        $this->viewAssetPlaceholderFactory->expects(self::once())
            ->method('create')
            ->with(['type' => 'image_type'])
            ->willReturn($placeholder);
        $this->viewAssetImageFactory->expects(self::never())->method('create');

        $this->scopeConfig->expects(self::once())
            ->method('isSetFlag')
            ->with(Store::XML_PATH_STORE_IN_URL)
            ->willReturn($isStoreCodeInUrl);
        $this->objectManager->expects(self::once())
            ->method('create')
            ->with(Image::class, $expected)
            ->willReturn($this->createMock(Image::class));

        self::assertInstanceOf(Image::class, $this->model->create($product, 'image_id'));
    }

    /**
     * @return array
     */
    public static function createPlaceholderDataProvider(): array
    {
        return [
            'no image, store code in URL' => [null, true, 'placeholder_url?___store=second_store'],
            'no_selection, store code in URL' => ['no_selection', true, 'placeholder_url?___store=second_store'],
            'no image, store code not in URL' => [null, false, 'placeholder_url'],
            'no_selection, store code not in URL' => ['no_selection', false, 'placeholder_url'],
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
