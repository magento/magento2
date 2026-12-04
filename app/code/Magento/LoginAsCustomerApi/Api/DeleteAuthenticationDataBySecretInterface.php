<?php
/**
 * Copyright 2025 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\LoginAsCustomerApi\Api;

/**
 * Revoke the Login as Customer authentication data a secret was issued for.
 *
 * The secret itself is a short-lived encrypted payload and is never stored. Revoking it removes the
 * persisted Login as Customer session of the admin/customer pair encoded in the secret, so neither
 * the secret nor any other secret issued for that pair can be exchanged for a customer token anymore.
 *
 * @api
 */
interface DeleteAuthenticationDataBySecretInterface
{
    /**
     * Revoke authentication data by secret
     *
     * @param string $secret Raw (not URL-encoded) secret as returned by SaveAuthenticationDataInterface
     * @return void
     * @throws \Magento\Framework\Exception\AuthenticationException When the secret is invalid or expired
     */
    public function execute(string $secret): void;
}
