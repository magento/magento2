<?php
/**
 * Copyright 2027 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CustomerGraphQl\Test\Unit\Controller\HttpRequestValidator;

use Magento\CustomerGraphQl\Controller\HttpRequestValidator\AuthorizationRequestValidator;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Exception\AuthorizationException;
use Magento\Framework\GraphQl\Exception\GraphQlAuthenticationException;
use Magento\Integration\Api\Data\UserToken;
use Magento\Integration\Api\Exception\UserTokenException;
use Magento\Integration\Api\UserTokenReaderInterface;
use Magento\Integration\Api\UserTokenValidatorInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class AuthorizationRequestValidatorTest extends TestCase
{
    /** @var UserTokenReaderInterface&MockObject */
    private $tokenReader;

    /** @var UserTokenValidatorInterface&MockObject */
    private $tokenValidator;

    /** @var AuthorizationRequestValidator */
    private AuthorizationRequestValidator $model;

    protected function setUp(): void
    {
        $this->tokenReader = $this->createMock(UserTokenReaderInterface::class);
        $this->tokenValidator = $this->createMock(UserTokenValidatorInterface::class);
        $this->model = new AuthorizationRequestValidator($this->tokenReader, $this->tokenValidator);
    }

    #[DataProvider('ignoredHeaderDataProvider')]
    public function testHeaderWithoutBearerTokenIsIgnored($header): void
    {
        $this->tokenReader->expects($this->never())->method('read');

        $this->model->validate($this->createRequest($header));
    }

    public static function ignoredHeaderDataProvider(): array
    {
        return [[false], ['Basic token'], ['Bearer'], ['Bearer two tokens']];
    }

    public function testValidTokenIsCheckedOnce(): void
    {
        $this->tokenReader->expects($this->once())->method('read')->with('token')
            ->willReturn($this->createStub(UserToken::class));
        $this->tokenValidator->expects($this->once())->method('validate');

        $this->model->validate($this->createRequest('Bearer token'));
        $this->model->validate($this->createRequest('Bearer token'));
    }

    public function testUnreadableTokenIsCheckedOnceAndAlwaysRejected(): void
    {
        $this->tokenReader->expects($this->once())->method('read')
            ->willThrowException(new UserTokenException('Unreadable'));

        $this->assertSame('Unreadable', $this->getError('token'));
        $this->assertSame('Unreadable', $this->getError('token'));
    }

    public function testExpiredTokenIsCheckedOnceAndAlwaysRejected(): void
    {
        $this->tokenReader->method('read')->willReturn($this->createStub(UserToken::class));
        $this->tokenValidator->expects($this->once())->method('validate')
            ->willThrowException(new AuthorizationException(__('Expired')));

        $this->assertSame('Expired', $this->getError('token'));
        $this->assertSame('Expired', $this->getError('token'));
    }

    public function testResultIsNotUsedForAnotherToken(): void
    {
        $this->tokenReader->expects($this->exactly(3))->method('read')->willReturnCallback(
            fn (string $token) => $token === 'valid'
                ? $this->createStub(UserToken::class)
                : throw new UserTokenException('Unreadable')
        );

        $this->assertNull($this->getError('valid'));
        $this->assertSame('Unreadable', $this->getError('invalid'));
        $this->assertNull($this->getError('valid'));
    }

    public function testTokenIsCheckedAgainAfterResetState(): void
    {
        $this->tokenReader->method('read')->willReturn($this->createStub(UserToken::class));
        $isExpired = false;
        $this->tokenValidator->method('validate')->willReturnCallback(
            function () use (&$isExpired) {
                if ($isExpired) {
                    throw new AuthorizationException(__('Expired'));
                }
            }
        );

        $this->assertNull($this->getError('token'));
        $isExpired = true;
        $this->model->_resetState();
        $this->assertSame('Expired', $this->getError('token'));
        $isExpired = false;
        $this->model->_resetState();
        $this->assertNull($this->getError('token'));
    }

    public function testUnexpectedErrorIsNotRemembered(): void
    {
        $this->tokenReader->expects($this->exactly(2))->method('read')->willReturnOnConsecutiveCalls(
            $this->throwException(new \RuntimeException('Connection lost')),
            $this->createStub(UserToken::class)
        );

        try {
            $this->getError('token');
            $this->fail('The error must not be hidden');
        } catch (\RuntimeException $exception) {
            $this->assertSame('Connection lost', $exception->getMessage());
        }
        $this->assertNull($this->getError('token'));
    }

    private function getError(string $token): ?string
    {
        try {
            $this->model->validate($this->createRequest('Bearer ' . $token));
        } catch (GraphQlAuthenticationException $exception) {
            return $exception->getMessage();
        }

        return null;
    }

    private function createRequest($header): Http
    {
        $request = $this->createStub(Http::class);
        $request->method('getHeader')->willReturn($header);

        return $request;
    }
}
