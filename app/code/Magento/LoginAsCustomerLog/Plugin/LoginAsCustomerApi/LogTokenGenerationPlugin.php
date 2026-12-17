<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\LoginAsCustomerLog\Plugin\LoginAsCustomerApi;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\LoginAsCustomerApi\Api\GenerateLoginCustomerTokenInterface;
use Magento\LoginAsCustomerApi\Api\GetAuthenticationDataBySecretInterface;
use Magento\LoginAsCustomerLog\Api\Data\LogInterfaceFactory;
use Magento\LoginAsCustomerLog\Api\SaveLogsInterface;
use Magento\User\Api\Data\UserInterfaceFactory;
use Magento\User\Model\ResourceModel\User;

/**
 * Attribute customer tokens issued from a Login as Customer secret to the admin who issued the secret.
 */
class LogTokenGenerationPlugin
{
    /**
     * @param GetAuthenticationDataBySecretInterface $getAuthenticationDataBySecret
     * @param LogInterfaceFactory $logFactory
     * @param SaveLogsInterface $saveLogs
     * @param CustomerRepositoryInterface $customerRepository
     * @param UserInterfaceFactory $userFactory
     * @param User $userResource
     */
    public function __construct(
        private readonly GetAuthenticationDataBySecretInterface $getAuthenticationDataBySecret,
        private readonly LogInterfaceFactory $logFactory,
        private readonly SaveLogsInterface $saveLogs,
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly UserInterfaceFactory $userFactory,
        private readonly User $userResource
    ) {
    }

    /**
     * Log the admin and customer a token has just been issued for.
     *
     * @param GenerateLoginCustomerTokenInterface $subject
     * @param string $result
     * @param string $secret
     * @return string
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterCreateCustomerAccessToken(
        GenerateLoginCustomerTokenInterface $subject,
        string $result,
        string $secret
    ): string {
        $authenticationData = $this->getAuthenticationDataBySecret->execute($secret);

        $customerId = (int)$authenticationData->getCustomerId();
        $userId = (int)$authenticationData->getAdminId();
        $user = $this->userFactory->create();
        $this->userResource->load($user, $userId);

        $log = $this->logFactory->create(
            [
                'data' => [
                    'customer_id' => $customerId,
                    'user_id' => $userId,
                    'customer_email' => $this->customerRepository->getById($customerId)->getEmail(),
                    'user_name' => $user->getUserName(),
                ],
            ]
        );
        $this->saveLogs->execute([$log]);

        return $result;
    }
}
