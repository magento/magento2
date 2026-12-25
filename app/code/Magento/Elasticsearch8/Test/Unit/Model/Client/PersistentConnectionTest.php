<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Elasticsearch8\Test\Unit\Model\Client;

use GuzzleHttp\Client;
use Magento\Elasticsearch8\Model\Adapter\DynamicTemplatesProvider;
use Magento\Elasticsearch8\Model\Client\Elasticsearch;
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
        $this->assertArrayNotHasKey('httpClient', $this->buildConfig());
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
        define('Magento\Elasticsearch8\Model\Client\PHP_SAPI', 'fpm-fcgi');

        $this->assertInstanceOf(Client::class, $this->buildConfig()['httpClient']);
    }

    /**
     * Build the configuration passed to the Elasticsearch client builder
     *
     * @return array
     */
    private function buildConfig(): array
    {
        $options = ['hostname' => 'localhost', 'port' => '9200'];
        $model = new Elasticsearch($options, null, [], new DynamicTemplatesProvider([]));

        return (new \ReflectionMethod(Elasticsearch::class, 'buildESConfig'))->invoke($model, $options);
    }
}
