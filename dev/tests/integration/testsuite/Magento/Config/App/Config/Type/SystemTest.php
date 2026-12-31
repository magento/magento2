<?php
/**
 * Copyright 2017 Adobe
 * All Rights Reserved.
 */
namespace Magento\Config\App\Config\Type;

use Magento\Config\Model\Config\Backend\Encrypted;
use Magento\Framework\App\Cache\Type\Config as ConfigCache;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\Config\Initial;
use Magento\Framework\App\Config\Storage\WriterInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @magentoDataFixture Magento/Config/_files/config_data.php
 * @magentoAppIsolation enabled
 */
class SystemTest extends \PHPUnit\Framework\TestCase
{
    /**
     * @var System
     */
    private $system;

    /**
     * @var ObjectManagerInterface
     */
    private $objectManager;

    protected function setUp(): void
    {
        $this->objectManager = Bootstrap::getObjectManager();
        $this->system = $this->objectManager->create(System::class);
    }

    public static function tearDownAfterClass(): void
    {
        unset($_ENV['CONFIG__STORES__DEFAULT__ABC__QRS__XYZ']);
    }

    public function testGetValueDefaultScope()
    {
        $this->assertEquals(
            'value1.db.default.test',
            $this->system->get('default/web/test/test_value_1')
        );

        $this->assertEquals(
            'value1.db.website_base.test',
            $this->system->get('websites/base/web/test/test_value_1')
        );

        $this->assertEquals(
            'value1.db.store_default.test',
            $this->system->get('stores/default/web/test/test_value_1')
        );
    }

    /**
     * Tests that configurations added as env variables don't cause the error 'Recursion detected'
     * after cleaning the cache.
     *
     * @return void
     */
    public function testEnvGetValueStoreScope()
    {
        $_ENV['CONFIG__STORES__DEFAULT__ABC__QRS__XYZ'] = 'test_env_value';
        $this->system->clean();

        $this->assertEquals(
            'value1.db.default.test',
            $this->system->get('default/web/test/test_value_1')
        );
        $this->assertEquals(
            'test_env_value',
            $this->system->get('stores/default/abc/qrs/xyz')
        );
    }

    /**
     * Cleaning the config cache type applies the backend_model declarations of the current config.xml files
     *
     * @magentoDbIsolation enabled
     * @param string $path
     * @param array|null $staleMetadata metadata of the path in the config.xml data cached before the change
     * @param bool $encrypt
     * @param bool $isLoaded whether the process has already loaded the data from before the change
     * @return void
     */
    #[DataProvider('staleBackendModelDataProvider')]
    public function testCleanConfigCacheTypeAppliesCurrentConfigXmlMetadata(
        string $path,
        ?array $staleMetadata,
        bool $encrypt,
        bool $isLoaded
    ): void {
        // Build Initial during the clean, as bin/magento cache:clean does, not reuse the one of earlier tests
        Bootstrap::getInstance()->reinitialize();
        $objectManager = Bootstrap::getObjectManager();
        $cache = $objectManager->get(ConfigCache::class);
        $serializer = $objectManager->get(SerializerInterface::class);

        $initialConfig = $objectManager->get(Initial\Reader::class)->read();
        $initialConfig['metadata'][$path] = $staleMetadata;
        $initialConfig['metadata'] = array_filter($initialConfig['metadata']);
        $cache->save($serializer->serialize($initialConfig), Initial::CACHE_ID);
        if ($isLoaded) {
            // Another module may have loaded Initial with the current data, so give the loaded object the old data
            $metadata = new \ReflectionProperty(Initial::class, '_metadata');
            $metadata->setValue($objectManager->get(Initial::class), $initialConfig['metadata']);
            $objectManager->get('systemConfigPostProcessorComposite');
        }
        $value = 'secret123';
        $objectManager->get(WriterInterface::class)->save(
            $path,
            $encrypt ? $objectManager->get(EncryptorInterface::class)->encrypt($value) : $value
        );

        $objectManager->get(TypeListInterface::class)->cleanType(ConfigCache::TYPE_IDENTIFIER);

        $this->assertSame($value, $objectManager->create(System::class)->get('default/' . $path));
    }

    /**
     * @return array
     */
    public static function staleBackendModelDataProvider(): array
    {
        return [
            'backend_model added to config.xml' => ['carriers/fedex/api_key', null, true, false],
            'backend_model removed from config.xml' => [
                'carriers/fedex/title',
                ['backendModel' => Encrypted::class],
                false,
                false
            ],
            'backend_model added, old data loaded' => ['carriers/fedex/api_key', null, true, true],
            'backend_model removed, old data loaded' => [
                'carriers/fedex/title',
                ['backendModel' => Encrypted::class],
                false,
                true
            ],
        ];
    }

    protected function tearDown(): void
    {
        unset($_ENV['CONFIG__STORES__DEFAULT__ABC__QRS__XYZ']);
        Bootstrap::getObjectManager()->get(ConfigCache::class)->clean();
        parent::tearDown();
    }
}
