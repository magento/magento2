<?php
/**
 * Copyright 2013 Adobe
 * All Rights Reserved.
 */
namespace Magento\CatalogSearch\Controller;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @magentoDbIsolation enabled
 * @magentoAppIsolation enabled
 * @magentoDataFixture Magento/CatalogSearch/_files/full_reindex.php
 */
class ResultTest extends \Magento\TestFramework\TestCase\AbstractController
{
    /**
     * @magentoDataFixture Magento/CatalogSearch/_files/query.php
     */
    public function testIndexActionTranslation()
    {
        $this->markTestSkipped('MAGETWO-44910');
        $objectManager = \Magento\TestFramework\Helper\Bootstrap::getObjectManager();
        $objectManager->get(\Magento\Framework\Locale\ResolverInterface::class)->setLocale('de_DE');

        $this->getRequest()->setParam('q', 'query_text');
        $this->dispatch('catalogsearch/result');

        $responseBody = $this->getResponse()->getBody();
        $this->assertStringNotContainsString('for="search">Search', $responseBody);
        $this->assertStringMatchesFormat('%aSuche%S%a', $responseBody);

        $this->assertStringNotContainsString('Search entire store here...', $responseBody);
        $this->assertStringContainsString('Den gesamten Shop durchsuchen...', $responseBody);
    }

    /**
     * @magentoDbIsolation disabled
     */
    public function testIndexActionXSSQueryVerification()
    {
        $escaper = \Magento\TestFramework\Helper\Bootstrap::getObjectManager()
            ->get(\Magento\Framework\Escaper::class);
        $this->getRequest()->setParam('q', '<script>alert(1)</script>');
        $this->dispatch('catalogsearch/result');

        $responseBody = $this->getResponse()->getBody();
        $data = '<script>alert(1)</script>';
        $this->assertStringNotContainsString($data, $responseBody);
        $this->assertStringContainsString($escaper->escapeHtml($data), $responseBody);
    }

    /**
     * @magentoDataFixture Magento/CatalogSearch/_files/query_redirect.php
     */
    public function testRedirect()
    {
        $this->dispatch('/catalogsearch/result/?q=query_text');
        $responseBody = $this->getResponse();

        $this->assertTrue($responseBody->isRedirect());
    }

    /**
     * @magentoDataFixture Magento/CatalogSearch/_files/query_redirect.php
     */
    public function testNoRedirectIfCurrentUrlAndRedirectTermAreSame()
    {
        $this->dispatch('/catalogsearch/result/?q=query_text&cat=41');
        $responseBody = $this->getResponse();

        $this->assertFalse($responseBody->isRedirect());
    }

    /**
     * @param string $uri
     * @return void
     */
    #[DataProvider('invalidPageParamProvider')]
    public function testRedirectOnInvalidPageParamKeepsOtherParams(string $uri): void
    {
        $this->dispatch($uri);

        $this->assertSame(302, $this->getResponse()->getHttpResponseCode());
        $location = $this->getResponse()->getHeader('Location')->getFieldValue();
        $this->assertStringEndsWith('/catalogsearch/result/', strtok($location, '?'));
        parse_str((string)parse_url($location, PHP_URL_QUERY), $query);
        $this->assertEquals(['q' => 'query_text', 'price' => '10-20'], $query);
    }

    /**
     * @return array
     */
    public static function invalidPageParamProvider(): array
    {
        return [
            'query string' => ['/catalogsearch/result/?q=query_text&price=10-20&p=0'],
            'empty query string value' => ['/catalogsearch/result/?q=query_text&price=10-20&p='],
            'route parameter' => ['/catalogsearch/result/index/p/0/?q=query_text&price=10-20'],
            'negative route parameter' => ['/catalogsearch/result/index/p/-1/?q=query_text&price=10-20'],
            'all route parameters' => ['/catalogsearch/result/index/q/query_text/price/10-20/p/0/'],
        ];
    }

    /**
     * @magentoDataFixture Magento/CatalogSearch/_files/query.php
     */
    public function testPopularity()
    {
        $objectManager = \Magento\TestFramework\Helper\Bootstrap::getObjectManager();

        /** @var $query \Magento\Search\Model\Query */
        $query = $objectManager->create(\Magento\Search\Model\Query::class);
        $query->loadByQueryText('query_text');
        $this->assertEquals(1, $query->getPopularity());

        $this->dispatch('catalogsearch/searchTermsLog/save?q=query_text');

        $responseBody = $this->getResponse()->getBody();
        $data = '"success":true';
        $this->assertStringContainsString($data, $responseBody);

        $query->loadByQueryText('query_text');
        $this->assertEquals(2, $query->getPopularity());
    }

