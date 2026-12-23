<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Customer\Test\Unit\Controller\Plugin;

use Closure;
use Magento\Customer\Controller\AbstractAccount;
use Magento\Customer\Controller\AccountInterface;
use Magento\Customer\Controller\Plugin\Account;
use Magento\Customer\Model\Session;
use Magento\Framework\App\ActionFlag;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Controller\ResultInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Magento\Framework\TestFramework\Unit\Helper\MockCreationTrait;

class AccountTest extends TestCase
{
    use MockCreationTrait;

    /**
     * @var string
     */
    private const EXPECTED_VALUE = 'expected_value';

    /**
     * @var Account
     */
    protected $plugin;

    /**
     * @var Session|MockObject
     */
    protected $sessionMock;

    /**
     * @var AccountInterface|MockObject
     */
    protected $actionMock;

    /**
     * @var Http|MockObject
     */
    protected $requestMock;

    /**
     * @var ActionFlag|MockObject
     */
    protected $actionFlagMock;

    /**
     * @var ResultInterface|MockObject
     */
    private $resultMock;

    /**
     * @var ResponseInterface|MockObject
     */
    private $responseMock;

    protected function setUp(): void
    {
        $this->sessionMock = $this->createPartialMockWithReflection(
            Session::class,
            ['authenticate', 'setNoReferer', 'unsNoReferer']
        );

        $this->actionMock = $this->createMock(AbstractAccount::class);

        $this->requestMock = $this->createPartialMock(HttpRequest::class, ['getActionName']);

        $this->resultMock = $this->createMock(ResultInterface::class);

        $this->responseMock = $this->createMock(ResponseInterface::class);

        $this->actionFlagMock = $this->createMock(ActionFlag::class);
    }

    /**
     * @param string $action
     * @param array $allowedActions
     * @param boolean $isAllowed
     * */
    #[DataProvider('beforeExecuteDataProvider')]
    public function testAroundExecuteInterruptsOriginalCallWhenNotAllowed(
        string $action,
        array $allowedActions,
        bool $isAllowed
    ) {
        /** @var callable|MockObject $proceedMock */
        $proceedMock = $this->createPartialMockWithReflection(\stdClass::class, ['__invoke']);

        $closureMock = Closure::fromCallable($proceedMock);

        $this->requestMock->expects($this->once())
            ->method('getActionName')
            ->willReturn($action);

        if ($isAllowed) {
            $proceedMock->expects($this->once())->method('__invoke')->willReturn($this->resultMock);
        } else {
            $proceedMock->expects($this->never())->method('__invoke');
        }

        $plugin = new Account($this->requestMock, $this->sessionMock, $allowedActions, $this->responseMock);
        $result = $plugin->aroundExecute($this->actionMock, $closureMock);

        if ($isAllowed) {
            $this->assertSame($this->resultMock, $result);
        } else {
            $this->assertNull($result);
        }
    }

    /**
     * Actions which are not based on AbstractAction may not support returning anything but a result of a certain type.
     */
    public function testAroundExecuteThrowsExceptionWithResponseForCompositionActionWhenNotAllowed(): void
    {
        $this->requestMock->method('getActionName')->willReturn('wrongaction');
        $this->sessionMock->expects($this->once())->method('authenticate')->willReturn(false);
        $proceed = function () {
            $this->fail('The action should not be executed.');
        };
        $plugin = new Account($this->requestMock, $this->sessionMock, ['testaction'], $this->responseMock);

        try {
            $plugin->aroundExecute($this->createMock(AccountInterface::class), $proceed);
            $this->fail('InvalidRequestException was expected.');
        } catch (InvalidRequestException $exception) {
            $this->assertSame($this->responseMock, $exception->getReplaceResult());
            $this->assertNull($exception->getMessages());
        }
    }

    /**
     * @param string $action
     * @param bool $isAuthenticated
     */
    #[DataProvider('compositionActionIsExecutedDataProvider')]
    public function testAroundExecuteProceedsForCompositionActionWhenAllowed(
        string $action,
        bool $isAuthenticated
    ): void {
        $this->requestMock->method('getActionName')->willReturn($action);
        $this->sessionMock->method('authenticate')->willReturn($isAuthenticated);
        $plugin = new Account($this->requestMock, $this->sessionMock, ['testaction'], $this->responseMock);

        $result = $plugin->aroundExecute($this->createMock(AccountInterface::class), fn () => $this->resultMock);

        $this->assertSame($this->resultMock, $result);
    }

    /**
     * @return array
     */
    public static function compositionActionIsExecutedDataProvider(): array
    {
        return [
            'guest, allowed action' => ['action' => 'testaction', 'isAuthenticated' => false],
            'customer, not allowed action' => ['action' => 'wrongaction', 'isAuthenticated' => true],
        ];
    }

    /**
     * @return array
     */
    public static function beforeExecuteDataProvider()
    {
        return [
            [
                'action' => 'TestAction',
                'allowedActions' => ['TestAction'],
                'isAllowed' => true
            ],
            [
                'action' => 'testaction',
                'allowedActions' => ['testaction'],
                'isAllowed' => true
            ],
            [
                'action' => 'wrongaction',
                'allowedActions' => ['testaction'],
                'isAllowed' => false
            ],
            [
                'action' => 'wrongaction',
                'allowedActions' => ['testaction'],
                'isAllowed' => false
            ],
            [
                'action' => 'wrongaction',
                'allowedActions' => [],
                'isAllowed' => false
            ],
        ];
    }
}
