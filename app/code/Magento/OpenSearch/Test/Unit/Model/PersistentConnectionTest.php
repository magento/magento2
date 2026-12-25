<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\OpenSearch\Test\Unit\Model;

use Magento\OpenSearch\Model\Adapter\DynamicTemplatesProvider;
use Magento\OpenSearch\Model\SearchClient;
use PHPUnit\Framework\Attributes\RequiresFunction;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\TestCase;

class PersistentConnectionTest extends TestCase
{
    /**
     * Test that connections are not persistent in CLI
     *
     * @return void
     */
    public function testNotUsedInCli(): void
    {
        $this->assertArrayNotHasKey('connectionParams', $this->buildConfig());
    }

    /**
     * Test that connections are persistent in web requests
     *
     * @return void
     */
    #[RunInSeparateProcess]
    #[RequiresFunction('curl_share_init_persistent')]
    public function testUsedInWebSapi(): void
    {
        define('Magento\OpenSearch\Model\PHP_SAPI', 'fpm-fcgi');

        $this->assertInstanceOf(
            \CurlSharePersistentHandle::class,
            $this->buildConfig()['connectionParams']['client']['curl'][CURLOPT_SHARE]
        );
    }

    /**
     * Build the configuration passed to the OpenSearch client builder
     *
     * @return array
     */
    private function buildConfig(): array
    {
        $options = ['hostname' => 'localhost', 'port' => '9200'];
        $model = new SearchClient($options, null, [], new DynamicTemplatesProvider([]));

        return (new \ReflectionMethod(SearchClient::class, 'buildOSConfig'))->invoke($model, $options);
    }
}
