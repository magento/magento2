<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CustomerGraphQl\Test\Integration\Customer;

use GraphQL\Type\Definition\ObjectType;
use GraphQL\Language\AST\OperationDefinitionNode;
use Magento\Customer\Api\AddressRepositoryInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Test\Fixture\CustomerWithAddresses;
use Magento\Customer\Model\AddressFactory;
use Magento\Customer\Model\CustomerRegistry;
use Magento\Customer\Model\ResourceModel\Address as AddressResource;
use Magento\Customer\Model\ResourceModel\AddressRepository;
use Magento\CustomerGraphQl\Test\Integration\Model\AfterContextActionProcessor;
use Magento\CustomerGraphQl\Test\Integration\Model\ConcurrentActionTransactionManager;
use Magento\CustomerGraphQl\Test\Integration\Model\ControlledCacheBackend;
use Magento\CustomerGraphQl\Test\Integration\Model\NoActionProcessor;
use Magento\CustomerGraphQl\Model\Customer\ExtractCustomerData;
use Magento\CustomerGraphQl\Model\Resolver\Customer as CustomerResolver;
use Magento\CustomerGraphQl\Model\Resolver\CustomerAddresses as CustomerAddressesResolver;
use Magento\Eav\Model\Entity\Context as EavContext;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Model\ResourceModel\Db\TransactionManagerInterface;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\Framework\Interception\PluginList\PluginList;
use Magento\Framework\Interception\PluginListInterface;
use Magento\Framework\ObjectManager\ConfigInterface as ObjectManagerConfig;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\GraphQl\Controller\GraphQl;
use Magento\GraphQl\Model\Query\ContextExtensionInterface;
use Magento\GraphQl\Model\Query\ContextInterface;
use Magento\Framework\Cache\CacheConstants;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\GraphQlResolverCache\Model\Plugin\Resolver\Cache as ResolverCachePlugin;
use Magento\GraphQlResolverCache\Model\Resolver\Result\CacheKey\Calculator as KeyCalculator;
use Magento\GraphQlResolverCache\Model\Resolver\Result\CacheKey\Calculator\ProviderInterface;
use Magento\GraphQlResolverCache\Model\Resolver\Result\TagResolver;
use Magento\GraphQlResolverCache\Observer\InvalidateGraphQlResolverCacheObserver;
use Magento\GraphQlResolverCache\Model\Resolver\Result\Type as GraphQlResolverCache;
use Magento\GraphQl\Model\Query\ContextFactory;
use Magento\GraphQl\Model\Query\ContextFactoryInterface;
use Magento\Integration\Api\CustomerTokenServiceInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Cache;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\Framework\Serialize\SerializerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

