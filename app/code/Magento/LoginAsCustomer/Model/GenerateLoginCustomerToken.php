<?php
/**
 * Copyright 2025 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\LoginAsCustomer\Model;

use Magento\Framework\Authorization\PolicyInterface;
use Magento\Framework\Exception\AuthenticationException;
use Magento\Framework\Exception\AuthorizationException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Integration\Api\TokenManager;
use Magento\Integration\Model\CustomUserContext;
use Magento\LoginAsCustomerApi\Api\ConfigInterface as LoginAsCustomerConfig;
use Magento\LoginAsCustomerApi\Api\GenerateLoginCustomerTokenInterface;
use Magento\LoginAsCustomerApi\Api\GetAuthenticationDataBySecretInterface;
use Magento\LoginAsCustomerApi\Api\IsLoginAsCustomerEnabledForCustomerInterface;
use Magento\LoginAsCustomerApi\Api\IsLoginAsCustomerSessionActiveInterface;
use Magento\User\Model\UserFactory;

/**
 * @inheritdoc
 */
class GenerateLoginCustomerToken implements GenerateLoginCustomerTokenInterface
{
    /**
     * ACL resource the admin encoded in the secret must be granted
     */
    private const ADMIN_RESOURCE = 'Magento_LoginAsCustomer::login';

    /**
     * @param GetAuthenticationDataBySecretInterface $getAuthenticationDataBySecret
     * @param LoginAsCustomerConfig $loginAsCustomerConfig
     * @param TokenManager $tokenManager
     * @param IsLoginAsCustomerSessionActiveInterface $isLoginAsCustomerSessionActive
     * @param IsLoginAsCustomerEnabledForCustomerInterface $isLoginAsCustomerEnabledForCustomer
     * @param UserFactory $userFactory
     * @param PolicyInterface $aclPolicy
     */
    public function __construct(
        private readonly GetAuthenticationDataBySecretInterface $getAuthenticationDataBySecret,
        private readonly LoginAsCustomerConfig $loginAsCustomerConfig,
        private readonly TokenManager $tokenManager,
        private readonly IsLoginAsCustomerSessionActiveInterface $isLoginAsCustomerSessionActive,
        private readonly IsLoginAsCustomerEnabledForCustomerInterface $isLoginAsCustomerEnabledForCustomer,
        private readonly UserFactory $userFactory,
        private readonly PolicyInterface $aclPolicy
    ) {
    }

    /**
     * @inheritdoc
     */
    public function createCustomerAccessToken(string $secret): string
    {
        if (!$this->loginAsCustomerConfig->isEnabled()) {
            throw new LocalizedException(__('Login As Customer module is disabled.'));
        }

        try {
            $authenticationData = $this->getAuthenticationDataBySecret->execute($secret);
        } catch (\Exception $e) {
            throw new AuthenticationException(__('Invalid or expired secret.'));
        }
        $customerId = (int)$authenticationData->getCustomerId();
        $adminId = (int)$authenticationData->getAdminId();

        // The secret is only valid while the admin/customer session it was issued for is persisted;
        // revoking the secret, or the admin logging out, removes it.
        if (!$this->isLoginAsCustomerSessionActive->execute($customerId, $adminId)) {
            throw new AuthenticationException(__('Invalid or expired secret.'));
        }

        $this->validateAdmin($adminId);
        $this->validateCustomer($customerId);

        $context = new CustomUserContext($customerId, CustomUserContext::USER_TYPE_CUSTOMER);

        return $this->tokenManager->create($context, $this->tokenManager->createUserTokenParameters());
    }

    /**
     * Check that the admin the secret was issued for still exists, is active and may login as customer
     *
     * @param int $adminId
     * @return void
     * @throws AuthorizationException
     */
    private function validateAdmin(int $adminId): void
    {
        $user = $this->userFactory->create()->load($adminId);
        if (!$user->getId()
            || !$user->getIsActive()
            || !$this->aclPolicy->isAllowed($user->getAclRole(), self::ADMIN_RESOURCE)
        ) {
            throw new AuthorizationException(
                __('The admin user who issued the secret is not allowed to login as customer.')
            );
        }
    }

    /**
     * Check that Login as Customer is allowed for the customer, including remote shopping assistance consent
     *
     * @param int $customerId
     * @return void
     * @throws AuthorizationException
     */
    private function validateCustomer(int $customerId): void
    {
        $result = $this->isLoginAsCustomerEnabledForCustomer->execute($customerId);
        if (!$result->isEnabled()) {
            throw new AuthorizationException(
                __('Login as Customer is not allowed for this customer: %1', implode(' ', $result->getMessages()))
            );
        }
    }
}
