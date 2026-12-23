<?php
/**
 * Copyright 2020 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Customer\Controller;

use Magento\Customer\Controller\Plugin\Account as AccountPlugin;
use Magento\Customer\Model\Session;
use Magento\Customer\Test\Fixture\Customer as CustomerFixture;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\TestCase\AbstractController;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Set of Tests to verify that Authentication methods work properly
 */
class AuthenticationTest extends AbstractController
{
    /**
     * Make sure that customized AccountPlugin was reverted.
     */
    protected function tearDown(): void
    {
        $this->resetAllowedActions();
        parent::tearDown();
    }

    /**
     * After changes to `di.xml` and overriding list of allowed actions, unallowed ones should cause redirect.
     */
    public function testExpectRedirectResponseWhenDispatchNotAllowedAction()
    {
        $this->overrideAllowedActions(['notExistingRoute']);

        $this->dispatch('customer/account/create');
        $this->assertRedirect($this->stringContains('customer/account/login'));
    }

    /**
     * Allowed actions should be rendered normally
     */
    public function testExpectPageResponseWhenAllowedAction()
    {
        $this->overrideAllowedActions(['create']);

        $this->dispatch('customer/account/create');
        $this->assertEquals(200, $this->getResponse()->getStatusCode());
    }

    /**
     * Guests should be sent to login by account actions which do not extend the deprecated AbstractAccount.
     *
     * @param string $actionName
     */
    #[DataProvider('compositionActionDataProvider')]
    public function testGuestIsRedirectedToLoginFromCompositionAction(string $actionName): void
    {
        $uri = 'testaccountaction/composition/' . $actionName;

        $this->dispatch($uri);

        $this->assertRedirect($this->stringContains('customer/account/login'));
        $this->assertEmpty($this->getResponse()->getBody());
        $this->assertStringContainsString(
            $uri,
            (string)$this->_objectManager->get(Session::class)->getBeforeAuthUrl(),
            'The requested page should be remembered to return to it after login.'
        );
    }

    /**
     * Guests should be able to open composition based account actions from the list of allowed actions.
     *
     * @param string $actionName
     */
    #[DataProvider('compositionActionDataProvider')]
    public function testGuestCanOpenAllowedCompositionAction(string $actionName): void
    {
        $this->overrideAllowedActions([$actionName]);

        $this->dispatch('testaccountaction/composition/' . $actionName);

        $this->assertEquals(200, $this->getResponse()->getStatusCode());
        $this->assertNotEmpty($this->getResponse()->getBody());
    }

    /**
     * Logged in customers should be able to open composition based account actions.
     *
     * @param string $actionName
     */
    #[DataProvider('compositionActionDataProvider')]
    #[DataFixture(CustomerFixture::class, as: 'customer')]
    public function testCustomerCanOpenCompositionAction(string $actionName): void
    {
        $customer = DataFixtureStorageManager::getStorage()->get('customer');
        $this->_objectManager->get(Session::class)->loginById((int)$customer->getId());

        $this->dispatch('testaccountaction/composition/' . $actionName);

        $this->assertEquals(200, $this->getResponse()->getStatusCode());
        $this->assertNotEmpty($this->getResponse()->getBody());
    }

    /**
     * Actions with every kind of return type an action may declare
     *
     * @return array
     */
    public static function compositionActionDataProvider(): array
    {
        return [
            '?Page' => ['nullablepage'],
            'Page' => ['strictpage'],
            'ResultInterface' => ['strictresult'],
            'ResultInterface|ResponseInterface' => ['resultorresponse'],
        ];
    }

    /**
     * Overrides list of `allowedActions` for Authorization Plugin
     *
     * @param string[] $allowedActions
     * @see \Magento\Customer\Controller\Plugin\Account
     */
    private function overrideAllowedActions(array $allowedActions): void
    {
        $allowedActions = array_combine($allowedActions, $allowedActions);
        $pluginFake = $this->_objectManager->create(AccountPlugin::class, ['allowedActions' => $allowedActions]);
        $this->_objectManager->addSharedInstance($pluginFake, AccountPlugin::class);
    }

    /**
     * Removes all the customizations applied to `allowedActions`
     * @see \Magento\Customer\Controller\Plugin\Account
     */
    private function resetAllowedActions()
    {
        $this->_objectManager->removeSharedInstance(AccountPlugin::class);
    }
}
