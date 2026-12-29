<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Paypal\Controller\Adminhtml\Transparent;

use Magento\Backend\Model\Session\Quote as QuoteSession;
use Magento\Framework\Acl\Builder as AclBuilder;
use Magento\Framework\DataObject;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\Framework\Session\Generic;
use Magento\Paypal\Model\Payflow\Service\Request\SecureToken;
use Magento\Paypal\Model\Payflow\TransparentSecureToken;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\TestCase\AbstractBackendController;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * @magentoAppArea adminhtml
 */
class RequestSecureTokenTest extends AbstractBackendController
{
    private const URI = 'backend/paypal/transparent/requestSecureToken';

    /**
     * @var string
     */
    protected $resource = 'Magento_Sales::create';

    /**
     * @var string
     */
    protected $uri = self::URI;

    /**
     * @var string
     */
    protected $httpMethod = 'POST';

    /**
     * @var SecureToken|MockObject
     */
    private $secureToken;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->secureToken = $this->createMock(SecureToken::class);
        $this->_objectManager->addSharedInstance($this->secureToken, SecureToken::class);
        $this->_objectManager->removeSharedInstance(TransparentSecureToken::class);
    }

    /**
     * @inheritdoc
     */
    protected function tearDown(): void
    {
        $this->_objectManager->removeSharedInstance(SecureToken::class);
        $this->_objectManager->removeSharedInstance(TransparentSecureToken::class);
        $this->_objectManager->get(AclBuilder::class)->resetRuntimeAcl();
        $this->_objectManager->get(QuoteSession::class)->clearStorage();
        $this->_objectManager->get(Generic::class)->unsQuoteId();
        parent::tearDown();
    }

    /**
     * @return void
     */
    #[Config('payment/payflowpro/active', '1', 'store', 'default')]
    #[DbIsolation(true)]
    public function testTokenIsNotRequestedWithoutLogin(): void
    {
        $this->initQuoteSession();
        $this->_auth->logout();
        $this->secureToken->expects($this->never())->method('requestToken');

        $this->dispatchRequest();

        $this->assertTrue($this->getResponse()->isRedirect());
        $this->assertNull($this->_objectManager->get(Generic::class)->getQuoteId());
    }

    /**
     * @return void
     */
    #[Config('payment/payflowpro/active', '1', 'store', 'default')]
    #[DbIsolation(true)]
    public function testTokenIsReturnedForAdminOrder(): void
    {
        $quoteId = $this->initQuoteSession();
        $this->secureToken->expects($this->once())
            ->method('requestToken')
            ->willReturn(new DataObject(['securetoken' => 'token', 'securetokenid' => 'token_id']));

        $this->dispatchRequest();

        $this->assertSame(200, $this->getResponse()->getHttpResponseCode());
        $this->assertSame(
            [
                'payflowpro' => ['fields' => ['securetoken' => 'token', 'securetokenid' => 'token_id']],
                'success' => true,
                'error' => false,
            ],
            $this->_objectManager->get(SerializerInterface::class)->unserialize($this->getResponse()->getBody())
        );
        $this->assertEquals($quoteId, $this->_objectManager->get(Generic::class)->getQuoteId());
    }

    /**
     * @param string|null $orderFlag
     * @param string $deniedResource
     * @param bool $isAllowed
     * @return void
     */
    #[Config('payment/payflowpro/active', '1', 'store', 'default')]
    #[DbIsolation(true)]
    #[DataProvider('orderFlowDataProvider')]
    public function testResourceOfOrderFlowIsRequired(?string $orderFlag, string $deniedResource, bool $isAllowed): void
    {
        $this->initQuoteSession($orderFlag);
        $acl = $this->_objectManager->get(AclBuilder::class)->getAcl();
        $acl->deny($this->_auth->getUser()->getRoles(), $deniedResource);
        $this->secureToken->expects($isAllowed ? $this->once() : $this->never())
            ->method('requestToken')
            ->willReturn(new DataObject(['securetoken' => 'token']));

        $this->dispatchRequest();

        $this->assertSame($isAllowed ? 200 : 403, $this->getResponse()->getHttpResponseCode());
    }

    /**
     * @return array
     */
    public static function orderFlowDataProvider(): array
    {
        return [
            'new order without create' => [null, 'Magento_Sales::create', false],
            'reorder without create' => ['reordered', 'Magento_Sales::create', true],
            'reorder without reorder' => ['reordered', 'Magento_Sales::reorder', false],
            'order edit without create' => ['order_id', 'Magento_Sales::create', true],
            'order edit without edit' => ['order_id', 'Magento_Sales::actions_edit', false],
        ];
    }

    /**
     * Prepare the admin quote session the way the order create page does
     *
     * @param string|null $orderFlag
     * @return int
     */
    private function initQuoteSession(?string $orderFlag = null): int
    {
        $quoteSession = $this->_objectManager->get(QuoteSession::class);
        $quoteSession->setStoreId(1);
        if ($orderFlag !== null) {
            $quoteSession->setData($orderFlag, 1);
        }

        return (int)$quoteSession->getQuote()->getId();
    }

    /**
     * @return void
     */
    private function dispatchRequest(): void
    {
        $this->getRequest()->setMethod('POST');
        $this->dispatch(self::URI);
    }
}
