<?php
/**
 * Copyright 2024 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\GraphQl\Quote;

use Magento\Checkout\Test\Fixture\SetBillingAddress as SetBillingAddressFixture;
use Magento\Checkout\Test\Fixture\SetDeliveryMethod as SetDeliveryMethodFixture;
use Magento\Checkout\Test\Fixture\SetGuestEmail as SetGuestEmailFixture;
use Magento\Checkout\Test\Fixture\SetPaymentMethod as SetPaymentMethodFixture;
use Magento\Checkout\Test\Fixture\SetShippingAddress as SetShippingAddressFixture;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Model\CustomerRegistry;
use Magento\Customer\Test\Fixture\Customer;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Integration\Api\CustomerTokenServiceInterface;
use Magento\Quote\Model\QuoteIdToMaskedQuoteIdInterface;
use Magento\Quote\Test\Fixture\AddProductToCart as AddProductToCartFixture;
use Magento\Quote\Test\Fixture\GuestCart as GuestCartFixture;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\TestCase\GraphQlAbstract;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;

/**
 * Test merging guest orders into customer accounts via GraphQL.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class MergeGuestOrderTest extends GraphQlAbstract
{
    /**
     * @var QuoteIdToMaskedQuoteIdInterface
     */
    private $quoteIdToMaskedQuoteIdInterface;

    /**
     * @var CustomerTokenServiceInterface
     */
    private $customerTokenService;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $this->quoteIdToMaskedQuoteIdInterface = $objectManager->get(QuoteIdToMaskedQuoteIdInterface::class);
        $this->customerTokenService = $objectManager->get(CustomerTokenServiceInterface::class);
        /** @var ScopeConfigInterface $scopeConfig */
        $scopeConfig = $objectManager->get(ScopeConfigInterface::class);
        $scopeConfig->clean();
    }

    #[
        DataFixture(ProductFixture::class, as: 'product'),
        DataFixture(GuestCartFixture::class, ['reserved_order_id' => 'test_quote'], as: 'cart'),
        DataFixture(SetGuestEmailFixture::class, ['cart_id' => '$cart.id$']),
        DataFixture(AddProductToCartFixture::class, ['cart_id' => '$cart.id$', 'product_id' => '$product.id$']),
        DataFixture(SetBillingAddressFixture::class, ['cart_id' => '$cart.id$']),
        DataFixture(SetShippingAddressFixture::class, ['cart_id' => '$cart.id$']),
        DataFixture(SetDeliveryMethodFixture::class, ['cart_id' => '$cart.id$']),
        DataFixture(SetPaymentMethodFixture::class, ['cart_id' => '$cart.id$']),
    ]
    public function testMergeOrderInCreateAccount()
    {
        $cart = DataFixtureStorageManager::getStorage()->get('cart');
        $maskedQuoteId = $this->quoteIdToMaskedQuoteIdInterface->execute((int) $cart->getId());

        // Place guest order
        $query = $this->getPlaceOrderQuery($maskedQuoteId);
        $placeOrderResponse = $this->graphQlMutation($query);
        $guestEmail = $placeOrderResponse['placeOrder']['orderV2']['email'];

        // Create account with guest email id
        $query = $this->getCreateAccountQuery($guestEmail);
        $this->graphQlMutation($query);

        // Fetch guest order after create account (without email confirmation, order must not be linked)
        $orderNumber = $placeOrderResponse['placeOrder']['orderV2']['number'];
        $query = $this->getCustomerOrderQuery($orderNumber);
        $response = $this->graphQlQuery($query, [], '', $this->getHeaderMap($guestEmail));

        $guestCustomerOrder = $response['customer']['orders']['items'];

        $this->assertCount(0, $guestCustomerOrder);
    }

    #[
        Config('customer/create_account/confirm', '1'),
        DataFixture(ProductFixture::class, as: 'product'),
        DataFixture(GuestCartFixture::class, ['reserved_order_id' => 'test_quote_confirm'], as: 'cart'),
        DataFixture(SetGuestEmailFixture::class, ['cart_id' => '$cart.id$']),
        DataFixture(AddProductToCartFixture::class, ['cart_id' => '$cart.id$', 'product_id' => '$product.id$']),
        DataFixture(SetBillingAddressFixture::class, ['cart_id' => '$cart.id$']),
        DataFixture(SetShippingAddressFixture::class, ['cart_id' => '$cart.id$']),
        DataFixture(SetDeliveryMethodFixture::class, ['cart_id' => '$cart.id$']),
        DataFixture(SetPaymentMethodFixture::class, ['cart_id' => '$cart.id$']),
    ]
    public function testMergeOrderAfterEmailConfirmation(): void
    {
        $cart = DataFixtureStorageManager::getStorage()->get('cart');
        $maskedQuoteId = $this->quoteIdToMaskedQuoteIdInterface->execute((int) $cart->getId());

        // Place guest order
        $placeOrderResponse = $this->graphQlMutation($this->getPlaceOrderQuery($maskedQuoteId));
        $guestEmail = $placeOrderResponse['placeOrder']['orderV2']['email'];
        $orderNumber = $placeOrderResponse['placeOrder']['orderV2']['number'];

        // Create account with guest email while confirmation is required
        $this->graphQlMutation($this->getCreateAccountQuery($guestEmail));

        $objectManager = Bootstrap::getObjectManager();
        $orderRepository = $objectManager->get(OrderRepositoryInterface::class);
        $searchCriteriaBuilder = $objectManager->get(SearchCriteriaBuilder::class);
        $orders = $orderRepository->getList(
            $searchCriteriaBuilder->addFilter('increment_id', $orderNumber)->create()
        )->getItems();
        $order = reset($orders);

        // Before confirmation, guest order must remain unassigned
        $this->assertEquals(1, (int) $order->getCustomerIsGuest());
        $this->assertNull($order->getCustomerId());

        // Wrong confirmation key must fail and leave guest order unassigned
        try {
            $this->graphQlMutation($this->getConfirmEmailQuery($guestEmail, 'invalid-confirmation-key'));
            $this->fail('Expected GraphQlInputException for invalid confirmation key.');
        } catch (\Exception $e) {
            $this->assertStringContainsString('confirmation token is invalid', $e->getMessage());
        }
        $orderAfterInvalid = $orderRepository->get((int) $order->getEntityId());
        $this->assertEquals(1, (int) $orderAfterInvalid->getCustomerIsGuest());
        $this->assertNull($orderAfterInvalid->getCustomerId());

        // Confirm email via GraphQL confirmEmail mutation
        $customerRepository = $objectManager->get(CustomerRepositoryInterface::class);
        $customer = $customerRepository->get($guestEmail);
        $confirmationKey = (string) $customer->getConfirmation();
        $this->graphQlMutation($this->getConfirmEmailQuery($guestEmail, $confirmationKey));

        // Clear in-process CustomerRegistry cache so authentication reads the confirmed state from DB
        $objectManager->get(CustomerRegistry::class)->remove((int) $customer->getId());

        // After confirmation, guest order should be linked to the customer
        $query = $this->getCustomerOrderQuery($orderNumber);
        $response = $this->graphQlQuery($query, [], '', $this->getHeaderMap($guestEmail));
        $guestCustomerOrder = $response['customer']['orders']['items'];

        $this->assertCount(1, $guestCustomerOrder);
        $this->assertEquals($guestEmail, $guestCustomerOrder[0]['email']);
        $this->assertEquals($orderNumber, $guestCustomerOrder[0]['number']);

        // Re-confirming an already active account must fail
        try {
            $this->graphQlMutation($this->getConfirmEmailQuery($guestEmail, $confirmationKey));
            $this->fail('Expected error when confirming an already active account.');
        } catch (\Exception $e) {
            $this->assertStringContainsString('already active', $e->getMessage());
        }
    }

    #[
        DataFixture(ProductFixture::class, as: 'product'),
        DataFixture(Customer::class, ['email' => 'customer1@example.com', 'password' => 'test123#'], as: 'customer'),
        DataFixture(GuestCartFixture::class, ['reserved_order_id' => 'test_quote'], as: 'cart'),
        DataFixture(SetGuestEmailFixture::class, ['cart_id' => '$cart.id$', 'email' => 'customer1@example.com']),
        DataFixture(AddProductToCartFixture::class, ['cart_id' => '$cart.id$', 'product_id' => '$product.id$']),
        DataFixture(SetBillingAddressFixture::class, ['cart_id' => '$cart.id$']),
        DataFixture(SetShippingAddressFixture::class, ['cart_id' => '$cart.id$']),
        DataFixture(SetDeliveryMethodFixture::class, ['cart_id' => '$cart.id$']),
        DataFixture(SetPaymentMethodFixture::class, ['cart_id' => '$cart.id$']),
    ]
    public function testMergeOrderInPlaceGuestOrder()
    {
        $customerEmail = DataFixtureStorageManager::getStorage()->get('customer')->getEmail();
        $query = $this->getCustomerOrderQuery();
        $response = $this->graphQlQuery($query, [], '', $this->getHeaderMap($customerEmail));

        // Assert before place order
        $customerOrder = $response['customer']['orders']['items'];
        $this->assertEquals(0, count($customerOrder));

        // Place guest order
        $cart = DataFixtureStorageManager::getStorage()->get('cart');
        $maskedQuoteId = $this->quoteIdToMaskedQuoteIdInterface->execute((int) $cart->getId());
        $query = $this->getPlaceOrderQuery($maskedQuoteId);
        $this->graphQlMutation($query);

        // Assert before place order
        $query = $this->getCustomerOrderQuery();
        $response = $this->graphQlQuery($query, [], '', $this->getHeaderMap($customerEmail));
        $customerOrder = $response['customer']['orders']['items'];

        $this->assertEquals(1, count($customerOrder));
        $this->assertEquals($customerEmail, $customerOrder[0]['email']);
    }

    private function getCustomerOrderQuery(string $orderNumber = '')
    {
        if ($orderNumber) {
            return <<<QUERY
query {
  customer {
    orders(
    filter:{number:{eq:"{$orderNumber}"}}
    ) {
      items {
        email,
        number
      }
    }
  }
}
QUERY;
        } else {
            return <<<QUERY
query {
  customer {
    orders(
    currentPage:1
    ) {
      items {
        email,
        number
      }
    }
  }
}
QUERY;
        }
    }

    /**
     * @param string $email
     * @param string $confirmationKey
     * @return string
     */
    private function getConfirmEmailQuery(string $email, string $confirmationKey): string
    {
        return <<<QUERY
mutation {
  confirmEmail(
    input: {
      email: "{$email}"
      confirmation_key: "{$confirmationKey}"
    }
  ) {
    customer {
      email
    }
  }
}
QUERY;
    }

    /**
     * @param string $email
     * @return string
     */
    private function getCreateAccountQuery(string $email): string
    {
        return <<<QUERY
mutation {
  createCustomer(
    input: {
      firstname: "Fname"
      lastname: "Lname"
      email: "{$email}"
      password: "test123#"
    }
  ) {
    customer {
      firstname
      lastname
      is_subscribed
    }
  }
}
QUERY;
    }

    /**
     * @param string $maskedQuoteId
     * @return string
     */
    private function getPlaceOrderQuery(string $maskedQuoteId): string
    {
        return <<<QUERY
mutation {
  placeOrder(input: {cart_id: "{$maskedQuoteId}"}) {
    orderV2 {
      number,
      email
    }
  }
}
QUERY;
    }

    /**
     * @param string $username
     * @param string $password
     * @return array
     * @throws \Magento\Framework\Exception\AuthenticationException
     */
    private function getHeaderMap(string $username, string $password = 'test123#'): array
    {
        $customerToken = $this->customerTokenService->createCustomerAccessToken($username, $password);
        $headerMap = ['Authorization' => 'Bearer ' . $customerToken];
        return $headerMap;
    }
}
