<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Contact\Test\Unit\Controller\Index;

use Magento\Contact\Controller\Index\Post;
use Magento\Contact\Model\MailInterface;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Message\ManagerInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager as ObjectManagerHelper;
use Magento\Framework\UrlInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @covers \Magento\Contact\Controller\Index\Post
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class PostTest extends TestCase
{
    /**
     * @var Post
     */
    private $controller;

    /**
     * @var RedirectFactory|MockObject
     */
    private $redirectResultFactoryMock;

    /**
     * @var Redirect|MockObject
     */
    private $redirectResultMock;

    /**
     * @var UrlInterface|MockObject
     */
    private $urlMock;

    /**
     * @var Http|MockObject
     */
    private $requestStub;

    /**
     * @var ManagerInterface|MockObject
     */
    private $messageManagerMock;

    /**
     * @var DataPersistorInterface|MockObject
     */
    private $dataPersistorMock;

    /**
     * @var MailInterface|MockObject
     */
    private $mailMock;

    /**
     * test setup
     */
    protected function setUp(): void
    {
        $this->mailMock = $this->createMock(MailInterface::class);
        $contextMock = $this->createPartialMock(
            Context::class,
            ['getRequest', 'getResponse', 'getResultRedirectFactory', 'getUrl', 'getRedirect', 'getMessageManager']
        );
        $this->urlMock = $this->createMock(UrlInterface::class);
        $this->messageManagerMock = $this->createMock(ManagerInterface::class);
        $this->requestStub = $this->createPartialMock(
            Http::class,
            ['getPostValue', 'getParams', 'getParam', 'isPost']
        );

        $this->redirectResultMock = $this->createMock(Redirect::class);
        $this->redirectResultMock->method('setPath')->willReturnSelf();

        $this->redirectResultFactoryMock = $this->createPartialMock(
            RedirectFactory::class,
            ['create']
        );
        $this->redirectResultFactoryMock
            ->method('create')
            ->willReturn($this->redirectResultMock);

        $this->dataPersistorMock = $this->createMock(DataPersistorInterface::class);

        $contextMock->expects($this->any())
            ->method('getRequest')
            ->willReturn($this->requestStub);
        $contextMock->expects($this->any())
            ->method('getResponse')
            ->willReturn($this->createMock(ResponseInterface::class));
        $contextMock->expects($this->any())
            ->method('getMessageManager')
            ->willReturn($this->messageManagerMock);
        $contextMock->expects($this->any())
            ->method('getUrl')
            ->willReturn($this->urlMock);
        $contextMock->expects($this->once())
            ->method('getResultRedirectFactory')
            ->willReturn($this->redirectResultFactoryMock);

        $this->controller = (new ObjectManagerHelper($this))->getObject(
            Post::class,
            [
                'context' => $contextMock,
                'mail' => $this->mailMock,
                'dataPersistor' => $this->dataPersistorMock
            ]
        );
    }

    /**
     * Test ExecuteEmptyPost
     */
    public function testExecuteEmptyPost(): void
    {
        $this->stubRequestPostData([]);
        $this->assertSame($this->redirectResultMock, $this->controller->execute());
    }

    /**
     * Test exceute post validation
     *
     * @param array $postData
     */
    #[DataProvider('postDataProvider')]
    public function testExecutePostValidation($postData): void
    {
        $this->stubRequestPostData($postData);
        $this->messageManagerMock->expects($this->once())
            ->method('addErrorMessage');
        $this->dataPersistorMock->expects($this->once())
            ->method('set')
            ->with('contact_us', $postData);

        $this->controller->execute();
    }

    /**
     * Data provider for test exceute post validation
     */
    public static function postDataProvider(): array
    {
        return [
            [['name' => null, 'comment' => null, 'email' => '', 'hideit' => 'no']],
            [['name' => 'test', 'comment' => '', 'email' => '', 'hideit' => 'no']],
            [['name' => '', 'comment' => 'test', 'email' => '', 'hideit' => 'no']],
            [['name' => '', 'comment' => '', 'email' => 'test', 'hideit' => 'no']],
            [['name' => '', 'comment' => '', 'email' => '', 'hideit' => 'no']],
            [['name' => 'Name', 'comment' => 'Name', 'email' => 'invalidmail', 'hideit' => 'no']],
        ];
    }

    #[DataProvider('arrayParameterProvider')]
    public function testExecuteRejectsArrayParameter(string $field, array $value, string $message): void
    {
        $post = [
            'name' => 'Name',
            'comment' => 'Comment',
            'email' => 'valid@mail.com',
            'hideit' => '',
            'telephone' => ['invalid'],
            'custom' => ['option' => ['x']]
        ];
        $post[$field] = $value;
        $expectedPost = $post;
        unset($expectedPost['telephone']);
        if ($field !== 'hideit') {
            unset($expectedPost[$field]);
        }
        $this->stubRequestPostData($post);

        $this->mailMock->expects($this->never())->method('send');
        $this->messageManagerMock->expects($this->once())->method('addErrorMessage')->with(
            $this->callback(static fn ($actual): bool => (string)$actual === $message)
        );
        $this->messageManagerMock->expects($this->never())->method('addSuccessMessage');
        $this->dataPersistorMock->expects($this->once())->method('set')->with('contact_us', $expectedPost);
        $this->dataPersistorMock->expects($this->never())->method('clear');
        $this->redirectResultMock->expects($this->once())->method('setPath')->with('contact/index');

        $this->assertSame($this->redirectResultMock, $this->controller->execute());
    }

    public static function arrayParameterProvider(): array
    {
        $nameMessage = 'Enter the Name and try again.';
        $commentMessage = 'Enter the comment and try again.';
        $emailMessage = 'The email address is invalid. Verify the email address and try again.';
        $hideitMessage = 'An error occurred while processing your form. Please try again later.';

        return [
            'name' => ['name', ['x'], $nameMessage],
            'empty name' => ['name', [], $nameMessage],
            'comment' => ['comment', ['x'], $commentMessage],
            'empty comment' => ['comment', [], $commentMessage],
            'email' => ['email', ['x'], $emailMessage],
            'empty email' => ['email', [], $emailMessage],
            'hideit' => ['hideit', ['x'], $hideitMessage],
            'empty hideit' => ['hideit', [], $hideitMessage]
        ];
    }

    #[DataProvider('arrayTelephoneProvider')]
    public function testExecuteDropsArrayTelephone(array $telephone): void
    {
        $post = [
            'name' => 'Name',
            'comment' => 'Comment',
            'email' => 'valid@mail.com',
            'hideit' => '',
            'telephone' => $telephone,
            'custom' => ['option' => ['x']]
        ];
        $expectedPost = $post;
        unset($expectedPost['telephone']);
        $this->stubRequestPostData($post);

        $this->mailMock->expects($this->once())->method('send')->with(
            $post['email'],
            $this->callback(static function (array $variables) use ($expectedPost): bool {
                return $variables['data']->getData() === $expectedPost;
            })
        );
        $this->messageManagerMock->expects($this->never())->method('addErrorMessage');
        $this->messageManagerMock->expects($this->once())->method('addSuccessMessage');
        $this->dataPersistorMock->expects($this->once())->method('clear')->with('contact_us');
        $this->redirectResultMock->expects($this->once())->method('setPath')->with('contact/index');

        $this->assertSame($this->redirectResultMock, $this->controller->execute());
    }

    public function testExecutePersistsFilteredParamsAfterMailFailure(): void
    {
        $post = [
            'name' => 'Name',
            'comment' => 'Comment',
            'email' => 'valid@mail.com',
            'hideit' => '',
            'telephone' => ['x'],
            'custom' => ['option' => ['x']]
        ];
        $expectedPost = $post;
        unset($expectedPost['telephone']);
        $this->stubRequestPostData($post);
        $this->mailMock->expects($this->once())->method('send')->willThrowException(new \Exception());
        $this->messageManagerMock->expects($this->once())->method('addErrorMessage');
        $this->messageManagerMock->expects($this->never())->method('addSuccessMessage');
        $this->dataPersistorMock->expects($this->once())->method('set')->with('contact_us', $expectedPost);
        $this->dataPersistorMock->expects($this->never())->method('clear');
        $this->redirectResultMock->expects($this->once())->method('setPath')->with('contact/index');

        $this->assertSame($this->redirectResultMock, $this->controller->execute());
    }

    public static function arrayTelephoneProvider(): array
    {
        return [
            'non-empty' => [['x']],
            'empty' => [[]],
            'nested' => [[['x']]]
        ];
    }

    /**
     * Test ExecuteValidPost
     */
    public function testExecuteValidPost(): void
    {
        $postStub = [
            'name' => 'Name',
            'comment' => 'Comment',
            'email' => 'valid@mail.com',
            'hideit' => '',
            'telephone' => ' +1 234 567 '
        ];

        $this->dataPersistorMock->expects($this->once())
            ->method('clear')
            ->with('contact_us');

        $this->stubRequestPostData($postStub);

        $this->mailMock->expects($this->once())->method('send')->with(
            $postStub['email'],
            $this->callback(static function (array $variables) use ($postStub): bool {
                return $variables['data']->getData() === $postStub;
            })
        );
        $this->messageManagerMock->expects($this->never())->method('addErrorMessage');
        $this->messageManagerMock->expects($this->once())->method('addSuccessMessage');
        $this->redirectResultMock->expects($this->once())->method('setPath')->with('contact/index');

        $this->assertSame($this->redirectResultMock, $this->controller->execute());
    }

    /**
     * Stub request for post data
     *
     * @param array $post
     */
    private function stubRequestPostData($post): void
    {
        $this->requestStub
            ->expects($this->once())
            ->method('isPost')
            ->willReturn(!empty($post));
        $this->requestStub->method('getPostValue')->willReturn($post);
        $this->requestStub->method('getParams')->willReturn($post);
        $this->requestStub->method('getParam')->willReturnCallback(
            function ($key, $defaultValue) use ($post) {
                return $post[$key] ?? $defaultValue;
            }
        );
    }
}
