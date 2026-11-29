<?php
/**
 * Copyright 2025 Adobe
 * All rights reserved.
 */
declare(strict_types=1);

namespace Magento\LoginAsCustomerApi\Api;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\Framework\Webapi\Rest\Request;
use Magento\Integration\Api\AdminTokenServiceInterface;
use Magento\LoginAsCustomerApi\Api\Data\AuthenticationDataInterfaceFactory;
use Magento\LoginAsCustomerAssistance\Api\IsAssistanceEnabledInterface;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\TestCase\WebapiAbstract;
use Magento\User\Model\ResourceModel\User as UserResource;
use Magento\User\Model\User;

/**
 * REST coverage for exchanging and revoking Login as Customer secrets.
 *
 * The API caller (TestAdminLoginAsCustomer) is always a different admin from the one the secret is
 * issued for (TestAdminImpersonator), so changing the impersonator never breaks the caller's own token.
 *
 * @magentoApiDataFixture Magento/LoginAsCustomer/_files/customer.php
 * @magentoApiDataFixture Magento/LoginAsCustomerApi/_files/admin_login_as_customer.php
 * @magentoConfigFixture default/login_as_customer/general/enabled 1
 */
class GenerateLoginCustomerTokenTest extends WebapiAbstract
{
    private const TOKEN_PATH = '/V1/integration/customer/login-as-customer';
    private const REVOKE_PATH = '/V1/login-as-customer/authentication/revoke';
    private const CALLER = 'TestAdminLoginAsCustomer';
    private const CALLER_WITHOUT_ACL = 'TestAdminLoginAsCustomerNoAcl';
    private const IMPERSONATOR = 'TestAdminImpersonator';
    private const CUSTOMER_ID = 1;
    private const INVALID_SECRET_MESSAGE = 'Invalid or expired secret.';
    private const ADMIN_NOT_ALLOWED_MESSAGE =
        'The admin user who issued the secret is not allowed to login as customer.';

    /**
     * @var ObjectManagerInterface
     */
    private ObjectManagerInterface $objectManager;

    protected function setUp(): void
    {
        $this->_markTestAsRestOnly();
        $this->objectManager = Bootstrap::getObjectManager();
    }

    public function testValidSecretGeneratesCustomerToken(): void
    {
        $token = $this->callToken($this->issueSecret(), self::CALLER);

        $this->assertIsString($token);
        $this->assertNotEmpty($token);
    }

    public function testIssuedTokenIsAttributedToImpersonatingAdmin(): void
    {
        $impersonatorId = (int)$this->loadAdmin(self::IMPERSONATOR)->getId();
        $logsBefore = $this->countLogs($impersonatorId);

        $this->callToken($this->issueSecret(), self::CALLER);

        $this->assertSame($logsBefore + 1, $this->countLogs($impersonatorId));
    }

    public function testInvalidSecretIsRejected(): void
    {
        $this->assertTokenRejected('invalid-secret', self::INVALID_SECRET_MESSAGE);
    }

    public function testTamperedSecretIsRejected(): void
    {
        $this->assertTokenRejected($this->issueSecret() . 'AA', self::INVALID_SECRET_MESSAGE);
    }

    public function testExpiredSecretIsRejected(): void
    {
        $impersonatorId = (int)$this->loadAdmin(self::IMPERSONATOR)->getId();
        $this->issueSecret();
        // Same payload as GenerateAuthenticationSecret, issued past the 10 seconds lifetime.
        $expiredSecret = $this->objectManager->get(EncryptorInterface::class)->encrypt(
            $this->objectManager->get(SerializerInterface::class)->serialize(
                [
                    'admin_id' => $impersonatorId,
                    'customer_id' => self::CUSTOMER_ID,
                    'time_stamp' => time() - 60,
                ]
            )
        );

        $this->assertTokenRejected($expiredSecret, self::INVALID_SECRET_MESSAGE);
    }

    /**
     * @magentoConfigFixture default/login_as_customer/general/enabled 0
     */
    public function testModuleDisabledIsRejected(): void
    {
        $this->assertTokenRejected('test', 'Login As Customer module is disabled.');
    }

    public function testCallerWithoutAclIsDenied(): void
    {
        $secret = $this->issueSecret();

        $this->assertRequestRejected(
            fn () => $this->callToken($secret, self::CALLER_WITHOUT_ACL),
            "isn't authorized to access"
        );
        $this->assertRequestRejected(
            fn () => $this->callRevoke($secret, self::CALLER_WITHOUT_ACL),
            "isn't authorized to access"
        );
        // The denied revoke must not have revoked anything.
        $this->assertNotEmpty($this->callToken($secret, self::CALLER));
    }

    public function testRevokedSecretIsRejected(): void
    {
        $secret = $this->issueSecret();

        $this->callRevoke($secret, self::CALLER);

        $this->assertSame(0, $this->countSessions());
        $this->assertTokenRejected($secret, self::INVALID_SECRET_MESSAGE);
    }

    public function testRevokeTransportsSecretWithUrlReservedCharacters(): void
    {
        // Encrypted secrets are "<key>:<version>:<base64>"; keep issuing until "/", "+" or "=" appear.
        do {
            $secret = $this->issueSecret();
        } while (!preg_match('#[/+=]#', $secret));

        $this->callRevoke($secret, self::CALLER);

        $this->assertSame(0, $this->countSessions());
    }

