<?php
/**
 * Copyright 2025 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\LoginAsCustomer\Test\Unit\Model;

use Magento\Framework\Authorization\PolicyInterface;
use Magento\Framework\Exception\AuthenticationException;
use Magento\Framework\Exception\AuthorizationException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Integration\Api\TokenManager;
use Magento\Integration\Model\CustomUserContext;
use Magento\Integration\Model\UserToken\UserTokenParameters;
use Magento\LoginAsCustomer\Model\GenerateLoginCustomerToken;
use Magento\LoginAsCustomerApi\Api\ConfigInterface as LoginAsCustomerConfig;
use Magento\LoginAsCustomerApi\Api\Data\AuthenticationDataInterface;
use Magento\LoginAsCustomerApi\Api\Data\IsLoginAsCustomerEnabledForCustomerResultInterface;
use Magento\LoginAsCustomerApi\Api\GetAuthenticationDataBySecretInterface;
use Magento\LoginAsCustomerApi\Api\IsLoginAsCustomerEnabledForCustomerInterface;
use Magento\LoginAsCustomerApi\Api\IsLoginAsCustomerSessionActiveInterface;
use Magento\User\Model\User;
use Magento\User\Model\UserFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Unit test for \Magento\LoginAsCustomer\Model\GenerateLoginCustomerToken
 */
class GenerateLoginCustomerTokenTest extends TestCase
{
    private const CUSTOMER_ID = 42;
    private const ADMIN_ID = 7;
    private const ADMIN_ROLE_ID = 3;

    /** @var GetAuthenticationDataBySecretInterface|MockObject */
    private $getAuthenticationDataBySecret;

    /** @var LoginAsCustomerConfig|MockObject */
    private $loginAsCustomerConfig;

    /** @var TokenManager|MockObject */
    private $tokenManager;

    /** @var IsLoginAsCustomerSessionActiveInterface|MockObject */
    private $isSessionActive;

    /** @var IsLoginAsCustomerEnabledForCustomerInterface|MockObject */
    private $isEnabledForCustomer;

    /** @var User|MockObject */
    private $user;

    /** @var PolicyInterface|MockObject */
    private $aclPolicy;

    /** @var GenerateLoginCustomerToken */
    private $service;

    protected function setUp(): void
    {
        $this->getAuthenticationDataBySecret = $this->createMock(GetAuthenticationDataBySecretInterface::class);
        $this->loginAsCustomerConfig = $this->createMock(LoginAsCustomerConfig::class);
        $this->tokenManager = $this->createMock(TokenManager::class);
        $this->isSessionActive = $this->createMock(IsLoginAsCustomerSessionActiveInterface::class);
        $this->isEnabledForCustomer = $this->createMock(IsLoginAsCustomerEnabledForCustomerInterface::class);
        $this->aclPolicy = $this->createMock(PolicyInterface::class);

        $this->user = $this->getMockBuilder(User::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['load', 'getId', 'getAclRole'])
            ->getMock();
        $this->user->method('load')->willReturnSelf();
        $userFactory = $this->createMock(UserFactory::class);
        $userFactory->method('create')->willReturn($this->user);

        $this->service = new GenerateLoginCustomerToken(
            $this->getAuthenticationDataBySecret,
            $this->loginAsCustomerConfig,
            $this->tokenManager,
            $this->isSessionActive,
            $this->isEnabledForCustomer,
            $userFactory,
            $this->aclPolicy
        );
    }

    public function testModuleDisabledThrowsException(): void
    {
        $this->loginAsCustomerConfig->method('isEnabled')->willReturn(false);
        $this->getAuthenticationDataBySecret->expects($this->never())->method('execute');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('Login As Customer module is disabled.');

        $this->service->createCustomerAccessToken('secret');
    }

    public function testInvalidOrExpiredSecretThrowsAuthenticationException(): void
    {
        $this->loginAsCustomerConfig->method('isEnabled')->willReturn(true);
        $this->getAuthenticationDataBySecret->method('execute')
            ->willThrowException(new LocalizedException(__('Fail to get authentication data.')));
        $this->tokenManager->expects($this->never())->method('create');

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('Invalid or expired secret.');

        $this->service->createCustomerAccessToken('expired');
    }