    /**
     * @magentoDataFixture Magento/CatalogSearch/_files/popular_query.php
     * @magentoDataFixture Magento/CatalogSearch/_files/query.php
     */
    public function testPopularSearch()
    {
        $this->cacheAndPopularitySetup();
        $objectManager = \Magento\TestFramework\Helper\Bootstrap::getObjectManager();

        /** @var $query \Magento\Search\Model\Query */
        $query = $objectManager->create(\Magento\Search\Model\Query::class);
        $query->loadByQueryText('popular_query_text');
        $this->assertEquals(100, $query->getPopularity());

        $this->dispatch('/catalogsearch/result/?q=popular_query_text');

        $responseBody = $this->getResponse()->getBody();
        $this->assertStringContainsString('Search results for: &#039;popular_query_text&#039;', $responseBody);
        $this->assertStringContainsString('/catalogsearch/searchTermsLog/save/', $responseBody);

        $query->loadByQueryText('popular_query_text');
        $this->assertEquals(100, $query->getPopularity());
    }

    /**
     * @magentoDataFixture Magento/CatalogSearch/_files/popular_query.php
     * @magentoDataFixture Magento/CatalogSearch/_files/query.php
     */
    public function testPopularSearchWithAdditionalRequestParameters()
    {
        $this->cacheAndPopularitySetup();
        $objectManager = \Magento\TestFramework\Helper\Bootstrap::getObjectManager();

        /** @var $query \Magento\Search\Model\Query */
        $query = $objectManager->create(\Magento\Search\Model\Query::class);
        $query->loadByQueryText('popular_query_text');
        $this->assertEquals(100, $query->getPopularity());

        $this->dispatch('/catalogsearch/result/?q=popular_query_text&additional_parameters=some');

        $responseBody = $this->getResponse()->getBody();
        $this->assertStringContainsString('Search results for: &#039;popular_query_text&#039;', $responseBody);
        $this->assertStringNotContainsString('/catalogsearch/searchTermsLog/save/', $responseBody);

        $query->loadByQueryText('popular_query_text');
        $this->assertEquals(101, $query->getPopularity());
    }

    /**
     * @magentoDataFixture Magento/CatalogSearch/_files/popular_query.php
     * @magentoDataFixture Magento/CatalogSearch/_files/query.php
     */
    public function testNotPopularSearch()
    {
        $this->cacheAndPopularitySetup();
        $objectManager = \Magento\TestFramework\Helper\Bootstrap::getObjectManager();

        /** @var $query \Magento\Search\Model\Query */
        $query = $objectManager->create(\Magento\Search\Model\Query::class);
        $query->loadByQueryText('query_text');
        $this->assertEquals(1, $query->getPopularity());

        $this->dispatch('/catalogsearch/result/?q=query_text');

        $responseBody = $this->getResponse()->getBody();
        $this->assertStringContainsString('Search results for: &#039;query_text&#039;', $responseBody);
        $this->assertStringNotContainsString('/catalogsearch/searchTermsLog/save/', $responseBody);

        $query->loadByQueryText('query_text');
        $this->assertEquals(2, $query->getPopularity());
    }

    private function cacheAndPopularitySetup()
    {
        $objectManager = \Magento\TestFramework\Helper\Bootstrap::getObjectManager();
        /** @var $scopeConfig \Magento\Framework\App\MutableScopeConfig */
        $scopeConfig = $objectManager->get(\Magento\Framework\App\Config\MutableScopeConfigInterface::class);
        $scopeConfig->setValue(
            \Magento\Search\Model\PopularSearchTerms::XML_PATH_MAX_COUNT_CACHEABLE_SEARCH_TERMS,
            1,
            \Magento\Store\Model\ScopeInterface::SCOPE_STORE
        );

        /** @var $cacheState \Magento\Framework\App\Cache\StateInterface */
        $cacheState = $objectManager->get(\Magento\Framework\App\Cache\StateInterface::class);
        $cacheState->setEnabled(\Magento\PageCache\Model\Cache\Type::TYPE_IDENTIFIER, true);

        /** @var $fpc \Magento\PageCache\Model\Cache\Type */
        $fpc = $objectManager->get(\Magento\PageCache\Model\Cache\Type::class);
        $fpc->clean();
    }
}
