# Magento_LoginAsCustomerApi module

This module provides API for ability to login into customer account for an admin user.

## Public APIs

- `\Magento\LoginAsCustomerApi\Api\Data\AuthenticationDataInterface`:
    - contains authentication data

- `\Magento\LoginAsCustomerApi\Api\Data\IsLoginAsCustomerEnabledForCustomerResultInterface`:
    - contains the result of the check whether the login as customer is enabled

- `\Magento\LoginAsCustomerApi\Api\AuthenticateCustomerBySecretInterface`:
    - authenticate a customer by secret

- `\Magento\LoginAsCustomerApi\Api\ConfigInterface`:
    - check if Login as Customer extension is enabled
    - check if store view manual choice is enabled
    - get authentication data expiration time (in seconds)

- `\Magento\LoginAsCustomerApi\Api\DeleteAuthenticationDataForUserInterface`:
    - delete authentication data by user id

- `\Magento\LoginAsCustomerApi\Api\DeleteAuthenticationDataBySecretInterface`:
    - revoke a secret by deleting the Login as Customer session of the admin/customer pair encoded in it

- `\Magento\LoginAsCustomerApi\Api\GenerateAuthenticationSecretInterface`:
    - generate authentication secret

- `\Magento\LoginAsCustomerApi\Api\GetAuthenticationDataBySecretInterface`:
    - get authentication data by secret

- `\Magento\LoginAsCustomerApi\Api\GetLoggedAsCustomerAdminIdInterface`:
    - get id of admin logged as customer

- `\Magento\LoginAsCustomerApi\Api\GetLoggedAsCustomerCustomerIdInterface`:
    - get id of customer admin is logged as
  
- `\Magento\LoginAsCustomerApi\Api\IsLoginAsCustomerEnabledForCustomerInterface`:
    - check if login as customer functionality is enabled for customer

- `\Magento\LoginAsCustomerApi\Api\IsLoginAsCustomerSessionActiveInterface`:
    - check if Login as Customer session is still active

- `\Magento\LoginAsCustomerApi\Api\SaveAuthenticationDataInterface`:
    - save authentication data. Return secret key

- `\Magento\LoginAsCustomerApi\Api\SetLoggedAsCustomerAdminIdInterface`:
    - set id of admin logged as customer

- `\Magento\LoginAsCustomerApi\Api\SetLoggedAsCustomerCustomerIdInterface`:
    - set id of customer admin is logged as

- `\Magento\LoginAsCustomerApi\Api\GenerateLoginCustomerTokenInterface`:
    - generate a customer access token from a valid Login As Customer secret

## REST API

Both endpoints require an admin or integration token. The secret is the value returned by
`SaveAuthenticationDataInterface::execute()`, and the admin it was issued for is encoded in it.
Secrets contain `/`, `+` and `=`, so they are always sent raw in a JSON body, never in the URL.

### Exchange a secret for a customer token

`POST /V1/integration/customer/login-as-customer`, body `{"secret": "<secret>"}`, ACL `Magento_LoginAsCustomerApi::token`.

Returns a customer access token when all of these are true:

- Login as Customer is enabled
- the secret can be decrypted and is less than 10 seconds old
- the admin/customer session the secret was issued for still exists (it has not been revoked and the admin has not logged out)
- the admin who issued the secret still exists, is active and is granted `Magento_LoginAsCustomer::login`
- Login as Customer is allowed for the customer, including the remote shopping assistance consent

Each issued token is recorded in the Login as Customer log (`Magento_LoginAsCustomerLog`) with the admin who issued the secret.

### Revoke a secret

`POST /V1/login-as-customer/authentication/revoke`, body `{"secret": "<secret>"}`, ACL `Magento_LoginAsCustomerApi::delete`.

This deletes the `login_as_customer` row for the admin/customer pair encoded in the secret. After that, the secret, and any other
secret issued for the same pair, is rejected by the token endpoint. Customer tokens issued earlier stay valid until they expire or
are revoked through the customer token API. An invalid or expired secret returns an authentication error.

For information about a public API, see [Public interfaces & APIs](https://developer.adobe.com/commerce/php/development/components/api-concepts/).

## Additional information

This module is a part of Login As Customer feature.

[Learn more about Login As Customer feature](https://experienceleague.adobe.com/en/docs/commerce-admin/customers/customer-accounts/manage/login-as-customer).