    public function testRevokeWithInvalidSecretIsRejected(): void
    {
        $this->issueSecret();

        $this->assertRequestRejected(
            fn () => $this->callRevoke('invalid-secret', self::CALLER),
            self::INVALID_SECRET_MESSAGE
        );
        $this->assertSame(1, $this->countSessions());
    }

    public function testSecretOfDeletedAdminIsRejected(): void
    {
        $secret = $this->issueSecret();
        // Deleting through the resource model keeps the persisted session, so the admin check is what rejects.
        $this->objectManager->get(UserResource::class)->delete($this->loadAdmin(self::IMPERSONATOR));

        $this->assertTokenRejected($secret, self::ADMIN_NOT_ALLOWED_MESSAGE);
    }

    public function testSecretOfInactiveAdminIsRejected(): void
    {
        $secret = $this->issueSecret();
        $admin = $this->loadAdmin(self::IMPERSONATOR);
        $admin->setIsActive(0);
        $this->objectManager->get(UserResource::class)->save($admin);

        $this->assertTokenRejected($secret, self::ADMIN_NOT_ALLOWED_MESSAGE);
    }

    public function testSecretOfAdminWithoutLoginAsCustomerAclIsRejected(): void
    {
        // The caller may use the API but is not granted Magento_LoginAsCustomer::login itself.
        $secret = $this->issueSecret(self::CALLER);

        $this->assertTokenRejected($secret, self::ADMIN_NOT_ALLOWED_MESSAGE);
    }

    public function testCustomerWithoutRemoteAssistanceIsRejected(): void
    {
        $customerRepository = $this->objectManager->get(CustomerRepositoryInterface::class);
        $customer = $customerRepository->getById(self::CUSTOMER_ID);
        $customer->getExtensionAttributes()->setAssistanceAllowed(IsAssistanceEnabledInterface::DENIED);
        $customerRepository->save($customer);

        $this->assertTokenRejected($this->issueSecret(), 'Login as Customer is not allowed for this customer');
    }

    /**
     * Persist the Login as Customer session for the given admin and return its secret.
     */
    private function issueSecret(string $adminUsername = self::IMPERSONATOR): string
    {
        $authenticationData = $this->objectManager->get(AuthenticationDataInterfaceFactory::class)->create(
            [
                'customerId' => self::CUSTOMER_ID,
                'adminId' => (int)$this->loadAdmin($adminUsername)->getId(),
            ]
        );

        return $this->objectManager->get(SaveAuthenticationDataInterface::class)->execute($authenticationData);
    }

    private function callToken(string $secret, string $callerUsername): string
    {
        return $this->_webApiCall($this->getServiceInfo(self::TOKEN_PATH, $callerUsername), ['secret' => $secret]);
    }

    private function callRevoke(string $secret, string $callerUsername): void
    {
        $this->_webApiCall($this->getServiceInfo(self::REVOKE_PATH, $callerUsername), ['secret' => $secret]);
    }

    private function assertTokenRejected(string $secret, string $expectedMessage): void
    {
        $this->assertRequestRejected(fn () => $this->callToken($secret, self::CALLER), $expectedMessage);
    }

    /**
     * The caller token is created before the request so a failure can only come from the endpoint itself.
     */
    private function assertRequestRejected(callable $request, string $expectedMessage): void
    {
        try {
            $request();
        } catch (\Exception $e) {
            $this->assertStringContainsString($expectedMessage, $e->getMessage());
            return;
        }
        $this->fail('The request was expected to be rejected with "' . $expectedMessage . '".');
    }

    private function getServiceInfo(string $resourcePath, string $callerUsername): array
    {
        $token = $this->objectManager->get(AdminTokenServiceInterface::class)->createAdminAccessToken(
            $callerUsername,
            \Magento\TestFramework\Bootstrap::ADMIN_PASSWORD
        );

        return [
            'rest' => [
                'resourcePath' => $resourcePath,
                'httpMethod' => Request::HTTP_METHOD_POST,
                'token' => $token,
            ],
        ];
    }

    private function loadAdmin(string $username): User
    {
        $user = $this->objectManager->create(User::class);
        $user->load($username, 'username');
        if (!$user->getId()) {
            $this->fail('Admin user ' . $username . ' not found. Fixture admin_login_as_customer.php failed.');
        }

        return $user;
    }

    private function countSessions(): int
    {
        $resource = $this->objectManager->get(ResourceConnection::class);
        $connection = $resource->getConnection();

        return (int)$connection->fetchOne(
            $connection->select()
                ->from($resource->getTableName('login_as_customer'), 'COUNT(*)')
                ->where('customer_id = ?', self::CUSTOMER_ID)
                ->where('admin_id = ?', (int)$this->loadAdmin(self::IMPERSONATOR)->getId())
        );
    }

    private function countLogs(int $adminId): int
    {
        $resource = $this->objectManager->get(ResourceConnection::class);
        $connection = $resource->getConnection();

        return (int)$connection->fetchOne(
            $connection->select()
                ->from($resource->getTableName('magento_login_as_customer_log'), 'COUNT(*)')
                ->where('user_id = ?', $adminId)
                ->where('customer_id = ?', self::CUSTOMER_ID)
        );
    }
}