/**
 * Integration coverage for the customer address deletion flow with the GraphQL resolver cache.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class AddressDeletionResolverCacheTest extends TestCase
{
    private const STALE_CACHE_KEY = 'ADDRESS_DELETION_CONCURRENT_READER_ENTRY';

    /**
     * @var ObjectManagerInterface
     */
    private $objectManager;

    /**
     * @var GraphQlResolverCache
     */
    private $realCache;

    protected function setUp(): void
    {
        $this->objectManager = Bootstrap::getObjectManager();
        $this->realCache = $this->objectManager->get(GraphQlResolverCache::class);
        $this->resetRequestState();
        $this->useTransactionManager(ConcurrentActionTransactionManager::class);
    }

    protected function tearDown(): void
    {
        $this->objectManager->addSharedInstance($this->realCache, GraphQlResolverCache::class);
        $this->forgetResolverCacheConsumers();
        $this->resetRequestState();
        ConcurrentActionTransactionManager::arm(null);
        AfterContextActionProcessor::arm(null);
        $this->useContextProcessor(false);
        $this->useTransactionManager(TransactionManagerInterface::class);
        $this->objectManager->get(GraphQlResolverCache::class)->clean();
    }

    /**
     * Make the EAV entity context (and everything built on it) use the given transaction manager type
     *
     * @param string $type
     * @return void
     */
    private function useTransactionManager(string $type): void
    {
        $this->objectManager->configure([
            EavContext::class => ['arguments' => ['transactionManager' => ['instance' => $type]]],
        ]);
        // drop already-created instances so that they are rebuilt with the configured transaction manager
        foreach ([
            EavContext::class,
            AddressResource::class,
            AddressRepositoryInterface::class,
            AddressRepository::class,
        ] as $sharedType) {
            $this->objectManager->removeSharedInstance($sharedType);
        }
    }

    /**
     * Scenario: A customer address is deleted and a concurrent customer query re-populates the resolver cache with
     *           the still-visible row after the deletion invalidated the cache but before the deletion committed
     * Expected: After the deletion has committed, no resolver cache entry of that customer is left behind
     */
    #[
        Cache('graphql_query_resolver_result', true),
        DataFixture(CustomerWithAddresses::class, as: 'customer'),
    ]
    public function testDeleteAddressDiscardsResolverCacheEntryWrittenByConcurrentReaderBeforeCommit(): void
    {
        /** @var CustomerInterface $customer */
        $customer = DataFixtureStorageManager::getStorage()->get('customer');
        $addresses = $customer->getAddresses();
        $addressToDelete = end($addresses);
        $this->assertGreaterThan(1, count($addresses), 'Precondition: customer should have several addresses');

        /** @var GraphQlResolverCache $resolverCache */
        $resolverCache = $this->objectManager->get(GraphQlResolverCache::class);
        /** @var TagResolver $tagResolver */
        $tagResolver = $this->objectManager->get(TagResolver::class);
        $customerModel = $this->objectManager->get(CustomerRegistry::class)
            ->retrieve($customer->getId());
        $tags = $tagResolver->getTags($customerModel);
        $this->assertNotEmpty($tags, 'Precondition: customer must produce resolver cache tags');

        // the concurrent reader misses the (just invalidated) cache, still sees the row and saves its result
        ConcurrentActionTransactionManager::arm(
            static function () use ($resolverCache, $tags): void {
                $resolverCache->save('stale-customer-payload-with-address', self::STALE_CACHE_KEY, $tags);
            }
        );

        $this->objectManager->get(AddressRepositoryInterface::class)->deleteById($addressToDelete->getId());

        $this->assertFalse(
            ConcurrentActionTransactionManager::isArmed(),
            'Precondition: the concurrent reader must have written inside the pre-commit window'
        );
        $this->assertFalse(
            $resolverCache->test(self::STALE_CACHE_KEY),
            'Resolver cache entry of the customer written before the deletion commit survived the deletion'
        );
    }

    /**
     * Scenario: A customer address is deleted while a resolver cache entry of that customer exists beforehand
     * Expected: The entry is invalidated by the deletion (control for the tags used by the concurrent-reader case)
     */
    #[
        Cache('graphql_query_resolver_result', true),
        DataFixture(CustomerWithAddresses::class, as: 'customer'),
    ]
    public function testDeleteAddressInvalidatesExistingResolverCacheEntry(): void
    {
        /** @var CustomerInterface $customer */
        $customer = DataFixtureStorageManager::getStorage()->get('customer');
        $addresses = $customer->getAddresses();
        $addressToDelete = end($addresses);

        $resolverCache = $this->objectManager->get(GraphQlResolverCache::class);
        $customerModel = $this->objectManager->get(CustomerRegistry::class)->retrieve($customer->getId());
        $tags = $this->objectManager->get(TagResolver::class)->getTags($customerModel);
        $resolverCache->save('customer-payload-with-address', self::STALE_CACHE_KEY, $tags);
        $this->assertNotFalse($resolverCache->test(self::STALE_CACHE_KEY), 'Precondition: entry must be cached');

        $this->objectManager->get(AddressRepositoryInterface::class)->deleteById($addressToDelete->getId());

        $this->assertFalse($resolverCache->test(self::STALE_CACHE_KEY));
    }

    /**
     * Scenario: The cached customer resolver computes its result from the customer with all addresses, the address
     * is deleted and committed while the resolver is still running, and only then the result gets cached
     * Expected: The next resolve of the same customer is not served the pre-deletion result from the resolver cache
     */
    #[
        AppArea('graphql'),
        Cache('graphql_query_resolver_result', true),
        DataFixture(CustomerWithAddresses::class, as: 'customer'),
    ]
    public function testResolverResultComputedAcrossAddressDeletionIsNotServedFromCache(): void
    {
        /** @var CustomerInterface $customer */
        $customer = DataFixtureStorageManager::getStorage()->get('customer');
        $customerId = (int)$customer->getId();
        $addresses = $customer->getAddresses();
        $addressIdToDelete = (int)end($addresses)->getId();
        $customerRepository = $this->objectManager->get(CustomerRepositoryInterface::class);
        $extractCustomerData = $this->objectManager->get(ExtractCustomerData::class);
        $subject = $this->objectManager->get(CustomerResolver::class);
        $plugin = $this->objectManager->get(ResolverCachePlugin::class);
        $field = $this->createStub(Field::class);
        $info = $this->createStub(ResolveInfo::class);
        $info->operation = new OperationDefinitionNode(['operation' => 'query']);
        $info->returnType = new ObjectType(['name' => 'Customer', 'fields' => []]);
        $context = $this->createContext($customerId);
        $resolve = static fn (callable $proceed) => $plugin->aroundResolve(
            $subject,
            static fn () => $proceed(),
            $field,
            $context,
            $info
        );
        $addressIds = fn (array $data): array => $this->addressIds($data);

        // the reader loads the customer with all addresses, then the address is deleted and committed (including
        // the post-commit cache invalidation) before the reader's result is saved to the cache
        $resolve(function () use (
            $customerRepository,
            $extractCustomerData,
            $customerId,
            $addressIdToDelete,
            $addressIds
        ) {
            $preDeletionResult = $extractCustomerData->execute($customerRepository->getById($customerId));
            $this->assertContains(
                $addressIdToDelete,
                $addressIds($preDeletionResult),
                'Precondition: the reader must see the address before the deletion'
            );
            $this->objectManager->get(AddressRepositoryInterface::class)->deleteById($addressIdToDelete);
            return $preDeletionResult;
        });

        $freshResult = $resolve(
            fn () => $extractCustomerData->execute($customerRepository->getById($customerId))
        );

        $this->assertNotContains(
            $addressIdToDelete,
            $addressIds($freshResult),
            'Deleted address is served from the resolver cache after the deletion has committed'
        );
    }

    /**
     * Scenario: A logged-in customer queries own addresses through the GraphQL controller, and one address is
     *           deleted and committed (with cache invalidation) by another process after the GraphQL context
     *           (customer with addresses) is built but before the customer resolver runs
     * Expected: The next customer query does not return the deleted address from the resolver cache
     */
    #[
        AppArea('graphql'),
        Cache('graphql_query_resolver_result', true),
        DataFixture(CustomerWithAddresses::class, as: 'customer'),
    ]
    public function testAddressDeletedAfterContextBuildIsNotServedFromCacheByNextQuery(): void
    {
        /** @var CustomerInterface $customer */
        $customer = DataFixtureStorageManager::getStorage()->get('customer');
        $customerId = (int)$customer->getId();
        $addresses = $customer->getAddresses();
        $addressIdToDelete = (int)end($addresses)->getId();
        $originalIds = array_map(
            static fn (\Magento\Customer\Model\Address $address): int => (int)$address->getId(),
            $addresses
        );
        sort($originalIds);
        $remainingIds = array_values(array_diff($originalIds, [$addressIdToDelete]));
        $token = $this->objectManager->get(CustomerTokenServiceInterface::class)
            ->createCustomerAccessToken($customer->getEmail(), 'password');
        $customerRegistry = $this->objectManager->get(CustomerRegistry::class);

        // another process deletes the address through its own model instance, so the customer model preloaded by
        // the context build (with its addresses) is left stale, exactly as the request in flight would see it
        AfterContextActionProcessor::arm(function () use ($addressIdToDelete): void {
            $address = $this->objectManager->create(AddressFactory::class)->create()->load($addressIdToDelete);
            $address->delete();
        });
        $this->useContextProcessor(true);
        $firstIds = $this->queryAddressIds($token);
        $this->assertFalse(
            AfterContextActionProcessor::isArmed(),
            'Precondition: the address must be deleted after the context build'
        );
        sort($firstIds);
        $this->assertContains(
            $firstIds,
            [$originalIds, $remainingIds],
            'The older query may return its original snapshot or the current address list'
        );

        // the next request is a fresh process: no preloaded customer, no injected deletion
        $this->useContextProcessor(false);
        $customerRegistry->remove($customerId);
        $secondIds = $this->queryAddressIds($token);

        $this->assertNotContains(
            $addressIdToDelete,
            $secondIds,
            'Deleted address is served from the resolver cache by the next customer query'
        );
    }

    /**
     * Scenario: An older customer query resolved the customer, then the address is deleted successfully
     *           right before the query publishes its result for reuse (injected at the cache write of the entry)
     * Expected: The older query may return its old snapshot, but repeated fresh queries exclude the deleted address
     *           (emulated window: in-process injection at the real cache write, not independent HTTP requests)
     */
    #[
        AppArea('graphql'),
        Cache('graphql_query_resolver_result', true),
        DataFixture(CustomerWithAddresses::class, as: 'customer'),
    ]
    public function testDeletionBetweenFreshnessCheckAndCachePublicationIsNotServedFromCache(): void
    {
        [$customerId, $deletedId] = $this->getCustomerAndLastAddressId('customer');
        $this->warmCacheThenInvalidate($customerId);
        $deleted = false;
        $cache = $this->createDelegatingCache([
            'beforeEntrySave' => function () use (&$deleted, $deletedId): void {
                if (!$deleted) {
                    $deleted = true;
                    $this->deleteAddress($deletedId);
                }
            },
        ]);
        $older = $this->createReader($customerId, ['graphQlResolverCache' => $cache]);

        $olderRuns = 0;
        $inFlight = $older['resolve'](function () use (&$olderRuns, $older) {
            $olderRuns++;
            return $older['load']();
        });

        $this->assertSame(1, $olderRuns, 'Precondition: the older query must miss the cache and resolve');
        $this->assertContains(
            $deletedId,
            array_map('intval', array_column($inFlight['addresses'], 'id')),
            'Precondition: the older parent result must hold the pre-deletion snapshot'
        );
        $this->assertTrue($deleted, 'Precondition: the deletion must happen right before the cache write');
        $this->assertNotContains($deletedId, $this->addressIds($older['load']()), 'Precondition: row is gone');
        foreach ([1, 2] as $attempt) {
            $this->assertNotContains(
                $deletedId,
                $this->addressIds($this->createReader($customerId)['resolve']()),
                'Fresh query ' . $attempt . ' returned the address deleted before the older query published'
            );
        }
    }

    /**
     * Scenario: An older customer query is in flight, the address is deleted successfully, and further queries begin
     *           while the older query is still running: during its resolving and while it publishes its result
     * Expected: Each query begun after the deletion excludes the deleted address, as do later fresh queries
     *           (emulated overlap with a suspended in-process reader, not independent HTTP requests)
     */
    #[
        AppArea('graphql'),
        Cache('graphql_query_resolver_result', true),
        DataFixture(CustomerWithAddresses::class, as: 'customer'),
    ]
    public function testQueriesBegunAfterDeletionExcludeAddressWhileOlderQueryIsStillRunning(): void
    {
        [$customerId, $deletedId] = $this->getCustomerAndLastAddressId('customer');
        $this->warmCacheThenInvalidate($customerId);
        $duringPublication = [];
        $cache = $this->createDelegatingCache([
            'afterEntrySave' => function () use ($customerId, &$duringPublication): void {
                $duringPublication[] = $this->addressIds($this->createReader($customerId)['resolve']());
            },
        ]);
        $older = $this->createReader($customerId, ['graphQlResolverCache' => $cache]);
        $fiber = $this->suspendReaderAfterLoad($older);
        $this->assertTrue($fiber->isSuspended(), 'Precondition: the older query must be in flight');

        $this->deleteAddress($deletedId);
        $duringResolving = $this->addressIds($this->createReader($customerId)['resolve']());
        $fiber->resume();

        $this->assertCount(1, $duringPublication, 'Precondition: a query must have begun during the publication');
        $this->assertNotContains($deletedId, $duringResolving, 'Query begun after deletion, older one resolving');
        foreach ($duringPublication as $ids) {
            $this->assertNotContains(
                $deletedId,
                $ids,
                'Query begun after deletion, while the older query was publishing its result, got the address'
            );
        }
        $this->assertNotContains($deletedId, $this->addressIds($this->createReader($customerId)['resolve']()));
        $this->assertNotContains($deletedId, $this->addressIds($this->createReader($customerId)['resolve']()));
    }

    /**
     * Scenario: Two invalidations of the same customer overlap and complete in the opposite order to which they
     *           began, the later-beginning one being the successful address deletion, while an older query that
     *           loaded the pre-deletion data is still in flight
     * Expected: The older query's snapshot does not become reusable: repeated fresh queries exclude the address
     *           (emulated: the first invalidation is stalled at its first cache write, query suspended in-process)
     */
    #[
        AppArea('graphql'),
        Cache('graphql_query_resolver_result', true),
        DataFixture(CustomerWithAddresses::class, as: 'customer'),
    ]
    public function testOverlappingInvalidationsCompletingOutOfOrderDoNotTrustOlderQuery(): void
    {
        [$customerId, $deletedId] = $this->getCustomerAndLastAddressId('customer');
        $this->warmCacheThenInvalidate($customerId);
        $fiber = null;
        $started = false;
        $cache = $this->createDelegatingCache([
            'beforeFirstWrite' => function () use (&$fiber, &$started, $customerId, $deletedId): void {
                $started = true;
                // the older query loads the snapshot, then the deletion begins and completes first
                $fiber = $this->suspendReaderAfterLoad($this->createReader($customerId));
                $this->deleteAddress($deletedId);
            },
        ]);
        $this->swapResolverCache($cache);
        $firstInvalidation = $this->objectManager->create(InvalidateGraphQlResolverCacheObserver::class);

        $this->fireInvalidation($firstInvalidation, $customerId);
        $this->assertTrue($started, 'Precondition: the first invalidation must stall at its first cache write');
        $this->assertTrue($fiber->isSuspended(), 'Precondition: the older query must still be in flight');
        $fiber->resume();

        $this->assertContains(
            $deletedId,
            array_map('intval', array_column($fiber->getReturn()['addresses'], 'id')),
            'Precondition: the older parent result must hold the pre-deletion snapshot'
        );
        foreach ([1, 2] as $attempt) {
            $this->assertNotContains(
                $deletedId,
                $this->addressIds($this->createReader($customerId)['resolve']()),
                'Fresh query ' . $attempt . ' reused the snapshot of the query older than the deletion'
            );
        }
    }

    /**
     * Scenario: A customer has several addresses, one is deleted successfully, either with no customer query in
     *           flight or with an older query that loaded all addresses still in flight
     * Expected: Subsequent customer queries return exactly the addresses that were not deleted
     *           (in-flight variant emulated in-process with a suspended reader)
     *
     * @param bool $queryInFlight
     */
    #[
        AppArea('graphql'),
        Cache('graphql_query_resolver_result', true),
        DataFixture(CustomerWithAddresses::class, as: 'customer'),
        DataProvider('overlapProvider'),
    ]
    public function testSerialDeletionLeavesExactlyTheOtherAddresses(bool $queryInFlight): void
    {
        /** @var CustomerInterface $customer */
        $customer = DataFixtureStorageManager::getStorage()->get('customer');
        [$customerId, $deletedId] = $this->getCustomerAndLastAddressId('customer');
        $survivors = array_values(array_diff(
            array_map(static fn ($address): int => (int)$address->getId(), $customer->getAddresses()),
            [$deletedId]
        ));
        $this->assertNotEmpty($survivors, 'Precondition: at least one address must survive');
        $fiber = $queryInFlight ? $this->suspendReaderAfterLoad($this->createReader($customerId)) : null;
        $this->createReader($customerId)['resolve'](); // the addresses are queried once, so the result is cached

        $this->deleteAddress($deletedId);
        $fiber?->resume();

        foreach ([1, 2] as $attempt) {
            $ids = $this->addressIds($this->createReader($customerId)['resolve']());
            $this->assertEqualsCanonicalizing($survivors, $ids, 'Query ' . $attempt . ' returned wrong addresses');
        }
    }

    /**
     * Data provider for the overlap of the serial deletion with customer queries
     *
     * @return array
     */
    public static function overlapProvider(): array
    {
        return ['no customer queries in flight' => [false], 'customer queries in flight' => [true]];
    }

    /**
     * Scenario: A customer's address deletion completed before the first of two identical queries began
     * Expected: Both responses hold only that customer's current data; the first stores, the second hits the cache
     */
    #[
        AppArea('graphql'),
        Cache('graphql_query_resolver_result', true),
        DataFixture(CustomerWithAddresses::class, as: 'customer'),
    ]
    public function testQueryAfterCompletedDeletionIsCachedAndServedFromCache(): void
    {
        [$customerId, $deletedId] = $this->getCustomerAndLastAddressId('customer');
        $this->deleteAddress($deletedId);

        $this->assertStableCaching($customerId, $deletedId, static function (): void {
        });
    }

    /**
     * Scenario: Another customer's address is deleted (targeted invalidation) while the first of two identical
     *           queries of an unchanged customer is running
     * Expected: The unchanged customer's first result is stored and the second query is served from the cache
     */
    #[
        AppArea('graphql'),
        Cache('graphql_query_resolver_result', true),
        DataFixture(CustomerWithAddresses::class, as: 'customer'),
        DataFixture(CustomerWithAddresses::class, as: 'other'),
    ]
    public function testOtherCustomerInvalidationDuringQueryDoesNotPreventCaching(): void
    {
        [$customerId] = $this->getCustomerAndLastAddressId('customer');
        [, $otherAddressId] = $this->getCustomerAndLastAddressId('other');

        $this->assertStableCaching($customerId, null, function () use ($otherAddressId): void {
            $this->deleteAddress($otherAddressId);
        });
    }

    /**
     * Scenario: A reusable process serves customer queries (through the GraphQL controller) of one customer, then
     *           of another customer whose address was deleted after the first request, twice
     * Expected: The second customer sees only own current addresses, and the first of its identical queries is
     *           stored while the second is served from the cache (same process as the worker; not separate HTTP)
     */
    #[
        AppArea('graphql'),
        Cache('graphql_query_resolver_result', true),
        DataFixture(CustomerWithAddresses::class, as: 'customer'),
        DataFixture(CustomerWithAddresses::class, as: 'other'),
    ]
    public function testReusedWorkerServingAnotherCustomerKeepsIsolationAndCaching(): void
    {
        /** @var CustomerInterface $first */
        $first = DataFixtureStorageManager::getStorage()->get('customer');
        /** @var CustomerInterface $second */
        $second = DataFixtureStorageManager::getStorage()->get('other');
        [, $deletedId] = $this->getCustomerAndLastAddressId('other');
        $tokenService = $this->objectManager->get(CustomerTokenServiceInterface::class);
        $stored = 0;
        $served = 0;
        $email = $second->getEmail();
        $cache = $this->createDelegatingCache([
            'afterEntrySave' => static function ($data) use (&$stored, $email): void {
                $stored += str_contains((string)$data, $email) ? 1 : 0;
            },
            'afterLoad' => static function ($data) use (&$served, $email): void {
                $served += is_string($data) && str_contains($data, $email) ? 1 : 0;
            },
        ]);
        $this->swapResolverCache($cache);

        $this->queryAddressIds($tokenService->createCustomerAccessToken($first->getEmail(), 'password'));
        $this->deleteAddress($deletedId);
        $survivors = array_values(array_diff(
            array_map(static fn ($address): int => (int)$address->getId(), $second->getAddresses()),
            [$deletedId]
        ));
        $secondToken = $tokenService->createCustomerAccessToken($email, 'password');
        $stored = $served = 0;
        $firstIds = $this->queryAddressIds($secondToken);
        $storedByFirstQuery = $stored;
        $servedBeforeSecondQuery = $served;
        $secondIds = $this->queryAddressIds($secondToken);

        $this->assertEqualsCanonicalizing($survivors, $firstIds, 'First query shows data of another customer');
        $this->assertEqualsCanonicalizing($survivors, $secondIds, 'Second query shows data of another customer');
        $this->assertGreaterThan(0, $storedByFirstQuery, 'The first query result was not stored');
        $this->assertSame($storedByFirstQuery, $stored, 'The second query must not store its result again');
        $this->assertGreaterThan($servedBeforeSecondQuery, $served, 'The second query was not served from cache');
    }

    /**
     * Scenario: An older customer query holds data from before a successful address deletion, evidence of the
     *           invalidation is lost ("typeClean", "eviction" or "expiry"), and the older query then publishes
     * Expected: Queries begun after the deletion, during and after the older query, return the current addresses
     *           (emulated with a controlled cache backend; expiry uses its clock, no real waiting)
     *
     * @param string $loss
     */
    #[
        AppArea('graphql'),
        Cache('graphql_query_resolver_result', true),
        DataFixture(CustomerWithAddresses::class, as: 'customer'),
        DataProvider('invalidationEvidenceLossProvider'),
    ]
    public function testQueriesReturnCurrentAddressesWhenInvalidationEvidenceIsLost(string $loss): void
    {
        [$customerId, $deletedId] = $this->getCustomerAndLastAddressId('customer');
        $backend = new ControlledCacheBackend();
        $cache = $this->createControlledCache($backend);
        $this->swapResolverCache($cache);
        $this->warmCacheThenInvalidate($customerId, ['graphQlResolverCache' => $cache]);
        $older = $this->createReader($customerId, ['graphQlResolverCache' => $cache]);
        $fiber = $this->suspendReaderAfterLoad($older);
        $this->assertTrue($fiber->isSuspended(), 'Precondition: the older query must miss and be in flight');

        $this->deleteAddress($deletedId);
        // the invalidation of the deletion reaches the controlled cache the way the real post-commit one does
        $this->fireInvalidation(
            $this->objectManager->create(
                InvalidateGraphQlResolverCacheObserver::class,
                ['graphQlResolverCache' => $cache]
            ),
            $customerId
        );
        match ($loss) {
            'typeClean' => $cache->clean(CacheConstants::CLEANING_MODE_ALL),
            'eviction' => $backend->evictEverything(),
            'expiry' => $backend->advanceClock(7 * 24 * 3600),
        };
        $duringResolving = $this->addressIds(
            $this->createReader($customerId, ['graphQlResolverCache' => $cache])['resolve']()
        );
        $fiber->resume();

        $this->assertTrue($fiber->isTerminated(), 'Precondition: the older query must have published its result');
        $this->assertNotContains($deletedId, $duringResolving, 'Query begun after deletion got the address');
        foreach ([1, 2] as $attempt) {
            $ids = $this->addressIds(
                $this->createReader($customerId, ['graphQlResolverCache' => $cache])['resolve']()
            );
            $this->assertNotContains($deletedId, $ids, 'Query ' . $attempt . ' trusted a snapshot after ' . $loss);
        }
    }

    /**
     * Data provider for the kinds of invalidation evidence loss
     *
     * @return array
     */
    public static function invalidationEvidenceLossProvider(): array
    {
        return ['cache type clean' => ['typeClean'], 'eviction' => ['eviction'], 'expiry' => ['expiry']];
    }

    /**
     * Query the customer addresses until they are cached (proved by a cache hit), then invalidate them legitimately
     *
     * The invalidation is the one of an unrelated save of the customer, so a later query legitimately misses the
     * cache with no stale entry fabricated. The invalidation precedes any reader that follows.
     *
     * @param int $customerId
     * @param array $cacheArguments
     * @return void
     */
    private function warmCacheThenInvalidate(int $customerId, array $cacheArguments = []): void
    {
        $reader = $this->createReader($customerId, $cacheArguments);
        $runs = 0;
        $loader = function () use (&$runs, $reader) {
            $runs++;
            return $reader['load']();
        };
        $reader['resolve']($loader);
        $reader['resolve']($loader);
        $this->assertSame(1, $runs, 'Precondition: the customer addresses must have been queried and cached');
        $this->fireInvalidation(
            $this->objectManager->create(InvalidateGraphQlResolverCacheObserver::class, $cacheArguments),
            $customerId
        );
    }

    /**
     * Run two identical queries of a customer and assert correct data, one resolver run and a cache hit
     *
     * @param int $customerId
     * @param int|null $deletedId
     * @param callable $duringFirstQuery
     * @param array $pluginArguments
     * @return void
     */
    private function assertStableCaching(
        int $customerId,
        ?int $deletedId,
        callable $duringFirstQuery,
        array $pluginArguments = []
    ): void {
        $extractor = $this->objectManager->get(ExtractCustomerData::class);
        $repository = $this->objectManager->get(CustomerRepositoryInterface::class);
        $reader = $this->createReader($customerId, $pluginArguments);
        $runs = 0;
        $load = function () use (&$runs, $duringFirstQuery, $extractor, $repository, $customerId) {
            $runs++;
            $data = $extractor->execute($repository->getById($customerId));
            $duringFirstQuery();
            return $data;
        };
        $first = $reader['resolve']($load);
        $second = $reader['resolve']($load);

        foreach ([$first, $second] as $data) {
            $this->assertSame($repository->getById($customerId)->getEmail(), $data['email']);
            if ($deletedId !== null) {
                $this->assertNotContains($deletedId, $this->addressIds($data), 'Deleted address is returned');
            }
        }
        $this->assertSame($this->addressIds($first), $this->addressIds($second), 'Responses must hold same addresses');
        $this->assertSame(1, $runs, 'The second query must be served from the cache, not resolved again');
    }

    /**
     * Get the id of the fixture customer and of the last of its addresses
     *
     * @param string $alias
     * @return int[]
     */
    private function getCustomerAndLastAddressId(string $alias): array
    {
        /** @var CustomerInterface $customer */
        $customer = DataFixtureStorageManager::getStorage()->get($alias);
        $addresses = $customer->getAddresses();
        $this->assertGreaterThan(1, count($addresses), 'Precondition: customer should have several addresses');
        return [(int)$customer->getId(), (int)end($addresses)->getId()];
    }

    /**
     * Delete the address through the address repository, as a successful deletion request does
     *
     * @param int $addressId
     * @return void
     */
    private function deleteAddress(int $addressId): void
    {
        $this->objectManager->get(AddressRepositoryInterface::class)->deleteById($addressId);
    }

    /**
     * Resolve the "addresses" field of the customer resolver value through the real child field resolver
     *
     * The value is what the (cached or freshly resolved) customer resolver returned, so the addresses are the ones
     * the child field would return for it, not the intermediate 'addresses' array of the extracted customer data.
     *
     * @param array $data
     * @return int[]
     */
    private function addressIds(array $data): array
    {
        $info = $this->createStub(ResolveInfo::class);
        $info->operation = new OperationDefinitionNode(['operation' => 'query']);
        // a child field of the Customer type, as the interceptors of the real field resolvers expect
        $info->parentType = new ObjectType(['name' => 'Customer', 'fields' => []]);
        $addresses = $this->objectManager->get(CustomerAddressesResolver::class)->resolve(
            $this->createStub(Field::class),
            $this->createContext(0),
            $info,
            $data
        );
        return array_map(static fn (array $address): int => (int)$address['id'], $addresses);
    }

    /**
     * Build a cached customer resolver call for a customer, using a new instance of the resolver cache plugin
     *
     * @param int $customerId
     * @param array $pluginArguments
     * @return \Closure[] 'resolve' runs the plugin (optionally with a custom data loader), 'load' loads fresh data
     */
    private function createReader(int $customerId, array $pluginArguments = []): array
    {
        $repository = $this->objectManager->get(CustomerRepositoryInterface::class);
        $extractor = $this->objectManager->get(ExtractCustomerData::class);
        $plugin = $this->objectManager->create(ResolverCachePlugin::class, $pluginArguments);
        $subject = $this->objectManager->get(CustomerResolver::class);
        $field = $this->createStub(Field::class);
        $info = $this->createStub(ResolveInfo::class);
        $info->operation = new OperationDefinitionNode(['operation' => 'query']);
        $info->returnType = new ObjectType(['name' => 'Customer', 'fields' => []]);
        $context = $this->createContext($customerId);
        $load = static fn () => $extractor->execute($repository->getById($customerId));
        return [
            'load' => $load,
            'resolve' => static fn (?\Closure $loader = null) => $plugin->aroundResolve(
                $subject,
                static fn () => ($loader ?? $load)(),
                $field,
                $context,
                $info
            ),
        ];
    }

    /**
     * Start an older query that loads its data and then stays in flight until the fiber is resumed
     *
     * @param \Closure[] $reader
     * @return \Fiber
     */
    private function suspendReaderAfterLoad(array $reader): \Fiber
    {
        $fiber = new \Fiber(static fn () => $reader['resolve'](static function () use ($reader) {
            $snapshot = $reader['load']();
            \Fiber::suspend();
            return $snapshot;
        }));
        $fiber->start();
        return $fiber;
    }

    /**
     * Dispatch the invalidation observer for the customer, as a customer-related save or delete event does
     *
     * @param InvalidateGraphQlResolverCacheObserver $observer
     * @param int $customerId
     * @return void
     */
    private function fireInvalidation(InvalidateGraphQlResolverCacheObserver $observer, int $customerId): void
    {
        $customer = $this->objectManager->get(CustomerRegistry::class)->retrieve($customerId);
        $wrapper = new Observer();
        $wrapper->setEvent(new Event(['object' => $customer]));
        $observer->execute($wrapper);
    }

    /**
     * Make the resolver cache consumers created from now on use the given cache
     *
     * @param GraphQlResolverCache $replacement
     * @return void
     */
    private function swapResolverCache(GraphQlResolverCache $replacement): void
    {
        $this->objectManager->addSharedInstance($replacement, GraphQlResolverCache::class);
        $this->forgetResolverCacheConsumers();
    }

    /**
     * Drop shared instances that keep a reference to the resolver cache, so they are rebuilt on next use
     *
     * @return void
     */
    private function forgetResolverCacheConsumers(): void
    {
        // the key calculators and the controller keep the context factory they were built with, so they are rebuilt
        // together: otherwise the cache key is calculated from the context of another factory instance
        $property = new \ReflectionProperty(\Magento\Framework\ObjectManager\ObjectManager::class, '_sharedInstances');
        foreach ($property->getValue($this->objectManager) as $sharedType => $instance) {
            if ($instance instanceof ResolverCachePlugin
                || $instance instanceof ProviderInterface
                || $instance instanceof KeyCalculator
                || $instance instanceof ContextFactoryInterface
                || $instance instanceof GraphQl
            ) {
                $this->objectManager->removeSharedInstance((string)$sharedType);
            }
        }
        // the interceptors keep the plugin instances they resolved first, e.g. the one built on another cache
        $pluginInstances = new \ReflectionProperty(PluginList::class, '_pluginInstances');
        $pluginInstances->setValue($this->objectManager->get(PluginListInterface::class), []);
    }

    /**
     * Create a resolver cache that delegates to the real one and calls hooks around the operations
     *
     * Hooks: beforeFirstWrite (once, before the first save or clean), beforeEntrySave and afterEntrySave (around the
     * save of a result entry, which is a save with identity tags), afterLoad (with the loaded data or false).
     *
     * @param callable[] $hooks
     * @return GraphQlResolverCache
     */
    private function createDelegatingCache(array $hooks = []): GraphQlResolverCache
    {
        $real = $this->realCache;
        $firstWrite = static function () use (&$hooks): void {
            $hook = $hooks['beforeFirstWrite'] ?? null;
            unset($hooks['beforeFirstWrite']);
            if ($hook !== null) {
                $hook();
            }
        };
        $cache = $this->createStub(GraphQlResolverCache::class);
        $cache->method('load')->willReturnCallback(
            static function ($identifier) use ($real, $hooks) {
                $data = $real->load($identifier);
                if (isset($hooks['afterLoad'])) {
                    $hooks['afterLoad']($data);
                }
                return $data;
            }
        );
        $cache->method('test')->willReturnCallback(static fn ($identifier) => $real->test($identifier));
        $cache->method('remove')->willReturnCallback(static fn ($identifier) => $real->remove($identifier));
        $cache->method('clean')->willReturnCallback(
            static function ($mode = CacheConstants::CLEANING_MODE_ALL, array $tags = []) use ($real, $firstWrite) {
                $firstWrite();
                return $real->clean($mode, $tags);
            }
        );
        $cache->method('save')->willReturnCallback(
            static function ($data, $identifier, array $tags = [], $lifetime = null) use ($real, $firstWrite, $hooks) {
                $firstWrite();
                $isEntry = $tags !== [];
                if ($isEntry && isset($hooks['beforeEntrySave'])) {
                    $hooks['beforeEntrySave']($data);
                }
                $result = $real->save($data, $identifier, $tags, $lifetime);
                if ($isEntry && isset($hooks['afterEntrySave'])) {
                    $hooks['afterEntrySave']($data);
                }
                return $result;
            }
        );
        return $cache;
    }

    /**
     * Create a resolver cache stored in the controlled in-memory backend
     *
     * @param ControlledCacheBackend $backend
     * @return GraphQlResolverCache
     */
    private function createControlledCache(ControlledCacheBackend $backend): GraphQlResolverCache
    {
        $cache = $this->createStub(GraphQlResolverCache::class);
        $cache->method('load')->willReturnCallback(static fn ($identifier) => $backend->load($identifier));
        $cache->method('test')->willReturnCallback(static fn ($identifier) => $backend->has($identifier));
        $cache->method('remove')->willReturnCallback(static fn ($identifier) => $backend->remove($identifier));
        $cache->method('clean')->willReturnCallback(
            static fn ($mode = CacheConstants::CLEANING_MODE_ALL, array $tags = []) => $backend->clean($mode, $tags)
        );
        $cache->method('save')->willReturnCallback(
            static fn ($data, $identifier, array $tags = [], $lifetime = null) =>
                $backend->save((string)$data, $identifier, $tags, $lifetime)
        );
        return $cache;
    }

    /**
     * Enable or disable the test-only context processor that runs after the user info processor
     *
     * @param bool $enabled
     * @return void
     */
    private function useContextProcessor(bool $enabled): void
    {
        // the processors argument is replaced as a whole, so the registered ones are re-listed ahead of the test one
        $processors = $this->objectManager->get(ObjectManagerConfig::class)
            ->getArguments(ContextFactory::class)['contextParametersProcessors'] ?? [];
        unset($processors['after_user_info_test_action']);
        $processors['after_user_info_test_action'] = [
            'instance' => $enabled ? AfterContextActionProcessor::class : NoActionProcessor::class,
        ];
        $this->objectManager->configure([
            ContextFactory::class => ['arguments' => ['contextParametersProcessors' => $processors]],
        ]);
        foreach ([ContextFactory::class, ContextFactoryInterface::class, GraphQl::class] as $sharedType) {
            $this->objectManager->removeSharedInstance($sharedType);
        }
    }

    /**
     * Reset the request-scoped GraphQL and authorization services, as a reusable worker does after each request
     *
     * Every shared instance that opted into the reset is covered, so that no state of an earlier request or of an
     * earlier test of the process is left behind.
     *
     * @return void
     */
    private function resetRequestState(): void
    {
        $property = new \ReflectionProperty(\Magento\Framework\ObjectManager\ObjectManager::class, '_sharedInstances');
        $prefixes = ['Magento\\GraphQl', 'Magento\\CustomerGraphQl', 'Magento\\Authorization', 'Magento\\Webapi'];
        foreach ($property->getValue($this->objectManager) as $instance) {
            if (!$instance instanceof ResetAfterRequestInterface) {
                continue;
            }
            foreach ($prefixes as $prefix) {
                if (str_starts_with(get_class($instance), $prefix)) {
                    $instance->_resetState();
                    break;
                }
            }
        }
    }

    /**
     * Dispatch the customer addresses query through the GraphQL controller as the token's customer
     *
     * @param string $token
     * @return int[]
     */
    private function queryAddressIds(string $token): array
    {
        // the user context reads the token from the shared request, as in a real request
        $request = $this->objectManager->get(Http::class);
        $request->setPathInfo('/graphql');
        $request->setMethod('POST');
        $request->setContent(json_encode(['query' => '{ customer { addresses { id } } }']));
        $request->setHeaders(
            $this->objectManager->create(\Laminas\Http\Headers::class)->addHeaders([
                'Content-Type' => 'application/json',
                'Authorization' => 'Bearer ' . $token,
            ])
        );
        $this->resetRequestState();
        $response = $this->objectManager->get(GraphQl::class)->dispatch($request);
        $output = $this->objectManager->get(SerializerInterface::class)->unserialize($response->getContent());
        $this->assertArrayNotHasKey('errors', $output, 'Response has errors');
        return array_map(
            static fn (array $address): int => (int)$address['id'],
            $output['data']['customer']['addresses']
        );
    }

    /**
     * Create GraphQL context of the given logged-in customer
     *
     * @param int $customerId
     * @return ContextInterface|Stub
     */
    private function createContext(int $customerId)
    {
        $store = $this->objectManager->get(StoreManagerInterface::class)->getStore();
        $extensionAttributes = $this->createStub(ContextExtensionInterface::class);
        $extensionAttributes->method('getIsCustomer')->willReturn(true);
        $extensionAttributes->method('getStore')->willReturn($store);
        $context = $this->createStub(ContextInterface::class);
        $context->method('getUserId')->willReturn($customerId);
        $context->method('getUserType')->willReturn(3);
        $context->method('getExtensionAttributes')->willReturn($extensionAttributes);
        return $context;
    }
}
