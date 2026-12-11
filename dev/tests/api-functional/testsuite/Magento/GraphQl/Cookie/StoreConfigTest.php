<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\GraphQl\Cookie;

use Magento\Cookie\Helper\Cookie;
use Magento\Store\Model\ScopeInterface;
use Magento\TestFramework\App\ApiMutableScopeConfig;
use Magento\TestFramework\Config\Model\ConfigStorage;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\TestCase\GraphQlAbstract;

/**
 * Test the cookie settings exposed by the storeConfig query
 */
class StoreConfigTest extends GraphQlAbstract
{
    private const SECOND_WEBSITE_CODE = 'test';

    private const SECOND_STORE_CODE = 'fixture_second_store';

    /**
     * @var ApiMutableScopeConfig
     */
    private $config;

    /**
     * @var ConfigStorage
     */
    private $configStorage;

    /**
     * @var bool
     */
    private $websiteConfigChanged = false;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $this->config = $objectManager->get(ApiMutableScopeConfig::class);
        $this->configStorage = $objectManager->get(ConfigStorage::class);
    }

    /**
     * @inheritdoc
     */
    protected function tearDown(): void
    {
        if ($this->websiteConfigChanged) {
            $this->configStorage->deleteConfigFromDb(
                Cookie::XML_PATH_COOKIE_RESTRICTION,
                ScopeInterface::SCOPE_WEBSITES,
                self::SECOND_WEBSITE_CODE
            );
            $this->config->clean();
            $this->websiteConfigChanged = false;
        }
        parent::tearDown();
    }

    /**
     * Cookie Restriction Mode is disabled by default
     */
    #[
        Config(Cookie::XML_PATH_COOKIE_RESTRICTION, '0')
    ]
    public function testCookieRestrictionIsDisabled(): void
    {
        $response = $this->graphQlQuery($this->getQuery());

        $this->assertArrayHasKey('storeConfig', $response);
        $this->assertFalse($response['storeConfig']['cookie_restriction_is_enabled']);
    }

    /**
     * Cookie Restriction Mode enabled at default scope
     */
    #[
        Config(Cookie::XML_PATH_COOKIE_RESTRICTION, '1')
    ]
    public function testCookieRestrictionIsEnabled(): void
    {
        $response = $this->graphQlQuery($this->getQuery());

        $this->assertArrayHasKey('storeConfig', $response);
        $this->assertTrue($response['storeConfig']['cookie_restriction_is_enabled']);
    }

    /**
     * Cookie Restriction Mode enabled at website scope only applies to the store views of that website
     */
    #[
        Config(Cookie::XML_PATH_COOKIE_RESTRICTION, '0'),
        DataFixture('Magento/Store/_files/second_website_with_store_group_and_store.php')
    ]
    public function testCookieRestrictionIsEnabledAtWebsiteScope(): void
    {
        $this->websiteConfigChanged = true;
        $this->config->setValue(
            Cookie::XML_PATH_COOKIE_RESTRICTION,
            '1',
            ScopeInterface::SCOPE_WEBSITES,
            self::SECOND_WEBSITE_CODE
        );

        $defaultStoreResponse = $this->graphQlQuery($this->getQuery());
        $this->assertFalse($defaultStoreResponse['storeConfig']['cookie_restriction_is_enabled']);

        $secondStoreResponse = $this->graphQlQuery(
            $this->getQuery(),
            [],
            '',
            ['Store' => self::SECOND_STORE_CODE]
        );
        $this->assertEquals(self::SECOND_STORE_CODE, $secondStoreResponse['storeConfig']['store_code']);
        $this->assertTrue($secondStoreResponse['storeConfig']['cookie_restriction_is_enabled']);
    }

    /**
     * Get the storeConfig query
     *
     * @return string
     */
    private function getQuery(): string
    {
        return <<<QUERY
{
  storeConfig {
    store_code
    cookie_restriction_is_enabled
  }
}
QUERY;
    }
}
