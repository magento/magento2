<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\GraphQlCache\Test\Unit\Model\Plugin\App\PageCache;

use Magento\Framework\App\PageCache\Identifier;
use Magento\Framework\App\PageCache\IdentifierInterface;
use Magento\Framework\App\Request\Http;
use Magento\GraphQlCache\Model\Plugin\App\PageCache\SeparateCustomers;
use Magento\PageCache\Model\App\Request\Http\IdentifierStoreReader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SeparateCustomersTest extends TestCase
{
    public function testKeyIsUnchangedWithoutTokenAndCacheId(): void
    {
        $this->assertSame('guest', $this->getKey([]));
        $this->assertSame('guest', $this->getKey(['Authorization' => 'Basic abc']));
    }

    public function testRequestWithTokenHasNotTheKeyOfGuest(): void
    {
        $this->assertNotSame('guest', $this->getKey(['Authorization' => 'Bearer abc']));
        $this->assertNotSame('guest', $this->getKey(['Authorization' => 'bearer abc']));
    }

    /**
     * @return array
     */
    public static function otherRequestDataProvider(): array
    {
        $cacheId = ['X-Magento-Cache-Id' => 'first'];

        return [
            'another ID' => [['X-Magento-Cache-Id' => 'second']],
            'the same ID with a token' => [$cacheId + ['Authorization' => 'Bearer abc']],
            'the same ID for another store' => [$cacheId + ['Store' => 'fr']],
            'the same ID for another currency' => [$cacheId + ['Content-Currency' => 'EUR']],
            'another query' => [$cacheId, '/graphql?query={other}'],
            'the same ID with another store cookie' => [$cacheId, '/graphql', ['store' => 'fr']],
            'the same ID with another session' => [$cacheId, '/graphql', ['X-Magento-Vary' => 'abc']],
            'the same ID for another design or run code' => [$cacheId, '/graphql', [], ['MAGE_RUN_CODE' => 'fr']],
        ];
    }

    /**
     * @param array $headers
     * @param string $uri
     * @param array $cookies
     * @param array $storeTags
     */
    #[DataProvider('otherRequestDataProvider')]
    public function testEachRequestWithCacheIdHasItsOwnKey(
        array $headers,
        string $uri = '/graphql',
        array $cookies = [],
        array $storeTags = []
    ): void {
        $key = $this->getKey(['X-Magento-Cache-Id' => 'first']);

        $this->assertNotSame('guest', $key);
        $this->assertNotSame($key, $this->getKey($headers, $uri, 'guest', $cookies, $storeTags));
    }

    public function testMarketingParametersAreNotInKey(): void
    {
        $headers = ['X-Magento-Cache-Id' => 'first'];

        $this->assertSame(
            $this->getKey($headers, '/graphql?query={a}&'),
            $this->getKey($headers, '/graphql?query={a}&gclid=123')
        );
    }

    public function testCacheIdThatIsNotUtf8(): void
    {
        $this->assertSame(40, strlen($this->getKey(['X-Magento-Cache-Id' => "\xff"])));
    }

    /**
     * The vary string, and so the key of the core, changes between the search and the save
     */
    public function testKeyOfCacheIdDoesNotDependOnOriginalKey(): void
    {
        $headers = ['X-Magento-Cache-Id' => 'first', 'Authorization' => 'Bearer abc'];

        $this->assertSame(
            $this->getKey($headers, '/graphql', 'before the customer is known'),
            $this->getKey($headers, '/graphql', 'after')
        );
    }

    /**
     * @param array $headers
     * @param string $uri
     * @param string $originalKey
     * @param array $cookies
     * @param array $storeTags
     * @return string
     */
    private function getKey(
        array $headers,
        string $uri = '/graphql',
        string $originalKey = 'guest',
        array $cookies = [],
        array $storeTags = []
    ): string {
        $request = $this->createStub(Http::class);
        $request->method('getUriString')->willReturn($uri);
        $request->method('isSecure')->willReturn(true);
        $request->method('getHeader')->willReturnCallback(static fn (string $name) => $headers[$name] ?? false);

        $request->method('getCookie')->willReturnCallback(static fn (string $name) => $cookies[$name] ?? null);
        $identifier = $this->createStub(Identifier::class);
        $identifier->method('reconstructUrl')->willReturnCallback(static fn (string $url) => [$url, '']);
        $storeReader = $this->createStub(IdentifierStoreReader::class);
        $storeReader->method('getPageTagsWithStoreCacheTags')
            ->willReturnCallback(static fn (array $data) => $data + $storeTags);
        $identifier->method('getMarketingParameterPatterns')->willReturn(['/&?gclid\=[^&]+/', '/&$/']);

        return (new SeparateCustomers($request, $identifier, $storeReader))
            ->afterGetValue($this->createStub(IdentifierInterface::class), $originalKey);
    }
}
