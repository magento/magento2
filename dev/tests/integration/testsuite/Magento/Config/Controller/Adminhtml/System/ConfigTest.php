<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */

namespace Magento\Config\Controller\Adminhtml\System;

use Magento\Config\Controller\Adminhtml\System\Config\Save;
use Magento\Config\Model\ResourceModel\Config as ConfigResource;
use Magento\Config\Model\ResourceModel\Config\Data\Collection as ConfigDataCollection;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\Framework\App\Request\Http as HttpRequest;

/**
 * @magentoAppArea adminhtml
 */
class ConfigTest extends \Magento\TestFramework\TestCase\AbstractBackendController
{
    /**
     * Test Configuration page existing.
     */
    public function testEditAction()
    {
        $this->dispatch('backend/admin/system_config/edit');
        $this->assertStringContainsString('<div id="system_config_tabs"', $this->getResponse()->getBody());
    }

    /**
     * Test redirect after changing base URL.
     *
     * @magentoAppIsolation enabled
     * @magentoDbIsolation enabled
     */
    public function testChangeBaseUrl()
    {
        $defaultHost = Bootstrap::getObjectManager()->create(\Magento\Framework\Url::class)->getBaseUrl();
        $newHost = 'm2test123.loc';
        $request = $this->getRequest();
        $request->setPostValue(
            [
                'groups' =>
                    ['unsecure' =>
                        ['fields' =>
                            ['base_url' =>
                                ['value' => 'http://' . $newHost . '/']
                            ]
                        ]
                    ],
                    'config_state' => ['web_unsecure' => 1]
            ]
        )->setParam(
            'section',
            'web'
        )->setMethod(
            HttpRequest::METHOD_POST
        );
        $this->dispatch('backend/admin/system_config/save');

        $this->assertTrue($this->getResponse()->isRedirect(), 'Redirect was expected, but none was performed.');

        /** @var array|bool $url */
        $url = parse_url($this->getResponse()->getHeader('Location')->getFieldValue());
        $this->assertArrayNotHasKey(
            'query',
            $url,
            'No GET params, including "SID", were expected, but somewhat exists'
        );
        $this->assertEquals($newHost, $url['host'], 'A new host in the url expected, but there is old one');
        $this->resetBaseUrl($defaultHost);
    }

    /**
     * Test saving undeclared configs.
     *
     * @magentoAppIsolation enabled
     * @magentoDbIsolation enabled
     */
    public function testSavingUndeclared()
    {
        $request = $this->getRequest();
        $request->setPostValue([
            'groups' => [
                'non_existing' => [
                    'fields' => [
                        'non_existing_field' => [
                            'value' => 'some_value'
                        ]
                    ]
                ]
            ]
        ]);
        $request->setParam('section', 'web');
        $request->setMethod(HttpRequest::METHOD_POST);
        /** @var Save $controller */
        $controller = Bootstrap::getObjectManager()->create(Save::class);
        $controller->execute();

        $this->assertSessionMessages($this->equalTo(['You saved the configuration.']));
        /** @var ScopeConfigInterface $scopeConfig */
        $scopeConfig = Bootstrap::getObjectManager()->get(ScopeConfigInterface::class);
        $this->assertNull($scopeConfig->getValue('web/non_existing/non_existing_field'));
    }

    /**
     * Changing one field in single store mode keeps the hidden values of a multiselect the form only sends along.
     *
     * The browser sends the options in the order they are listed in, which may not be the order they are stored in.
     *
     * @magentoAppIsolation enabled
     * @magentoDbIsolation enabled
     */
    public function testSaveInSingleStoreModeKeepsHiddenValuesOfReorderedMultiselect(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $storeManager = $objectManager->get(StoreManagerInterface::class);
        $configResource = $objectManager->get(ConfigResource::class);
        $path = 'general/country/allow';
        $configResource->saveConfig($path, 'US,GB');
        $configResource->saveConfig('general/country/default', 'US');
        $configResource->saveConfig($path, 'ES', 'websites', (int)$storeManager->getWebsite()->getId());
        $configResource->saveConfig($path, 'FR', 'stores', (int)$storeManager->getStore()->getId());
        $configResource->saveConfig('general/single_store_mode/enabled', '1');
        $objectManager->get(ReinitableConfigInterface::class)->reinit();
        $this->assertTrue($storeManager->isSingleStoreMode());

        $this->getRequest()->setPostValue(
            [
                'groups' => [
                    'country' => [
                        'fields' => [
                            'default' => ['value' => 'GB'],
                            'allow' => ['value' => ['GB', 'US']],
                        ],
                    ],
                ],
            ]
        )->setParam('section', 'general')->setMethod(HttpRequest::METHOD_POST);
        $this->dispatch('backend/admin/system_config/save');
        $this->assertSessionMessages($this->equalTo(['You saved the configuration.']));

        $values = [];
        $rows = $objectManager->create(ConfigDataCollection::class)->addFieldToFilter('path', $path);
        foreach ($rows as $row) {
            $values[$row->getScope()] = $row->getValue();
        }
        ksort($values);
        $this->assertSame(['default' => 'GB,US', 'stores' => 'FR', 'websites' => 'ES'], $values);
        $this->assertSame('GB', $objectManager->get(ScopeConfigInterface::class)->getValue('general/country/default'));
    }

    /**
     * Reset test framework default base url.
     *
     * @param string $defaultHost
     */
    protected function resetBaseUrl($defaultHost)
    {
        $baseUrlData = [
            'section' => 'web',
            'website' => null,
            'store' => null,
            'groups' => [
                'unsecure' => [
                    'fields' => [
                        'base_url' => [
                            'value' => $defaultHost
                        ]
                    ]
                ]
            ]
        ];
        Bootstrap::getObjectManager()->create(\Magento\Config\Model\Config\Factory::class)
            ->create()
            ->addData($baseUrlData)
            ->save();
    }
}
