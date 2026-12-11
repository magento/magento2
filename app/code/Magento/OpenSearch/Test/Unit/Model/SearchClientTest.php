<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\OpenSearch\Test\Unit\Model;

use Magento\OpenSearch\Model\Adapter\DynamicTemplatesProvider;
use Magento\OpenSearch\Model\SearchClient;
use OpenSearch\Client;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

class SearchClientTest extends TestCase
{
    /**
     * @param string $password
     * @return void
     */
    #[DataProvider('specialCharacterPasswords')]
    public function testCredentialsAreNotPartOfHost(string $password): void
    {
        $config = $this->buildOSConfig($this->authOptions($password));

        $this->assertSame(['https://search.example.com:9200'], $config['hosts']);
        $this->assertSame(['magento', $password], $config['basicAuthentication']);
    }

    /**
     * @return void
     */
    public function testNoBasicAuthenticationWhenAuthDisabled(): void
    {
        $options = $this->authOptions('secret');
        $options['enableAuth'] = '0';
        $config = $this->buildOSConfig($options);

        $this->assertSame(['https://search.example.com:9200'], $config['hosts']);
        $this->assertArrayNotHasKey('basicAuthentication', $config);
    }

    /**
     * @return void
     */
    public function testClientBuildsWithSpecialCharacterPassword(): void
    {
        $client = $this->createSearchClient($this->authOptions('Mageos#Pass42'));

        $this->assertInstanceOf(Client::class, $client->getOpenSearchClient());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function specialCharacterPasswords(): array
    {
        return [
            'hash' => ['Mageos#Pass42'],
            'slash' => ['a/b'],
            'question mark' => ['a?b'],
            'at colon percent' => ['p@ss:w%41rd'],
        ];
    }

    /**
     * @param string $password
     * @return array
     */
    private function authOptions(string $password): array
    {
        return [
            'hostname' => 'https://search.example.com',
            'port' => '9200',
            'enableAuth' => '1',
            'username' => 'magento',
            'password' => $password,
        ];
    }

    /**
     * @param array $options
     * @return SearchClient
     */
    private function createSearchClient(array $options): SearchClient
    {
        return new SearchClient(
            $options,
            null,
            [],
            $this->createStub(DynamicTemplatesProvider::class)
        );
    }

    /**
     * @param array $options
     * @return array
     */
    private function buildOSConfig(array $options): array
    {
        $method = new ReflectionMethod(SearchClient::class, 'buildOSConfig');
        $config = $method->invoke($this->createSearchClient($options), $options);

        return $config;
    }
}
