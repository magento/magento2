<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Eav\Model\TypeLocator;

use Magento\Catalog\Api\CategoryRepositoryInterface;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Category\Attribute;
use Magento\Catalog\Model\Product;
use Magento\Eav\Model\Config;
use Magento\Eav\Model\Entity\Attribute\Backend\ArrayBackend;
use Magento\Eav\Model\Entity\Attribute\ScopedAttributeInterface;
use Magento\Eav\Model\Entity\Attribute\Set as AttributeSet;
use Magento\Eav\Model\ResourceModel\Entity\Attribute as AttributeResource;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Registry;
use Magento\Framework\Webapi\ServiceInputProcessor;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Save a multiselect custom attribute from web API input
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class MultiselectAttributeInputTest extends TestCase
{
    /**
     * @param bool $asArray
     * @return void
     */
    #[DataProvider('inputFormatDataProvider')]
    #[DbIsolation(true)]
    #[DataFixture('Magento/Catalog/_files/multiselect_attribute.php')]
    public function testSaveProductFromWebapiInput(bool $asArray): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $attribute = $objectManager->get(Config::class)->getAttribute(Product::ENTITY, 'multiselect_attribute');
        $values = array_filter(array_column($attribute->getSource()->getAllOptions(false), 'value'));
        $optionIds = array_slice(array_map('strval', array_values($values)), 0, 2);
        self::assertCount(2, $optionIds);

        $sku = $asArray ? 'multiselect-input-array' : 'multiselect-input-string';
        $this->saveProduct($sku, $asArray ? $optionIds : implode(',', $optionIds));

        $productRepository = $objectManager->get(ProductRepositoryInterface::class);
        $saved = $productRepository->get($sku, false, null, true);
        self::assertSame(
            implode(',', $optionIds),
            $saved->getCustomAttribute('multiselect_attribute')->getValue()
        );
    }

    /**
     * @return void
     */
    #[DbIsolation(true)]
    #[DataFixture('Magento/Catalog/_files/multiselect_attribute.php')]
    public function testUpdateProductWithIntegerZero(): void
    {
        $this->saveProduct('multiselect-input-zero', '4,5');
        $this->saveProduct('multiselect-input-zero', 0);

        $saved = Bootstrap::getObjectManager()->get(ProductRepositoryInterface::class)
            ->get('multiselect-input-zero', false, null, true);
        self::assertSame('0', $saved->getCustomAttribute('multiselect_attribute')->getValue());
    }

    /**
     * @return void
     */
    #[DbIsolation(false)]
    #[DataFixture('Magento/Catalog/_files/multiselect_attribute.php')]
    #[DataFixture('Magento/Store/_files/store.php')]
    public function testFalseRestoresDefaultProductValueInStoreView(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $eavConfig = $objectManager->get(Config::class);
        $attribute = $eavConfig->getAttribute(Product::ENTITY, 'multiselect_attribute');
        $attribute->setIsGlobal(ScopedAttributeInterface::SCOPE_STORE);
        $objectManager->get(AttributeResource::class)->save($attribute);
        $values = array_filter(array_column($attribute->getSource()->getAllOptions(false), 'value'));
        $optionIds = array_slice(array_map('strval', array_values($values)), 0, 3);
        self::assertCount(3, $optionIds);
        $defaultValue = implode(',', array_slice($optionIds, 0, 2));
        $storeValue = $optionIds[2];
        $eavConfig->clear();

        $productRepository = $objectManager->get(ProductRepositoryInterface::class);
        $storeManager = $objectManager->get(StoreManagerInterface::class);
        $currentStore = $storeManager->getStore();
        $storeId = (int)$storeManager->getStore('test')->getId();
        $sku = 'multiselect-input-use-default';

        try {
            $storeManager->setCurrentStore(Store::DEFAULT_STORE_ID);
            $this->saveProduct($sku, $defaultValue);

            $storeManager->setCurrentStore($storeId);
            $product = $productRepository->get($sku, true, $storeId, true);
            $product->setData('multiselect_attribute', $storeValue);
            $productRepository->save($product);

            $product = $productRepository->get($sku, true, $storeId, true);
            self::assertSame($storeValue, $product->getData('multiselect_attribute'));
            $product->setData('multiselect_attribute', false);
            $productRepository->save($product);

            $saved = $productRepository->get($sku, true, $storeId, true);
            self::assertSame($defaultValue, $saved->getData('multiselect_attribute'));
        } finally {
            $storeManager->setCurrentStore($currentStore);
            $registry = $objectManager->get(Registry::class);
            $registry->register('isSecureArea', true);
            try {
                $productRepository->deleteById($sku);
            } finally {
                $registry->unregister('isSecureArea');
            }
        }
    }

    /**
     * @return void
     */
    #[DbIsolation(true)]
    #[DataFixture('Magento/Catalog/_files/multiselect_attribute.php')]
    public function testNestedArrayIsRejected(): void
    {
        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('The value of attribute "multiselect_attribute" is invalid.');

        $this->saveProduct('multiselect-input-nested', [['4', '5']]);
    }

    /**
     * @param bool $asArray
     * @return void
     */
    #[DataProvider('inputFormatDataProvider')]
    #[DbIsolation(true)]
    public function testCreateCategoryFromWebapiInput(bool $asArray): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $eavConfig = $objectManager->get(Config::class);
        $entityType = $eavConfig->getEntityType(Category::ENTITY);
        $attributeSetId = $entityType->getDefaultAttributeSetId();
        $attribute = $objectManager->create(Attribute::class);
        $attribute->setData(
            [
                'entity_type_id' => $entityType->getId(),
                'attribute_code' => 'multiselect_category_attribute',
                'frontend_input' => 'multiselect',
                'frontend_label' => 'Multiselect category attribute',
                'backend_type' => 'varchar',
                'backend_model' => ArrayBackend::class,
                'is_required' => false,
                'is_user_defined' => true,
                'attribute_set_id' => $attributeSetId,
                'attribute_group_id' => $objectManager->get(AttributeSet::class)
                    ->getDefaultGroupId($attributeSetId),
            ]
        );
        $objectManager->get(AttributeResource::class)->save($attribute);
        $eavConfig->clear();

        $input = [
            'category' => [
                'name' => 'Multiselect input',
                'is_active' => true,
                'custom_attributes' => [
                    [
                        'attribute_code' => 'multiselect_category_attribute',
                        'value' => $asArray ? ['13', '14'] : '13,14',
                    ],
                ],
            ],
        ];
        [$category] = $objectManager->get(ServiceInputProcessor::class)
            ->process(CategoryRepositoryInterface::class, 'save', $input);
        $categoryId = $objectManager->get(CategoryRepositoryInterface::class)->save($category)->getId();

        $saved = $objectManager->create(CategoryRepositoryInterface::class)->get($categoryId);
        self::assertSame('13,14', $saved->getData('multiselect_category_attribute'));
    }

    /**
     * Save a product through web API input processing
     *
     * @param string $sku
     * @param mixed $value
     * @return void
     */
    private function saveProduct(string $sku, mixed $value): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $input = [
            'product' => [
                'sku' => $sku,
                'name' => 'Multiselect input',
                'price' => 10,
                'type_id' => 'simple',
                'attribute_set_id' => 4,
                'custom_attributes' => [
                    ['attribute_code' => 'multiselect_attribute', 'value' => $value],
                ],
            ],
        ];
        [$product] = $objectManager->get(ServiceInputProcessor::class)
            ->process(ProductRepositoryInterface::class, 'save', $input);
        $objectManager->get(ProductRepositoryInterface::class)->save($product);
    }

    /**
     * @return array
     */
    public static function inputFormatDataProvider(): array
    {
        return [
            'array of option ids' => [true],
            'comma-separated option ids' => [false],
        ];
    }
}