    public function testRevokedSecretThrowsAuthenticationException(): void
    {
        $this->givenValidSecret();
        $this->isSessionActive->method('execute')->with(self::CUSTOMER_ID, self::ADMIN_ID)->willReturn(false);
        $this->tokenManager->expects($this->never())->method('create');

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('Invalid or expired secret.');

        $this->service->createCustomerAccessToken('revoked');
    }

    public function testDeletedAdminThrowsAuthorizationException(): void
    {
        $this->givenValidSecret();
        $this->isSessionActive->method('execute')->willReturn(true);
        $this->user->method('getId')->willReturn(null);
        $this->tokenManager->expects($this->never())->method('create');

        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessage('The admin user who issued the secret is not allowed to login as customer.');

        $this->service->createCustomerAccessToken('secret');
    }

    public function testInactiveAdminThrowsAuthorizationException(): void
    {
        $this->givenValidSecret();
        $this->isSessionActive->method('execute')->willReturn(true);
        $this->givenAdmin(false, true);
        $this->tokenManager->expects($this->never())->method('create');

        $this->expectException(AuthorizationException::class);

        $this->service->createCustomerAccessToken('secret');
    }

    public function testAdminWithoutLoginAsCustomerAclThrowsAuthorizationException(): void
    {
        $this->givenValidSecret();
        $this->isSessionActive->method('execute')->willReturn(true);
        $this->givenAdmin(true, false);
        $this->tokenManager->expects($this->never())->method('create');

        $this->expectException(AuthorizationException::class);

        $this->service->createCustomerAccessToken('secret');
    }

    public function testCustomerNotEligibleThrowsAuthorizationException(): void
    {
        $this->givenValidSecret();
        $this->isSessionActive->method('execute')->willReturn(true);
        $this->givenAdmin(true, true);
        $this->givenCustomerEligible(false, ['Login as Customer is disabled for this customer.']);
        $this->tokenManager->expects($this->never())->method('create');

        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessage('Login as Customer is disabled for this customer.');

        $this->service->createCustomerAccessToken('secret');
    }

    public function testValidSecretReturnsCustomerToken(): void
    {
        $this->givenValidSecret();
        $this->isSessionActive->method('execute')->willReturn(true);
        $this->givenAdmin(true, true);
        $this->givenCustomerEligible(true, []);

        $params = $this->createMock(UserTokenParameters::class);
        $this->tokenManager->method('createUserTokenParameters')->willReturn($params);
        $this->tokenManager->expects($this->once())
            ->method('create')
            ->with(
                $this->callback(
                    static fn (CustomUserContext $context): bool =>
                        $context->getUserId() === self::CUSTOMER_ID
                        && $context->getUserType() === CustomUserContext::USER_TYPE_CUSTOMER
                ),
                $params
            )
            ->willReturn('customer-token');

        $this->assertSame('customer-token', $this->service->createCustomerAccessToken('secret'));
    }

    private function givenValidSecret(): void
    {
        $this->loginAsCustomerConfig->method('isEnabled')->willReturn(true);
        $authenticationData = $this->createMock(AuthenticationDataInterface::class);
        $authenticationData->method('getCustomerId')->willReturn(self::CUSTOMER_ID);
        $authenticationData->method('getAdminId')->willReturn(self::ADMIN_ID);
        $this->getAuthenticationDataBySecret->method('execute')->willReturn($authenticationData);
    }

    private function givenAdmin(bool $isActive, bool $isAllowed): void
    {
        $this->user->method('getId')->willReturn(self::ADMIN_ID);
        $this->user->setData('is_active', $isActive ? '1' : '0');
        $this->user->method('getAclRole')->willReturn(self::ADMIN_ROLE_ID);
        $this->aclPolicy->method('isAllowed')
            ->with(self::ADMIN_ROLE_ID, 'Magento_LoginAsCustomer::login')
            ->willReturn($isAllowed);
    }

    private function givenCustomerEligible(bool $isEnabled, array $messages): void
    {
        $result = $this->createMock(IsLoginAsCustomerEnabledForCustomerResultInterface::class);
        $result->method('isEnabled')->willReturn($isEnabled);
        $result->method('getMessages')->willReturn($messages);
        $this->isEnabledForCustomer->method('execute')->with(self::CUSTOMER_ID)->willReturn($result);
    }
}
