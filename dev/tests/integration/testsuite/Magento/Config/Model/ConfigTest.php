<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
namespace Magento\Config\Model;

use Magento\Backend\App\Area\FrontNameResolver;
use Magento\Config\Model\ResourceModel\Config as ConfigResource;
use Magento\Config\Model\ResourceModel\Config\Data\Collection;
use Magento\Config\Model\ResourceModel\Config\Data\CollectionFactory;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\Config\ScopeInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Store\Model\ScopeInterface as StoreScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @magentoAppArea adminhtml
 */
class ConfigTest extends TestCase
{
    /**
     * @covers \Magento\Config\Model\Config::save
     * @param array $groups
     * @magentoDbIsolation enabled
     * @magentoConfigFixture current_store general/single_store_mode/enabled 1
     */
    #[DataProvider('saveWithSingleStoreModeEnabledDataProvider')]
    public function testSaveWithSingleStoreModeEnabled($groups)
    {
        Bootstrap::getObjectManager()->get(
            ScopeInterface::class
        )->setCurrentScope(
            FrontNameResolver::AREA_CODE
        );
        /** @var $_configDataObject Config */
        $_configDataObject = Bootstrap::getObjectManager()->create(Config::class);
        $_configData = $_configDataObject->setSection('dev')->setWebsite('base')->load();
        $this->assertEmpty($_configData);

        $_configDataObject = Bootstrap::getObjectManager()->create(Config::class);
        $_configDataObject->setSection('dev')->setGroups($groups)->save();

        /** @var $_configDataObject Config */
        $_configDataObject = Bootstrap::getObjectManager()->create(Config::class);
        $_configData = $_configDataObject->setSection('dev')->load();
        $this->assertArrayHasKey('dev/debug/template_hints_admin', $_configData);
        $this->assertArrayHasKey('dev/debug/template_hints_blocks', $_configData);

        $_configDataObject = Bootstrap::getObjectManager()->create(Config::class);
        $_configData = $_configDataObject->setSection('dev')->setWebsite('base')->load();
        $this->assertArrayNotHasKey('dev/debug/template_hints_admin', $_configData);
        $this->assertArrayNotHasKey('dev/debug/template_hints_blocks', $_configData);
    }

    public static function saveWithSingleStoreModeEnabledDataProvider()
    {
        return require __DIR__ . '/_files/config_groups.php';
    }

    /**
     * @covers \Magento\Config\Model\Config::save
     * @param string $section
     * @param array $groups
     * @param array $expected
     * @magentoDbIsolation enabled
     */
    #[DataProvider('saveDataProvider')]
    public function testSave($section, $groups, $expected)
    {
        $objectManager = Bootstrap::getObjectManager();

        /** @var $_configDataObject Config */
        $_configDataObject = $objectManager->create(Config::class);
        $_configDataObject->setSection($section)->setWebsite('base')->setGroups($groups)->save();

        foreach ($expected as $group => $expectedData) {
            $_configDataObject = $objectManager->create(Config::class);
            $_configData = $_configDataObject->setSection($group)->setWebsite('base')->load();
            if (array_key_exists('payment/payflow_link/pwd', $_configData)) {
                $_configData['payment/payflow_link/pwd'] = $objectManager->get(
                    EncryptorInterface::class
                )->decrypt(
                    $_configData['payment/payflow_link/pwd']
                );
            }
            $this->assertEquals($expectedData, $_configData);
        }
    }

    public static function saveDataProvider()
    {
        return require __DIR__ . '/_files/config_section.php';
    }

    /**
     * @param string $website
     * @param string $section
     * @param array $override
     * @param array $inherit
     * @param array $expected
     */
    #[DataProvider('saveWebsiteScopeDataProvider')]
    public function testSaveUseDefault(
        string $website,
        string $section,
        array $override,
        array $inherit,
        array $expected
    ): void {
        $objectManager = Bootstrap::getObjectManager();
        /** @var Config $config*/
        $configFactory = $objectManager->create(ConfigFactory::class);
        $config = $configFactory->create()
            ->setSection($section)
            ->setWebsite($website)
            ->setGroups($override['groups'])
            ->save();

        $paths = array_keys($expected);

        $this->assertEquals(
            $expected,
            $this->getConfigValues($config->getScope(), $config->getScopeId(), $paths)
        );

        $config = $configFactory->create()
            ->setSection($section)
            ->setWebsite($website)
            ->setGroups($inherit['groups'])
            ->save();

        $this->assertEmpty(
            $this->getConfigValues($config->getScope(), $config->getScopeId(), $paths)
        );
    }

    /**
     * @return array
     */
    public static function saveWebsiteScopeDataProvider(): array
    {
        return [
            [
                'base',
                'payment',
                [
                    'groups' => [
                        'account' => [
                            'fields' => [
                                'merchant_country' => ['value' => 'GB'],
                            ],
                        ],
                    ]
                ],
                [
                    'groups' => [
                        'account' => [
                            'fields' => [
                                'merchant_country' => ['inherit' => 1],
                            ],
                        ],
                    ],
                ],
                [
                    'paypal/general/merchant_country' => 'GB',
                ],
            ]
        ];
    }

