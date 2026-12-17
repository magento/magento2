<?php
/**
 * Copyright 2025 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\LoginAsCustomer\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\AuthenticationException;
use Magento\LoginAsCustomerApi\Api\DeleteAuthenticationDataBySecretInterface;
use Magento\LoginAsCustomerApi\Api\GetAuthenticationDataBySecretInterface;

/**
 * @inheritdoc
 */
class DeleteAuthenticationDataBySecret implements DeleteAuthenticationDataBySecretInterface
{
    /**
     * @param ResourceConnection $resourceConnection
     * @param GetAuthenticationDataBySecretInterface $getAuthenticationDataBySecret
     */
    public function __construct(
        private readonly ResourceConnection $resourceConnection,
        private readonly GetAuthenticationDataBySecretInterface $getAuthenticationDataBySecret
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute(string $secret): void
    {
        try {
            $authenticationData = $this->getAuthenticationDataBySecret->execute($secret);
        } catch (\Exception $e) {
            throw new AuthenticationException(__('Invalid or expired secret.'));
        }

        $this->resourceConnection->getConnection()->delete(
            $this->resourceConnection->getTableName('login_as_customer'),
            [
                'customer_id = ?' => (int)$authenticationData->getCustomerId(),
                'admin_id = ?' => (int)$authenticationData->getAdminId(),
            ]
        );
    }
}
