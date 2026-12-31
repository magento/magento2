<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CatalogGraphQl\DataProvider\Product\LayeredNavigation;

use Magento\Catalog\Test\Fixture\SelectAttribute as SelectAttributeFixture;
use Magento\Customer\Api\CustomerMetadataInterface;
use Magento\Eav\Model\Config;
use Magento\Store\Model\Store;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Test for attribute options of the layered navigation
 */
class AttributeOptionProviderTest extends TestCase
{
    /**
     * Options of a customer attribute must not be added to the product attribute with the same code
     */
    #[
        DataFixture(
            SelectAttributeFixture::class,
            ['attribute_code' => 'gender', 'options' => ['Men', 'Women']],
            'gender'
        ),
    ]
    public function testGetOptionsReturnsOnlyProductAttributeOptions(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $productAttribute = DataFixtureStorageManager::getStorage()->get('gender');
        $productOptionIds = [(int) $productAttribute->getData('Men'), (int) $productAttribute->getData('Women')];
        $customerOptions = $objectManager->get(Config::class)
            ->getAttribute(CustomerMetadataInterface::ENTITY_TYPE_CUSTOMER, 'gender')
            ->getSource()
            ->getAllOptions(false);
        $customerOptionIds = array_map('intval', array_column($customerOptions, 'value'));
        $this->assertNotEmpty($customerOptionIds);

        $result = $objectManager->get(AttributeOptionProvider::class)->getOptions(
            array_merge($customerOptionIds, $productOptionIds),
            Store::DISTRO_STORE_ID,
            ['gender']
        );

        $this->assertEquals($productAttribute->getAttributeId(), $result['gender']['attribute_id']);
        $this->assertEqualsCanonicalizing($productOptionIds, array_keys($result['gender']['options']));
    }
}