    /**
     * A save in single store mode removes the website and store view values that would override a changed field.
     *
     * The section is saved the way the form sends it: with all of its fields, changed or not. The values of the
     * fields that are only sent along stay as they are.
     *
     * Single store mode is switched on in the database, because the save reloads the configuration from it.
     *
     * @magentoDbIsolation enabled
     * @return void
     */
    public function testSaveWithSingleStoreModeRemovesHiddenScopeValuesOfChangedFields(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $storeManager = $objectManager->get(StoreManagerInterface::class);
        $scopeConfig = $objectManager->get(ScopeConfigInterface::class);
        $websiteId = (int)$storeManager->getWebsite()->getId();
        $storeId = (int)$storeManager->getStore()->getId();
        $resource = $objectManager->get(ConfigResource::class);
        $changed = 'general/country/allow';
        $sameValue = 'general/country/default';
        $systemValue = 'general/country/destinations';
        $paths = [$changed, $sameValue, $systemValue];
        $resource->saveConfig($changed, 'ES', 'websites', $websiteId);
        $resource->saveConfig($changed, 'FR', 'stores', $storeId);
        $resource->saveConfig($sameValue, 'ES', 'websites', $websiteId);
        $resource->saveConfig($systemValue, 'ES', 'websites', $websiteId);
        $resource->saveConfig('general/single_store_mode/enabled', '1');
        $objectManager->get(ReinitableConfigInterface::class)->reinit();
        $this->assertTrue($storeManager->isSingleStoreMode());

        $objectManager->create(Config::class)
            ->setSection('general')
            ->setGroups(
                [
                    'country' => [
                        'fields' => [
                            'allow' => ['value' => ['PT']],
                            'default' => ['value' => $scopeConfig->getValue($sameValue)],
                            'destinations' => ['inherit' => '1'],
                        ],
                    ],
                ]
            )
            ->save();

        $this->assertSame('PT', $this->getConfigValues('default', 0, $paths)[$changed]);
        $this->assertSame(
            [$sameValue => 'ES', $systemValue => 'ES'],
            $this->getConfigValues('websites', $websiteId, $paths),
            'The website value of the changed field is still there, or the value of another field was removed.'
        );
        $this->assertSame([], $this->getConfigValues('stores', $storeId, $paths));
        $this->assertSame('PT', $scopeConfig->getValue($changed, StoreScopeInterface::SCOPE_STORE));
        $this->assertSame('ES', $scopeConfig->getValue($sameValue, StoreScopeInterface::SCOPE_STORE));
        $this->assertSame('ES', $scopeConfig->getValue($systemValue, StoreScopeInterface::SCOPE_STORE));
    }

    /**
     * A save for the store view in single store mode, which only code can do, leaves the website value alone.
     *
     * @magentoDbIsolation enabled
     * @return void
     */
    public function testSaveForStoreWithSingleStoreModeKeepsWebsiteValue(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $storeManager = $objectManager->get(StoreManagerInterface::class);
        $websiteId = (int)$storeManager->getWebsite()->getId();
        $storeId = (int)$storeManager->getStore()->getId();
        $resource = $objectManager->get(ConfigResource::class);
        $path = 'general/country/allow';
        $resource->saveConfig($path, 'ES', 'websites', $websiteId);
        $resource->saveConfig('general/single_store_mode/enabled', '1');
        $objectManager->get(ReinitableConfigInterface::class)->reinit();
        $this->assertTrue($storeManager->isSingleStoreMode());

        $objectManager->create(Config::class)
            ->setSection('general')
            ->setStore($storeId)
            ->setGroups(['country' => ['fields' => ['allow' => ['value' => ['PT']]]]])
            ->save();

        $this->assertSame([$path => 'PT'], $this->getConfigValues('stores', $storeId, [$path]));
        $this->assertSame([$path => 'ES'], $this->getConfigValues('websites', $websiteId, [$path]));
    }

    /**
     * A save outside single store mode leaves the values of the other scopes as they are.
     *
     * @magentoDbIsolation enabled
     * @return void
     */
    public function testSaveWithoutSingleStoreModeKeepsOtherScopeValues(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $websiteId = (int)$objectManager->get(StoreManagerInterface::class)->getWebsite()->getId();
        $path = 'general/country/allow';
        $objectManager->get(ConfigResource::class)->saveConfig($path, 'ES', 'websites', $websiteId);

        $objectManager->create(Config::class)
            ->setSection('general')
            ->setGroups(['country' => ['fields' => ['allow' => ['value' => ['PT']]]]])
            ->save();

        $this->assertSame([$path => 'PT'], $this->getConfigValues('default', 0, [$path]));
        $this->assertSame([$path => 'ES'], $this->getConfigValues('websites', $websiteId, [$path]));
    }

    /**
     * @param string $scope
     * @param int $scopeId
     * @param array $paths
     * @return array
     */
    private function getConfigValues(string $scope, int $scopeId, array $paths): array
    {
        $objectManager = Bootstrap::getObjectManager();
        /** @var Collection $configCollection */
        $configCollectionFactory = $objectManager->create(CollectionFactory::class);
        $configCollection = $configCollectionFactory->create();
        $configCollection->addFieldToFilter('scope', $scope);
        $configCollection->addFieldToFilter('scope_id', $scopeId);
        $configCollection->addFieldToFilter('path', ['in' => $paths]);
        $result = [];
        foreach ($configCollection as $data) {
            $result[$data->getPath()] = $data->getValue();
        }
        return $result;
    }
}
