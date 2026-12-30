<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Authorization\Test\Unit\Model\Acl;

use Magento\Authorization\Model\Acl\AclRetriever;

use Magento\Authorization\Model\ResourceModel\Role\Collection as RoleCollection;
use Magento\Authorization\Model\ResourceModel\Role\CollectionFactory as RoleCollectionFactory;
use Magento\Authorization\Model\ResourceModel\Rules\Collection as RulesCollection;
use Magento\Authorization\Model\ResourceModel\Rules\CollectionFactory as RulesCollectionFactory;
use Magento\Authorization\Model\Role;
use Magento\Authorization\Model\Rules;
use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\Acl;
use Magento\Framework\Acl\Builder;
use Magento\Framework\Acl\LoaderInterface;
use Magento\Framework\Acl\Role\CurrentRoleContext;
use Magento\Framework\AclFactory;
use Magento\Framework\Authorization\Policy\Acl as AclPolicy;
use Magento\Framework\Exception\AuthorizationException;
use Magento\Framework\TestFramework\Unit\Helper\MockCreationTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @covers \Magento\Authorization\Model\Acl\AclRetriever
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class AclRetrieverTest extends TestCase
{
    use MockCreationTrait;

    /**
     * @var AclRetriever
     */
    private $aclRetriever;

    /**
     * @var Role|MockObject
     */
    private $roleMock;

    protected function setUp(): void
    {
        $this->aclRetriever = $this->createAclRetriever();
    }

    public function testGetAllowedResourcesByUserTypeGuest()
    {
        $expectedResources = ['anonymous'];
        $allowedResources = $this->aclRetriever->getAllowedResourcesByUser(UserContextInterface::USER_TYPE_GUEST, null);
        $this->assertEquals(
            $expectedResources,
            $allowedResources,
            'Allowed resources for guests should be \'anonymous\'.'
        );
    }

    public function testGetAllowedResourcesByUserTypeCustomer()
    {
        $expectedResources = ['self'];
        $allowedResources = $this->aclRetriever->getAllowedResourcesByUser(
            UserContextInterface::USER_TYPE_CUSTOMER,
            null
        );
        $this->assertEquals(
            $expectedResources,
            $allowedResources,
            'Allowed resources for customers should be \'self\'.'
        );
    }

    public function testGetAllowedResourcesByUserRoleNotFound()
    {
        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessage("The role wasn't found for the user. Verify the role and try again.");

        $this->roleMock->expects($this->once())->method('getId')->willReturn(null);
        $this->aclRetriever->getAllowedResourcesByUser(UserContextInterface::USER_TYPE_INTEGRATION, null);
    }

    public function testGetAllowedResourcesByUser()
    {
        $this->roleMock->method('getId')->willReturn(1);
        $expectedResources = ['Magento_Backend::dashboard', 'Magento_Cms::page'];
        $this->assertEquals(
            $expectedResources,
            $this->aclRetriever->getAllowedResourcesByUser(UserContextInterface::USER_TYPE_INTEGRATION, 1)
        );
    }

    #[DataProvider('invalidRoleIdDataProvider')]
    public function testGetAllowedResourcesByInvalidRoleSkipsAclLoading(int|string|null $roleId): void
    {
        $rulesCollectionFactory = $this->createMock(RulesCollectionFactory::class);
        $rulesCollectionFactory->expects($this->never())->method('create');
        $aclBuilder = $this->createMock(Builder::class);
        $aclBuilder->expects($this->never())->method('getAcl');
        $aclBuilder->expects($this->never())->method('resetRuntimeAcl');
        $retriever = new AclRetriever(
            $aclBuilder,
            $this->createMock(RoleCollectionFactory::class),
            $rulesCollectionFactory,
            $this->createMock(LoggerInterface::class),
            new CurrentRoleContext()
        );

        $this->assertSame([], $retriever->getAllowedResourcesByRole($roleId));
    }

    public static function invalidRoleIdDataProvider(): array
    {
        return [
            'zero' => [0],
            'negative integer' => [-1],
            'zero string' => ['0'],
            'negative string' => ['-1'],
            'null' => [null],
            'empty string' => [''],
            'non-numeric string' => ['invalid'],
        ];
    }

    /**
     * @return AclRetriever
     */
    protected function createAclRetriever(
        ?Builder $aclBuilder = null,
        ?CurrentRoleContext $currentRoleContext = null,
        ?RulesCollection $rulesCollection = null
    ): AclRetriever {
        $this->roleMock = $this->createPartialMock(Role::class, ['getId', '__wakeup']);

        /**
         * @var RoleCollection|MockObject $roleCollectionMock
         */
        $roleCollectionMock = $this->createPartialMock(
            RoleCollection::class,
            ['setUserFilter', 'getFirstItem']
        );
        $roleCollectionMock->method('setUserFilter')->willReturnSelf();
        $roleCollectionMock->method('getFirstItem')->willReturn($this->roleMock);

        /**
         * @var RoleCollectionFactory|MockObject $roleCollectionFactoryMock
         */
        $roleCollectionFactoryMock = $this->createPartialMock(
            RoleCollectionFactory::class,
            ['create']
        );
        $roleCollectionFactoryMock->method('create')->willReturn(
            $roleCollectionMock
        );

        /**
         * @var Rules|MockObject $rulesMock1
         */
        $rulesMock1 = $this->createPartialMockWithReflection(
            Rules::class,
            ['getResourceId', '__wakeup']
        );
        $rulesMock1->method('getResourceId')->willReturn(
            'Magento_Backend::dashboard'
        );
        /**
         * @var Rules|MockObject $rulesMock2
         */
        $rulesMock2 = $this->createPartialMockWithReflection(
            Rules::class,
            ['getResourceId', '__wakeup']
        );
        $rulesMock2->method('getResourceId')->willReturn('Magento_Cms::page');

        /**
         * @var RulesCollection|MockObject $rulesCollectionMock
         */
        $rulesCollectionMock = $this->createPartialMock(
            RulesCollection::class,
            ['getByRoles', 'load', 'getItems']
        );
        $rulesCollectionMock->method('getByRoles')->willReturnSelf();
        $rulesCollectionMock->method('load')->willReturnSelf();
        $rulesCollectionMock->method('getItems')->willReturn(
            [$rulesMock1, $rulesMock2]
        );

        /**
         * @var RulesCollectionFactory|MockObject $rulesCollectionFactoryMock
         */
        $rulesCollectionFactoryMock = $this->createPartialMock(
            RulesCollectionFactory::class,
            ['create']
        );
        $rulesCollectionFactoryMock->expects($this->any())->method('create')->willReturn(
            $rulesCollection ?? $rulesCollectionMock
        );

        /**
         * @var Acl|MockObject $aclMock
         */
        $aclMock = $this->createPartialMock(Acl::class, ['hasResource', 'isAllowed']);
        $aclMock->method('hasResource')->willReturn(true);
        $aclMock->method('isAllowed')->willReturn(true);

        /**
         * @var Builder|MockObject $aclBuilderMock
         */
        $aclBuilderMock = $this->createPartialMock(Builder::class, ['getAcl', 'resetRuntimeAcl']);
        $aclBuilderMock->expects($this->any())->method('getAcl')->willReturn($aclMock);

        return new AclRetriever(
            $aclBuilder ?? $aclBuilderMock,
            $roleCollectionFactoryMock,
            $rulesCollectionFactoryMock,
            $this->createMock(LoggerInterface::class),
            $currentRoleContext ?? new CurrentRoleContext()
        );
    }

    #[DataProvider('retrievalOutcomeDataProvider')]
    public function testAdminPermissionsArePreservedAfterRetrievingIntegrationResources(bool $throws): void
    {
        $currentRoleContext = new CurrentRoleContext();
        $aclBuilder = $this->createRoleScopedAclBuilder($currentRoleContext);
        $rulesCollection = $this->createMock(RulesCollection::class);
        $rulesCollection->method('getByRoles')->willReturnSelf();
        $rulesCollection->method('load')->willReturnSelf();
        $retriever = $this->createAclRetriever($aclBuilder, $currentRoleContext, $rulesCollection);
        $policy = new AclPolicy($aclBuilder, $currentRoleContext);
        $exception = new \RuntimeException('Could not retrieve integration resources.');

        if ($throws) {
            $rulesCollection->method('getItems')->willThrowException($exception);
        } else {
            $rule = $this->createPartialMockWithReflection(Rules::class, ['getResourceId', '__wakeup']);
            $rule->method('getResourceId')->willReturn('Magento_Sales::sales');
            $rulesCollection->method('getItems')->willReturn([$rule]);
        }

        $this->assertTrue($policy->isAllowed('1', 'Magento_Backend::dashboard'));
        foreach ([2, 3] as $integrationRoleId) {
            try {
                $resources = $retriever->getAllowedResourcesByRole($integrationRoleId);
                $this->assertFalse($throws, 'Retrieval must propagate the exception.');
                $this->assertSame(['Magento_Sales::sales'], $resources);
            } catch (\RuntimeException $caughtException) {
                $this->assertTrue($throws);
                $this->assertSame($exception, $caughtException);
            }

            $this->assertNull($currentRoleContext->getRoleId());
            $this->assertTrue($policy->isAllowed('1', 'Magento_Backend::dashboard'));
            $this->assertFalse($policy->isAllowed('1', 'Magento_Sales::sales'));
        }
    }

    public static function retrievalOutcomeDataProvider(): array
    {
        return [
            'successful retrieval' => [false],
            'exception during retrieval' => [true],
        ];
    }

    private function createRoleScopedAclBuilder(CurrentRoleContext $currentRoleContext): Builder
    {
        $aclFactory = $this->createMock(AclFactory::class);
        $aclFactory->method('create')->willReturnCallback(static fn () => new Acl());

        $roleLoader = $this->createMock(LoaderInterface::class);
        $roleLoader->method('populateAcl')->willReturnCallback(static function (Acl $acl): void {
            foreach (['1', '2', '3'] as $roleId) {
                $acl->addRole($roleId);
            }
        });

        $resourceLoader = $this->createMock(LoaderInterface::class);
        $resourceLoader->method('populateAcl')->willReturnCallback(static function (Acl $acl): void {
            $acl->addResource('Magento_Backend::dashboard');
            $acl->addResource('Magento_Sales::sales');
        });

        $ruleLoader = $this->createMock(LoaderInterface::class);
        $ruleLoader->method('populateAcl')->willReturnCallback(
            static function (Acl $acl) use ($currentRoleContext): void {
                $roleId = $currentRoleContext->getRoleId();
                $resource = $roleId === 1 ? 'Magento_Backend::dashboard' : 'Magento_Sales::sales';
                $acl->allow((string) $roleId, $resource);
            }
        );

        return new Builder($aclFactory, $roleLoader, $resourceLoader, $ruleLoader);
    }

    public function testResetAclWhenRoleChanges(): void
    {
        // Set up rules collection
        $rulesMock = $this->createPartialMockWithReflection(
            Rules::class,
            ['getResourceId', '__wakeup']
        );
        $rulesMock->method('getResourceId')->willReturn('Magento_Backend::dashboard');

        $rulesCollectionMock = $this->createPartialMock(
            RulesCollection::class,
            ['getByRoles', 'load', 'getItems']
        );
        $rulesCollectionMock->method('getByRoles')->willReturnSelf();
        $rulesCollectionMock->method('load')->willReturnSelf();
        $rulesCollectionMock->method('getItems')->willReturn([$rulesMock]);

        $rulesCollectionFactoryMock = $this->createPartialMock(
            RulesCollectionFactory::class,
            ['create']
        );
        $rulesCollectionFactoryMock->method('create')->willReturn($rulesCollectionMock);

        // ACL and builder mocks
        $aclMock = $this->createPartialMock(Acl::class, ['hasResource', 'isAllowed']);
        $aclMock->method('hasResource')->willReturn(true);
        $aclMock->method('isAllowed')->willReturn(true);

        $aclBuilderMock = $this->createPartialMock(Builder::class, ['getAcl', 'resetRuntimeAcl']);
        $aclBuilderMock->expects($this->any())->method('getAcl')->willReturn($aclMock);
        $aclBuilderMock->expects($this->exactly(4))->method('resetRuntimeAcl');

        $roleCollectionFactoryMock = $this->createPartialMock(
            RoleCollectionFactory::class,
            ['create']
        );
        $roleCollectionMock = $this->createPartialMock(
            RoleCollection::class,
            ['setUserFilter', 'getFirstItem']
        );
        $roleCollectionMock->method('setUserFilter')->willReturnSelf();
        $roleMock = $this->createPartialMock(Role::class, ['getId', '__wakeup']);
        $roleMock->method('getId')->willReturn(2);
        $roleCollectionMock->method('getFirstItem')->willReturn($roleMock);
        $roleCollectionFactoryMock->method('create')->willReturn($roleCollectionMock);

        $currentRoleContext = new CurrentRoleContext();

        $retriever = new AclRetriever(
            $aclBuilderMock,
            $roleCollectionFactoryMock,
            $rulesCollectionFactoryMock,
            $this->createMock(LoggerInterface::class),
            $currentRoleContext
        );

        // First call sets roleId to 2
        $retriever->getAllowedResourcesByRole(2);
        // Second call with different role should trigger resetRuntimeAcl()
        $retriever->getAllowedResourcesByRole(3);
    }
}
