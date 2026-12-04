<?php
/**
 * Copyright 2025 Adobe
 * All rights reserved.
 */
declare(strict_types=1);

use Magento\Authorization\Model\Acl\Role\Group;
use Magento\Authorization\Model\ResourceModel\Role as RoleResource;
use Magento\Authorization\Model\ResourceModel\Rules as RulesResource;
use Magento\Authorization\Model\RoleFactory;
use Magento\Authorization\Model\RulesFactory;
use Magento\Authorization\Model\UserContextInterface;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\User\Model\ResourceModel\User as UserResource;
use Magento\User\Model\User;

/**
 * Admin users used by the Login as Customer REST API tests:
 * - TestAdminLoginAsCustomer: API caller allowed to exchange and revoke secrets
 * - TestAdminLoginAsCustomerNoAcl: API caller without the Login as Customer API resources
 * - TestAdminImpersonator: admin the secrets are issued for, allowed to login as customer
 */
$objectManager = Bootstrap::getObjectManager();
$users = [
    'TestAdminLoginAsCustomer' => [
        'role' => 'login_as_customer_api_role',
        'resources' => ['Magento_LoginAsCustomerApi::token', 'Magento_LoginAsCustomerApi::delete'],
    ],
    'TestAdminLoginAsCustomerNoAcl' => [
        'role' => 'login_as_customer_api_no_acl_role',
        'resources' => ['Magento_Customer::customer'],
    ],
    'TestAdminImpersonator' => [
        'role' => 'login_as_customer_impersonator_role',
        'resources' => ['Magento_LoginAsCustomer::login'],
    ],
];

foreach ($users as $username => $config) {
    $role = $objectManager->get(RoleFactory::class)->create();
    $role->setName($config['role']);
    $role->setData('role_name', $config['role']);
    $role->setRoleType(Group::ROLE_TYPE);
    $role->setUserType((string)UserContextInterface::USER_TYPE_ADMIN);
    $objectManager->get(RoleResource::class)->save($role);

    $rules = $objectManager->get(RulesFactory::class)->create();
    $rules->setRoleId($role->getId());
    $rules->setResources($config['resources']);
    $objectManager->get(RulesResource::class)->saveRel($rules);

    $user = $objectManager->create(User::class);
    $user->setUsername($username)
        ->setFirstname('John')
        ->setLastname('Doe')
        ->setEmail(strtolower($username) . '@example.com')
        ->setPassword(\Magento\TestFramework\Bootstrap::ADMIN_PASSWORD)
        ->setIsActive(1)
        ->setRoleId($role->getId());
    $objectManager->get(UserResource::class)->save($user);
}
