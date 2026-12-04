<?php
/**
 * Copyright 2025 Adobe
 * All rights reserved.
 */
declare(strict_types=1);

use Magento\Authorization\Model\ResourceModel\Role as RoleResource;
use Magento\Authorization\Model\RoleFactory;
use Magento\Framework\App\ResourceConnection;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\User\Model\ResourceModel\User as UserResource;
use Magento\User\Model\User;

$objectManager = Bootstrap::getObjectManager();
$users = [
    'TestAdminLoginAsCustomer' => 'login_as_customer_api_role',
    'TestAdminLoginAsCustomerNoAcl' => 'login_as_customer_api_no_acl_role',
    'TestAdminImpersonator' => 'login_as_customer_impersonator_role',
];

$resourceConnection = $objectManager->get(ResourceConnection::class);
foreach ($users as $username => $roleName) {
    /** @var User $user */
    $user = $objectManager->create(User::class);
    $user->load($username, 'username');
    if ($user->getId()) {
        $resourceConnection->getConnection()->delete(
            $resourceConnection->getTableName('login_as_customer'),
            ['admin_id = ?' => (int)$user->getId()]
        );
        $objectManager->get(UserResource::class)->delete($user);
    }

    // Deleting the role cascades to its authorization rules.
    $role = $objectManager->get(RoleFactory::class)->create();
    $role->load($roleName, 'role_name');
    if ($role->getId()) {
        $objectManager->get(RoleResource::class)->delete($role);
    }
}
