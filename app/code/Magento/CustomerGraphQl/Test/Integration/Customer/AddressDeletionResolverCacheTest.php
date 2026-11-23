<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CustomerGraphQl\Test\Integration\Customer;

use Magento\Customer\Api\AddressRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Test\Fixture\CustomerWithAddresses;
use Magento\Customer\Model\CustomerRegistry;
use Magento\Customer\Model\ResourceModel\Address as AddressResource;
use Magento\Customer\Model\ResourceModel\AddressRepository;
use Magento\CustomerGraphQl\Test\Integration\Model\ConcurrentActionTransactionManager;
use Magento\Eav\Model\Entity\Context as EavContext;
use Magento\Framework\Model\ResourceModel\Db\TransactionManagerInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\GraphQlResolverCache\Model\Resolver\Result\TagResolver;
use Magento\GraphQlResolverCache\Model\Resolver\Result\Type as GraphQlResolverCache;
use Magento\TestFramework\Fixture\Cache;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Helper\Bootstrap;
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

    protected function setUp(): void
    {
        $this->objectManager = Bootstrap::getObjectManager();
        $this->useTransactionManager(ConcurrentActionTransactionManager::class);
    }

    protected function tearDown(): void
    {
        ConcurrentActionTransactionManager::arm(null);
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
}
