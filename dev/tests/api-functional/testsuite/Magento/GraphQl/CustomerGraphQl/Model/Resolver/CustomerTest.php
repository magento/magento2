<?php
/**
 * Copyright 2025 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\GraphQl\CustomerGraphQl\Model\Resolver;

use Exception;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\Customer;
use Magento\Customer\Test\Fixture\Customer as CustomerFixture;
use Magento\CustomerGraphQl\Model\Resolver\Customer as CustomerResolver;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\NewsletterGraphQl\Model\Resolver\IsSubscribed;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Registry;
use Magento\GraphQlResolverCache\Model\Resolver\Result\CacheKey\Calculator\ProviderInterface;
use Magento\GraphQlResolverCache\Model\Resolver\Result\Type as GraphQlResolverCache;
use Magento\Newsletter\Model\SubscriptionManagerInterface;
use Magento\Store\Api\WebsiteRepositoryInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Test\Fixture\Group as StoreGroupFixture;
use Magento\Store\Test\Fixture\Store as StoreFixture;
use Magento\Store\Test\Fixture\Website as WebsiteFixture;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\TestCase\GraphQl\ResolverCacheAbstract;
use Magento\TestFramework\TestCase\GraphQl\ResponseContainsErrorsException;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Test for customer resolver cache
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class CustomerTest extends ResolverCacheAbstract
{
    private const CONCURRENCY_READERS_AFTER_DELETE = 8;
    private const CONCURRENCY_READER_OFFSET_US = 8000;

    /**
     * @var ObjectManagerInterface
     */
    private $objectManager;

    /**
     * @var CustomerRepositoryInterface
     */
    private $customerRepository;

    /**
     * @var GraphQlResolverCache
     */
    private $graphQlResolverCache;

    /**
     * @var WebsiteRepositoryInterface
     */
    private $websiteRepository;

    /**
     * @var Registry
     */
    private $registry;

    /**
     * @var SerializerInterface
     */
    private $json;

    protected function setUp(): void
    {
        $this->objectManager = Bootstrap::getObjectManager();

        $this->graphQlResolverCache = $this->objectManager->get(
            GraphQlResolverCache::class
        );

        $this->customerRepository = $this->objectManager->get(
            CustomerRepositoryInterface::class
        );

        $this->websiteRepository = $this->objectManager->get(
            WebsiteRepositoryInterface::class
        );
        $this->json = $this->objectManager->get(SerializerInterface::class);

        // first register secure area so we have permission to delete customer in tests
        $this->registry = $this->objectManager->get(Registry::class);
        $this->registry->unregister('isSecureArea');
        $this->registry->register('isSecureArea', true);

        parent::setUp();
    }

    protected function tearDown(): void
    {
        // reset secure area to false (was set to true in setUp so we could delete customer in tests)
        $this->registry->unregister('isSecureArea');
        $this->registry->register('isSecureArea', false);

        parent::tearDown();
    }

    /**
     * @param callable $invalidationMechanismCallable
     * @magentoApiDataFixture Magento/Customer/_files/customer.php
     * @magentoApiDataFixture Magento/Customer/_files/customer_address.php
     * @magentoApiDataFixture Magento/Store/_files/second_store.php
     * @magentoConfigFixture default/system/full_page_cache/caching_application 2
     */
    #[DataProvider('invalidationMechanismProvider')]
    #[AllowMockObjectsWithoutExpectations]
    public function testCustomerResolverCacheAndInvalidation(callable $invalidationMechanismCallable)
    {
        $customer = $this->customerRepository->get('customer@example.com');

        $query = $this->getCustomerQuery();

        $token = $this->generateCustomerToken($customer->getEmail(), 'password');

        $this->mockCustomerUserInfoContext($customer);
        $this->graphQlQueryWithResponseHeaders(
            $query,
            [],
            '',
            ['Authorization' => 'Bearer ' . $token]
        );

        $this->assertCurrentCustomerCacheRecordExists($customer);

        // call query again to ensure no errors are thrown
        $this->graphQlQueryWithResponseHeaders(
            $query,
            [],
            '',
            ['Authorization' => 'Bearer ' . $token]
        );

        // change customer data
        // Bind closure to current instance so $this works inside the closure
        $boundCallable = $invalidationMechanismCallable->bindTo($this, self::class);
        $boundCallable($customer, $token);
        // assert that cache entry is invalidated
        $this->assertCurrentCustomerCacheRecordDoesNotExist();
    }

    /**
     * @magentoApiDataFixture Magento/Customer/_files/customer.php
     * @magentoApiDataFixture Magento/Customer/_files/customer_address.php
     * @magentoApiDataFixture Magento/Store/_files/second_store.php
     * @magentoConfigFixture default/system/full_page_cache/caching_application 2
     */
    #[AllowMockObjectsWithoutExpectations]
    public function testCustomerIsSubscribedResolverCacheAndInvalidation()
    {
        /** @var SubscriptionManagerInterface $subscriptionManager */
        $subscriptionManager = $this->objectManager->get(SubscriptionManagerInterface::class);
        $customer = $this->customerRepository->get('customer@example.com');
        // unsubscribe customer to initialize state
        $subscriptionManager->unsubscribeCustomer((int)$customer->getId(), (int)$customer->getStoreId());

        $query = $this->getCustomerQuery();

        $token = $this->generateCustomerToken($customer->getEmail(), 'password');

        $this->mockCustomerUserInfoContext($customer);
        $response = $this->graphQlQueryWithResponseHeaders(
            $query,
            [],
            '',
            ['Authorization' => 'Bearer ' . $token]
        );
        $this->assertFalse($response['body']['customer']['is_subscribed']);
        $this->assertCurrentCustomerCacheRecordExists($customer);
        $this->assertIsSubscribedRecordExists($customer, false);

        // call query again to ensure no errors are thrown
        $response = $this->graphQlQueryWithResponseHeaders(
            $query,
            [],
            '',
            ['Authorization' => 'Bearer ' . $token]
        );

        $this->assertFalse($response['body']['customer']['is_subscribed']);

        // change customer subscription
        $subscriptionManager->subscribeCustomer((int)$customer->getId(), (int)$customer->getStoreId());
        $this->assertIsSubscribedRecordNotExists($customer);
        $this->assertCurrentCustomerCacheRecordExists($customer);

        // query customer again so that subscription cache record is created
        $response = $this->graphQlQueryWithResponseHeaders(
            $query,
            [],
            '',
            ['Authorization' => 'Bearer ' . $token]
        );
        $this->assertTrue($response['body']['customer']['is_subscribed']);

        $this->assertIsSubscribedRecordExists($customer, true);
        // unsubscribe customer to restore original state
        $subscriptionManager->unsubscribeCustomer((int)$customer->getId(), (int)$customer->getStoreId());
        $this->assertIsSubscribedRecordNotExists($customer);
    }

    /**
     * Prepare cache key for subscription flag cache record.
     *
     * @param CustomerInterface $customer
     * @return string
     */
    private function getCacheKeyForIsSubscribedResolver(CustomerInterface $customer): string
    {
        $resolverMock = $this->getMockBuilder(IsSubscribed::class)->disableOriginalConstructor()->getMock();
        /** @var ProviderInterface $cacheKeyCalculatorProvider */
        $cacheKeyCalculatorProvider = Bootstrap::getObjectManager()->get(ProviderInterface::class);
        $cacheKeyFactor = $cacheKeyCalculatorProvider
            ->getKeyCalculatorForResolver($resolverMock)
            ->calculateCacheKey(
                ['model' => $customer]
            );
        $cacheKeyQueryPayloadMetadata = IsSubscribed::class . '\Interceptor[]';
        $cacheKeyParts = [
            GraphQlResolverCache::CACHE_TAG,
            $cacheKeyFactor,
            sha1($cacheKeyQueryPayloadMetadata)
        ];
        // strtoupper is called in \Magento\Framework\Cache\Frontend\Adapter\Zend::_unifyId
        return strtoupper(implode('_', $cacheKeyParts));
    }

    /**
     * Assert subscription cache record exists for the given customer.
     *
     * @param CustomerInterface $customer
     * @param bool $expectedValue
     * @return void
     */
    private function assertIsSubscribedRecordExists(CustomerInterface $customer, bool $expectedValue)
    {
        $cacheKey = $this->getCacheKeyForIsSubscribedResolver($customer);
        $cacheEntry = Bootstrap::getObjectManager()->get(GraphQlResolverCache::class)->load($cacheKey);
        $this->assertIsString($cacheEntry);
        $cacheEntryDecoded = json_decode($cacheEntry, true);

        $this->assertEquals(
            $expectedValue,
            $cacheEntryDecoded
        );
    }

    /**
     * Assert subscription cache record does not exist for the given customer.
     *
     * @param CustomerInterface $customer
     * @return void
     */
    private function assertIsSubscribedRecordNotExists(CustomerInterface $customer)
    {
        $cacheKey = $this->getCacheKeyForIsSubscribedResolver($customer);
        $cacheEntry = Bootstrap::getObjectManager()->get(GraphQlResolverCache::class)->load($cacheKey);
        $this->assertFalse($cacheEntry);
    }

    /**
     * @magentoApiDataFixture Magento/Customer/_files/customer.php
     * @magentoApiDataFixture Magento/Store/_files/second_store.php
     * @magentoConfigFixture default/system/full_page_cache/caching_application 2
     */
    #[AllowMockObjectsWithoutExpectations]
    public function testCustomerResolverCacheInvalidationOnStoreChange()
    {
        $customer = $this->customerRepository->get('customer@example.com');

        $query = $this->getCustomerQuery();

        $token = $this->generateCustomerToken($customer->getEmail(), 'password');

        $this->mockCustomerUserInfoContext($customer);
        $this->graphQlQueryWithResponseHeaders(
            $query,
            [],
            '',
            ['Authorization' => 'Bearer ' . $token]
        );

        $this->assertCurrentCustomerCacheRecordExists($customer);

        // call query again to ensure no errors are thrown
        $this->graphQlQueryWithResponseHeaders(
            $query,
            [],
            '',
            ['Authorization' => 'Bearer ' . $token]
        );

        // change customer data
        $storeManager = Bootstrap::getObjectManager()->get(
            StoreManagerInterface::class
        );
        $secondStore = $storeManager->getStore('fixture_second_store');
        $customer->setStoreId($secondStore->getId());
        $this->customerRepository->save($customer);
        // assert that cache entry is invalidated
        $this->assertCurrentCustomerCacheRecordDoesNotExist();
    }

    /**
     * Assert that cache record exists for the given customer.
     *
     * @param CustomerInterface $customer
     * @return void
     */
    private function assertCurrentCustomerCacheRecordExists(CustomerInterface $customer)
    {
        $cacheKey = $this->getCacheKeyForCustomerResolver();
        $cacheEntry = Bootstrap::getObjectManager()->get(GraphQlResolverCache::class)->load($cacheKey);
        $cacheEntryDecoded = json_decode($cacheEntry, true);

        $this->assertEquals(
            $customer->getEmail(),
            $cacheEntryDecoded['email']
        );
    }

    /**
     * Assert that cache record does not exist for the given customer.
     *
     * @return void
     */
    private function assertCurrentCustomerCacheRecordDoesNotExist()
    {
        $cacheKey = $this->getCacheKeyForCustomerResolver();
        $this->assertFalse(
            Bootstrap::getObjectManager()->get(GraphQlResolverCache::class)->test($cacheKey)
        );
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/two_customers.php
     * @magentoConfigFixture default/system/full_page_cache/caching_application 2
     * @return void
     */
    #[AllowMockObjectsWithoutExpectations]
    public function testCustomerResolverCacheGeneratesSeparateEntriesForEachCustomer()
    {
        $customer1 = $this->customerRepository->get('customer@example.com');
        $customer2 = $this->customerRepository->get('customer_two@example.com');

        $query = $this->getCustomerQuery();

        // query customer1
        $customer1Token = $this->generateCustomerToken(
            $customer1->getEmail(),
            'password'
        );

        $this->mockCustomerUserInfoContext($customer1);
        $this->graphQlQueryWithResponseHeaders(
            $query,
            [],
            '',
            ['Authorization' => 'Bearer ' . $customer1Token]
        );

        $customer1CacheKey = $this->getCacheKeyForCustomerResolver();

        $this->assertIsNumeric(
            $this->graphQlResolverCache->test($customer1CacheKey)
        );

        // query customer2
        $this->mockCustomerUserInfoContext($customer2);
        $customer2Token = $this->generateCustomerToken(
            $customer2->getEmail(),
            'password'
        );

        $this->graphQlQueryWithResponseHeaders(
            $query,
            [],
            '',
            ['Authorization' => 'Bearer ' . $customer2Token]
        );

        $customer2CacheKey = $this->getCacheKeyForCustomerResolver();

        $this->assertIsNumeric(
            $this->graphQlResolverCache->test($customer2CacheKey)
        );

        $this->assertNotEquals(
            $customer1CacheKey,
            $customer2CacheKey
        );

        // change customer 1 and assert customer 2 cache entry is not invalidated
        $customer1->setFirstname('NewFirstName');
        $this->customerRepository->save($customer1);

        $this->assertFalse(
            $this->graphQlResolverCache->test($customer1CacheKey)
        );

        $this->assertIsNumeric(
            $this->graphQlResolverCache->test($customer2CacheKey)
        );
    }

    /**
     * @magentoDataFixture Magento/Customer/_files/customer.php
     * @magentoConfigFixture default/system/full_page_cache/caching_application 2
     * @return void
     */
    #[AllowMockObjectsWithoutExpectations]
    public function testCustomerResolverCacheInvalidatesWhenCustomerGetsDeleted()
    {
        $customer = $this->customerRepository->get('customer@example.com');

        $query = $this->getCustomerQuery();
        $token = $this->generateCustomerToken(
            $customer->getEmail(),
            'password'
        );

        $this->mockCustomerUserInfoContext($customer);
        $this->graphQlQueryWithResponseHeaders(
            $query,
            [],
            '',
            ['Authorization' => 'Bearer ' . $token]
        );

        $cacheKey = $this->getCacheKeyForCustomerResolver();

        $this->assertIsNumeric(
            $this->graphQlResolverCache->test($cacheKey)
        );

        $this->assertTagsByCacheKeyAndCustomer($cacheKey, $customer);

        // delete customer and assert that cache entry is invalidated
        $this->customerRepository->delete($customer);

        $this->assertFalse(
            $this->graphQlResolverCache->test($cacheKey)
        );
    }

    /**
     * @magentoConfigFixture default/system/full_page_cache/caching_application 2
     * @magentoConfigFixture default/customer/account_share/scope 1
     * @return void
     */
    #[
        DataFixture(WebsiteFixture::class, ['code' => 'website2'], 'website2'),
        DataFixture(StoreGroupFixture::class, ['website_id' => '$website2.id$'], 'store_group2'),
        DataFixture(StoreFixture::class, ['store_group_id' => '$store_group2.id$', 'code' => 'store2'], 'store2'),
        DataFixture(
            CustomerFixture::class,
            [
                'firstname' => 'Customer1',
                'email' => 'same_email@example.com',
                'store_id' => '1' // default store
            ]
        ),
        DataFixture(
            CustomerFixture::class,
            [
                'firstname' => 'Customer2',
                'email' => 'same_email@example.com',
                'website_id' => '$website2.id$',
            ]
        )
    ]
    #[AllowMockObjectsWithoutExpectations]
    public function testCustomerWithSameEmailInTwoSeparateWebsitesKeepsSeparateCacheEntries()
    {
        $website2 = $this->websiteRepository->get('website2');

        $customer1 = $this->customerRepository->get('same_email@example.com');
        $customer2 = $this->customerRepository->get('same_email@example.com', $website2->getId());

        $query = $this->getCustomerQuery();

        // query customer1
        $customer1Token = $this->generateCustomerToken(
            $customer1->getEmail(),
            'password'
        );

        $this->mockCustomerUserInfoContext($customer1);
        $this->graphQlQueryWithResponseHeaders(
            $query,
            [],
            '',
            ['Authorization' => 'Bearer ' . $customer1Token]
        );

        $customer1CacheKey = $this->getCacheKeyForCustomerResolver();
        $customer1CacheEntry = $this->graphQlResolverCache->load($customer1CacheKey);
        $this->assertIsString($customer1CacheEntry, 'Customer1 resolver cache entry should exist');
        $customer1CacheEntryDecoded = json_decode($customer1CacheEntry, true);
        $this->assertEquals(
            $customer1->getFirstname(),
            $customer1CacheEntryDecoded['firstname']
        );

        // query customer2
        /** @var StoreManagerInterface $storeManager */
        $storeManager = $this->objectManager->get(StoreManagerInterface::class);
        $previousStoreCode = $storeManager->getStore()->getCode();
        $storeManager->setCurrentStore('store2');

        $this->mockCustomerUserInfoContext($customer2);
        $customer2Token = $this->generateCustomerToken(
            $customer2->getEmail(),
            'password',
            'store2'
        );

        $this->graphQlQueryWithResponseHeaders(
            $query,
            [],
            '',
            [
                'Authorization' => 'Bearer ' . $customer2Token,
                'Store' => 'store2',
            ]
        );

        $customer2CacheKey = $this->getCacheKeyForCustomerResolver();
        $storeManager->setCurrentStore($previousStoreCode);

        $customer2CacheEntry = $this->graphQlResolverCache->load($customer2CacheKey);
        $this->assertIsString($customer2CacheEntry, 'Customer2 resolver cache entry should exist');
        $customer2CacheEntryDecoded = json_decode($customer2CacheEntry, true);
        $this->assertEquals(
            $customer2->getFirstname(),
            $customer2CacheEntryDecoded['firstname']
        );

        // change customer 1 and assert customer 2 cache entry is not invalidated
        $customer1->setFirstname('NewFirstName');
        $this->customerRepository->save($customer1);

        $this->assertFalse(
            $this->graphQlResolverCache->test($customer1CacheKey)
        );

        $this->assertIsNumeric(
            $this->graphQlResolverCache->test($customer2CacheKey)
        );
    }

    /**
     * Test that a single customer token cached on website A does not leak
     * when the same token is re-queried with the website-B Store header.
     *
     * @magentoConfigFixture default/system/full_page_cache/caching_application 2
     * @return void
     */
    #[
        DataFixture(WebsiteFixture::class, ['code' => 'website2'], 'website2'),
        DataFixture(StoreGroupFixture::class, ['website_id' => '$website2.id$'], 'store_group2'),
        DataFixture(StoreFixture::class, ['store_group_id' => '$store_group2.id$', 'code' => 'store2'], 'store2'),
        DataFixture(
            CustomerFixture::class,
            [
                'firstname' => 'WebsiteACustomer',
                'email' => 'cross_website@example.com',
                'store_id' => '1' // default store (website A)
            ]
        )
    ]
    #[AllowMockObjectsWithoutExpectations]
    public function testSameTokenOnDifferentWebsiteDoesNotReturnCachedData()
    {
        $customer = $this->customerRepository->get('cross_website@example.com');
        $query = $this->getCustomerQuery();

        // Generate token on website A (default)
        $token = $this->generateCustomerToken(
            $customer->getEmail(),
            'password'
        );

        // Warm cache on website A
        $this->mockCustomerUserInfoContext($customer);
        $responseA = $this->graphQlQueryWithResponseHeaders(
            $query,
            [],
            '',
            ['Authorization' => 'Bearer ' . $token]
        );

        $this->assertEquals(
            'WebsiteACustomer',
            $responseA['body']['customer']['firstname']
        );

        // Assert cache is populated for website A
        $websiteACacheKey = $this->getCacheKeyForCustomerResolver();
        $this->assertIsNumeric(
            $this->graphQlResolverCache->test($websiteACacheKey)
        );

        // Re-query the same token with website B's Store header
        $storeManager = $this->objectManager->get(StoreManagerInterface::class);
        $storeManager->setCurrentStore('store2');
        $this->mockCustomerUserInfoContext($customer);
        $websiteBCacheKey = $this->getCacheKeyForCustomerResolver();
        $storeManager->setCurrentStore('default');

        // Cache keys must differ due to CURRENT_WEBSITE_ID factor
        $this->assertNotEquals(
            $websiteACacheKey,
            $websiteBCacheKey,
            'Cache keys for different websites must not be identical'
        );

        // Website B cache entry must not exist (no cross-website leak)
        $this->assertFalse(
            $this->graphQlResolverCache->test($websiteBCacheKey),
            'Website B must not have a cached entry from website A'
        );
    }

    /**
     * @magentoConfigFixture default/system/full_page_cache/caching_application 2
     * @return void
     */
    #[AllowMockObjectsWithoutExpectations]
    public function testGuestQueryingCustomerDoesNotGenerateResolverCacheEntry()
    {
        $query = $this->getCustomerQuery();

        try {
            $this->graphQlQueryWithResponseHeaders(
                $query
            );
            $this->fail('Expected exception not thrown');
        } catch (Exception $e) {
            // expected exception
        }

        $cacheKey = $this->getCacheKeyForCustomerResolver();

        $this->assertFalse(
            $this->graphQlResolverCache->test($cacheKey)
        );
    }

    /**
     * @magentoApiDataFixture Magento/Customer/_files/customer.php
     * @magentoApiDataFixture Magento/Store/_files/second_store.php
     * @return void
     * @throws \Magento\Framework\Exception\LocalizedException
     * @throws \Magento\Framework\Exception\NoSuchEntityException
     */
    #[AllowMockObjectsWithoutExpectations]
    public function testCustomerQueryingCustomerWithDifferentStoreHeaderDoesNotGenerateResolverCacheEntry()
    {
        $customer = $this->customerRepository->get('customer@example.com');

        $query = $this->getCustomerQuery();
        $token = $this->generateCustomerToken(
            $customer->getEmail(),
            'password'
        );

        $lowLevelFrontendCache = $this->graphQlResolverCache->getLowLevelFrontend();

        $originalTagCount = count(
            $lowLevelFrontendCache->getIdsMatchingTags([$this->graphQlResolverCache::CACHE_TAG])
        );

        $this->mockCustomerUserInfoContext($customer);

        // query customer with default store header
        $this->graphQlQueryWithResponseHeaders(
            $query,
            [],
            '',
            ['Authorization' => 'Bearer ' . $token]
        );

        $tagCountAfterQueryingInDefaultStore = count(
            $lowLevelFrontendCache->getIdsMatchingTags([$this->graphQlResolverCache::CACHE_TAG])
        );

        $this->assertGreaterThan(
            $originalTagCount,
            $tagCountAfterQueryingInDefaultStore
        );

        // query customer with second store header
        $this->graphQlQueryWithResponseHeaders(
            $query,
            [],
            '',
            [
                'Authorization' => 'Bearer ' . $token,
                'Store' => 'fixture_second_store',
            ]
        );

        $tagCountAfterQueryingInSecondStore = count(
            $lowLevelFrontendCache->getIdsMatchingTags([$this->graphQlResolverCache::CACHE_TAG])
        );

        // if tag count after second store query is same as after default store query, no new tags have been created
        // and we can assume no separate cache entry has been generated
        $this->assertEquals(
            $tagCountAfterQueryingInDefaultStore,
            $tagCountAfterQueryingInSecondStore
        );
    }

    /**
     * Data provider with closures that use $this via bindTo() at runtime.
     */
    public static function invalidationMechanismProvider(): array
    {
        // provider is invoked before setUp() is called so need to init here
        $repo = Bootstrap::getObjectManager()->get(
            CustomerRepositoryInterface::class
        );
        return [
            'change firstname' => [
                function (CustomerInterface $customer) use ($repo) {
                    $customer->setFirstname('SomeNewFirstName');
                    $repo->save($customer);
                },
            ],
            'change is_subscribed' => [
                function (CustomerInterface $customer) use ($repo) {
                    $isCustomerSubscribed = $customer->getExtensionAttributes()->getIsSubscribed();
                    $customer->getExtensionAttributes()->setIsSubscribed(!$isCustomerSubscribed);
                    $repo->save($customer);
                },
            ],
            'add and delete address' => [
                function (CustomerInterface $customer, $tokenString) {
                    // create new address because default billing address cannot be deleted
                    $this->graphQlMutation(
                        $this->getCreateAddressMutation("4000 Polk St"),
                        [],
                        '',
                        ['Authorization' => 'Bearer ' . $tokenString]
                    );
                    // query for customer to cache data after address creation
                    $result = $this->graphQlQuery(
                        $this->getCustomerQuery(),
                        [],
                        '',
                        ['Authorization' => 'Bearer ' . $tokenString]
                    );
                    // assert that cache record exists for given customer
                    $this->assertCurrentCustomerCacheRecordExists($customer);

                    $addressId = $result['customer']['addresses'][1]['id'];
                    $result = $this->graphQlMutation(
                        $this->getDeleteAddressMutation($addressId),
                        [],
                        '',
                        ['Authorization' => 'Bearer ' . $tokenString]
                    );
                    $this->assertTrue($result['deleteCustomerAddress']);
                },
            ],
            'update address' => [
                function (CustomerInterface $customer, $tokenString) {
                    // query for customer to cache data after address creation
                    $result = $this->graphQlQuery(
                        $this->getCustomerQuery(),
                        [],
                        '',
                        ['Authorization' => 'Bearer ' . $tokenString]
                    );

                    $addressId = $result['customer']['addresses'][0]['id'];
                    $result = $this->graphQlMutation(
                        $this->getUpdateAddressStreetMutation($addressId, "8000 New St"),
                        [],
                        '',
                        ['Authorization' => 'Bearer ' . $tokenString]
                    );
                    $this->assertEquals($addressId, $result['updateCustomerAddress']['id']);
                    $this->assertEquals("8000 New St", $result['updateCustomerAddress']['street'][0]);
                },
            ],
        ];
    }

    /**
     * @param string $streetAddress
     * @return string
     */
    private function getCreateAddressMutation($streetAddress)
    {
        return <<<MUTATIONCREATE
mutation{
    createCustomerAddress(input: {
        city: "Houston",
        company: "Customer Company",
        country_code: US,
        fax: "12341234567",
        firstname: "User",
        lastname: "Lastname",
        postcode: "77023",
        region: {
            region_code: "TX",
            region_id: 57
        },
        street: ["{$streetAddress}"],
        telephone: "12340987654"
    }) {
        city
        country_code
        firstname
        id
        lastname
        postcode
        region_id
        street
        telephone
    }
}
MUTATIONCREATE;
    }

    /**
     * @param int $addressId
     * @param string $streetAddress
     * @return string
     */
    private function getUpdateAddressStreetMutation($addressId, $streetAddress)
    {
        return <<<MUTATIONUPDATE
mutation{
  updateCustomerAddress(
    id: {$addressId}
    input: {
      street: ["{$streetAddress}"]
    }
  ) {
    id
    street
  }
}
MUTATIONUPDATE;
    }

    /**
     * @param int $addressId
     * @return string
     */
    private function getDeleteAddressMutation($addressId)
    {
        return <<<MUTATIONDELETE
mutation{
    deleteCustomerAddress(id: {$addressId})
}
MUTATIONDELETE;
    }

    private function assertTagsByCacheKeyAndCustomer(string $cacheKey, CustomerInterface $customer): void
    {
        $lowLevelFrontendCache = $this->graphQlResolverCache->getLowLevelFrontend();
        $cacheIdPrefix = $lowLevelFrontendCache->getOption('cache_id_prefix');
        $metadatas = $lowLevelFrontendCache->getMetadatas($cacheKey);
        $tags = $metadatas['tags'];

        $this->assertEqualsCanonicalizing(
            [
                $cacheIdPrefix . strtoupper(Customer::ENTITY) . '_' . $customer->getId(),
                $cacheIdPrefix . strtoupper(GraphQlResolverCache::CACHE_TAG),
                $cacheIdPrefix . 'MAGE',
            ],
            $tags
        );
    }

    private function getCacheKeyForCustomerResolver(): string
    {
        $resolverMock = $this->getMockBuilder(CustomerResolver::class)
            ->disableOriginalConstructor()
            ->getMock();

        /** @var ProviderInterface $cacheKeyCalculatorProvider */
        $cacheKeyCalculatorProvider = Bootstrap::getObjectManager()->get(ProviderInterface::class);

        $cacheKeyFactor = $cacheKeyCalculatorProvider
            ->getKeyCalculatorForResolver($resolverMock)
            ->calculateCacheKey();

        $cacheKeyQueryPayloadMetadata = CustomerResolver::class . '\Interceptor[]';

        $cacheKeyParts = [
            GraphQlResolverCache::CACHE_TAG,
            $cacheKeyFactor,
            sha1($cacheKeyQueryPayloadMetadata)
        ];

        // strtoupper is called in \Magento\Framework\Cache\Frontend\Adapter\Zend::_unifyId
        return strtoupper(implode('_', $cacheKeyParts));
    }

    private function getCustomerQuery(): string
    {
        return <<<QUERY
        {
          customer {
            id
            firstname
            lastname
            email
            is_subscribed
            addresses {
              id
              street
              city
              region {
                region
              }
              postcode
            }
          }
        }
        QUERY;
    }

    /**
     * Test that updated customer email is returned in the response
     *
     * @throws Exception
     */
    #[
        DbIsolation(false),
        DataFixture(CustomerFixture::class, ['email' => 'customer@example.com'], as: 'customer'),
    ]
    #[AllowMockObjectsWithoutExpectations]
    public function testChangeEmailSuccessfully(): void
    {
        $currentPassword = 'password';
        $updatedEmail = 'customer2@example.com';
        $query
            = <<<QUERY
mutation {
  updateCustomerEmail(
    email: "$updatedEmail",
    password: "$currentPassword"
  ) {
  customer {
    email
    }
  }
}
QUERY;
        $customer = $this->customerRepository->get('customer@example.com');
        $customerToken = $this->generateCustomerToken(
            $customer->getEmail(),
            'password'
        );
        $response = $this->graphQlMutation(
            $query,
            [],
            '',
            ['Authorization' => 'Bearer ' . $customerToken]
        );

        $this->assertEquals($updatedEmail, $response['updateCustomerEmail']['customer']['email']);
    }

    /**
     * Scenario: A cached non-default address is deleted via deleteCustomerAddressV2 with no concurrent requests
     * Expected: Subsequent customer queries exclude the deleted address and keep the default one
     */
    #[
        DbIsolation(false),
        DataFixture(CustomerFixture::class, ['email' => 'customer@example.com'], as: 'customer'),
    ]
    #[AllowMockObjectsWithoutExpectations]
    public function testDeleteCachedAddressWithoutConcurrencyRemovesItFromSubsequentQueries(): void
    {
        $token = $this->generateCustomerToken('customer@example.com', 'password');
        $addressId = $this->createAddressViaGraphQl($token, 'Sequential Street');

        // two reads: the second one is served from the resolver cache
        $this->assertContains($addressId, $this->fetchAddressIds($token));
        $this->assertContains($addressId, $this->fetchAddressIds($token));

        $response = $this->postGraphQl($this->getDeleteAddressV2Mutation($addressId), $token);
        $this->assertTrue($response['data']['deleteCustomerAddressV2']);

        $this->assertNotContains($addressId, $this->fetchAddressIds($token));
        $this->assertNotContains($addressId, $this->fetchAddressIds($token));
    }

    /**
     * Scenario: One of two addresses is deleted via deleteCustomerAddressV2 while customer queries are in flight
     * Expected: Deletion succeeds and the other address remains in every subsequent customer query
     */
    #[
        DbIsolation(false),
        DataFixture(CustomerFixture::class, ['email' => 'customer@example.com'], as: 'customer'),
    ]
    #[AllowMockObjectsWithoutExpectations]
    public function testDeleteOneOfTwoAddressesDuringConcurrentCustomerQueriesKeepsTheOtherAddress(): void
    {
        $token = $this->generateCustomerToken('customer@example.com', 'password');
        $keptAddressId = $this->createAddressViaGraphQl($token, 'Kept Street');
        $deletedAddressId = $this->createAddressViaGraphQl($token, 'Deleted Street');
        $this->assertEqualsCanonicalizing(
            [$keptAddressId, $deletedAddressId],
            $this->fetchAddressIds($token),
            'Precondition failed: customer should have exactly the two created addresses'
        );

        $this->runDeletionAmongConcurrentReads($token, $deletedAddressId, 1);

        for ($read = 1; $read <= 3; $read++) {
            $this->assertSame(
                [$keptAddressId],
                $this->fetchAddressIds($token),
                sprintf('Read %d: the customer query must contain exactly the address that was not deleted', $read)
            );
        }
    }

    /**
     * Scenario: One of two cached addresses is deleted via deleteCustomerAddressV2 with no concurrent requests
     * Expected: Subsequent customer queries contain exactly the address that was not deleted
     */
    #[
        DbIsolation(false),
        DataFixture(CustomerFixture::class, ['email' => 'customer@example.com'], as: 'customer'),
    ]
    #[AllowMockObjectsWithoutExpectations]
    public function testSerialDeletionOfOneOfTwoAddressesLeavesExactlyTheOtherAddress(): void
    {
        $token = $this->generateCustomerToken('customer@example.com', 'password');
        $keptAddressId = $this->createAddressViaGraphQl($token, 'Kept Street');
        $deletedAddressId = $this->createAddressViaGraphQl($token, 'Deleted Street');
        $this->assertEqualsCanonicalizing([$keptAddressId, $deletedAddressId], $this->fetchAddressIds($token));
        $this->assertEqualsCanonicalizing([$keptAddressId, $deletedAddressId], $this->fetchAddressIds($token));

        $response = $this->postGraphQl($this->getDeleteAddressV2Mutation($deletedAddressId), $token);
        $this->assertTrue($response['data']['deleteCustomerAddressV2']);

        $this->assertSame([$keptAddressId], $this->fetchAddressIds($token));
        $this->assertSame([$keptAddressId], $this->fetchAddressIds($token));
    }

    /**
     * Fire deleteCustomerAddressV2 and several customer queries as independent overlapping HTTP requests
     *
     * Reads are started before, right after and at small offsets after the delete request, so that some of them
     * hit the window between resolver cache invalidation and transaction commit. Fails closed: every request must
     * complete with HTTP 200, valid JSON, no GraphQL errors and the data it asked for.
     *
     * @param string $token
     * @param int $addressId
     * @param int $round
     * @return void
     */
    private function runDeletionAmongConcurrentReads(string $token, int $addressId, int $round): void
    {
        $multi = curl_multi_init();
        $handles = ['delete' => $this->createCurlHandle($this->getDeleteAddressV2Mutation($addressId), $token)];
        $readers = [];
        for ($i = 0; $i < 2; $i++) {
            $readers['pre' . $i] = $this->createCurlHandle($this->getAddressIdsQuery(), $token);
        }
        foreach ($readers as $key => $handle) {
            $handles[$key] = $handle;
            curl_multi_add_handle($multi, $handle);
        }
        curl_multi_add_handle($multi, $handles['delete']);
        $running = 0;
        curl_multi_exec($multi, $running);
        $handles += $this->addStaggeredReaders($multi, $token);

        $results = $this->drainConcurrentRequests($multi, $handles, $round);
        $this->assertConcurrentResponsesValid($results, $round);
    }

    /**
     * Start customer queries one by one at small offsets after the delete request is already in flight
     *
     * @param \CurlMultiHandle $multi
     * @param string $token
     * @return \CurlHandle[]
     */
    private function addStaggeredReaders(\CurlMultiHandle $multi, string $token): array
    {
        $handles = [];
        $running = 0;
        for ($i = 0; $i < self::CONCURRENCY_READERS_AFTER_DELETE; $i++) {
            usleep(self::CONCURRENCY_READER_OFFSET_US);
            $handles['post' . $i] = $this->createCurlHandle($this->getAddressIdsQuery(), $token);
            curl_multi_add_handle($multi, $handles['post' . $i]);
            curl_multi_exec($multi, $running);
        }
        return $handles;
    }

    /**
     * Wait for all requests of a curl multi handle to complete, then collect and release their responses
     *
     * @param \CurlMultiHandle $multi
     * @param \CurlHandle[] $handles
     * @param int $round
     * @return array
     */
    private function drainConcurrentRequests(\CurlMultiHandle $multi, array $handles, int $round): array
    {
        $running = 0;
        $deadline = microtime(true) + 60;
        do {
            curl_multi_exec($multi, $running);
            if ($running) {
                curl_multi_select($multi, 0.05);
            }
        } while ($running && microtime(true) < $deadline);

        $results = [];
        foreach ($handles as $key => $handle) {
            $results[$key] = [
                'body' => curl_multi_getcontent($handle),
                'code' => curl_getinfo($handle, CURLINFO_HTTP_CODE),
                'error' => curl_error($handle),
            ];
            curl_multi_remove_handle($multi, $handle);
        }
        curl_multi_close($multi);

        $this->assertFalse((bool)$running, sprintf('Round %d: not all concurrent requests completed', $round));
        return $results;
    }

    /**
     * Assert every concurrent response completed successfully and returned the data it asked for
     *
     * @param array $results
     * @param int $round
     * @return void
     */
    private function assertConcurrentResponsesValid(array $results, int $round): void
    {
        foreach ($results as $key => $result) {
            $this->assertSame('', $result['error'], sprintf('Round %d, %s: transport error', $round, $key));
            $this->assertSame(200, $result['code'], sprintf('Round %d, %s: non-200 response', $round, $key));
            $decoded = json_decode((string)$result['body'], true);
            $this->assertIsArray($decoded, sprintf('Round %d, %s: malformed JSON', $round, $key));
            $this->assertArrayNotHasKey('errors', $decoded, sprintf(
                'Round %d, %s: GraphQL errors: %s',
                $round,
                $key,
                json_encode($decoded['errors'] ?? null)
            ));
            $this->assertIsArray($decoded['data'] ?? null, sprintf('Round %d, %s: missing data', $round, $key));
            if ($key === 'delete') {
                $this->assertTrue(
                    $decoded['data']['deleteCustomerAddressV2'] ?? null,
                    sprintf('Round %d: deleteCustomerAddressV2 did not return true', $round)
                );
            } else {
                $this->assertIsArray(
                    $decoded['data']['customer']['addresses'] ?? null,
                    sprintf('Round %d, %s: customer addresses missing', $round, $key)
                );
            }
        }
    }

    /**
     * Create a prepared curl handle posting a GraphQL document as the given customer
     *
     * @param string $query
     * @param string $token
     * @return \CurlHandle
     */
    private function createCurlHandle(string $query, string $token): \CurlHandle
    {
        $handle = curl_init(rtrim(TESTS_BASE_URL, '/') . '/graphql');
        curl_setopt_array($handle, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode(['query' => $query]),
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 60,
            CURLOPT_HTTPHEADER => [
                'Content-Type: application/json',
                'Accept: application/json',
                'Authorization: Bearer ' . $token,
            ],
        ]);
        return $handle;
    }

    /**
     * Execute a GraphQL document over HTTP and return the decoded body, failing on any error
     *
     * @param string $query
     * @param string $token
     * @return array
     */
    private function postGraphQl(string $query, string $token): array
    {
        $handle = $this->createCurlHandle($query, $token);
        $body = curl_exec($handle);
        $code = curl_getinfo($handle, CURLINFO_HTTP_CODE);
        $error = curl_error($handle);
        $this->assertSame('', $error, 'Transport error');
        $this->assertSame(200, $code, 'Non-200 response: ' . $body);
        $decoded = json_decode((string)$body, true);
        $this->assertIsArray($decoded, 'Malformed JSON');
        $this->assertArrayNotHasKey('errors', $decoded, 'GraphQL errors: ' . json_encode($decoded['errors'] ?? null));
        $this->assertIsArray($decoded['data'] ?? null, 'Missing data');
        return $decoded;
    }

    /**
     * Create an address for the customer through GraphQL
     *
     * @param string $token
     * @param string $street
     * @return int
     */
    private function createAddressViaGraphQl(string $token, string $street): int
    {
        $response = $this->postGraphQl($this->getCreateAddressMutation($street), $token);
        return (int)$response['data']['createCustomerAddress']['id'];
    }

    /**
     * Fetch ids of the customer's addresses through the (resolver-cached) customer query
     *
     * @param string $token
     * @return int[]
     */
    private function fetchAddressIds(string $token): array
    {
        $response = $this->postGraphQl($this->getAddressIdsQuery(), $token);
        return array_map(
            static fn(array $address): int => (int)$address['id'],
            $response['data']['customer']['addresses']
        );
    }

    /**
     * @return string
     */
    private function getAddressIdsQuery(): string
    {
        return '{ customer { id email addresses { id street } } }';
    }

    /**
     * @param int $addressId
     * @return string
     */
    private function getDeleteAddressV2Mutation(int $addressId): string
    {
        $uid = base64_encode((string)$addressId);
        return 'mutation { deleteCustomerAddressV2(uid: "' . $uid . '") }';
    }

    /**
     * Generate customer token
     *
     * @param string $email
     * @param string $password
     * @param string $storeCode
     * @return string
     * @throws Exception
     */
    private function generateCustomerToken(string $email, string $password, string $storeCode = 'default'): string
    {
        $query = <<<MUTATION
mutation {
	generateCustomerToken(
        email: "{$email}"
        password: "{$password}"
    ) {
        token
    }
}
MUTATION;

        $response = $this->graphQlMutation(
            $query,
            [],
            '',
            [
                'Store' => $storeCode,
            ]
        );

        return $response['generateCustomerToken']['token'];
    }
}
