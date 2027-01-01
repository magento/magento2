<?php
/**
 * Copyright 2027 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Integration\Test\Unit\Model\OpaqueToken;

use Magento\Authorization\Model\UserContextInterface;
use Magento\Framework\Oauth\Helper\Oauth;
use Magento\Integration\Api\Exception\UserTokenException;
use Magento\Integration\Api\IntegrationServiceInterface;
use Magento\Integration\Helper\Oauth\Data as OauthHelper;
use Magento\Integration\Model\Oauth\Token;
use Magento\Integration\Model\Oauth\TokenFactory;
use Magento\Integration\Model\OpaqueToken\Reader;
use Magento\Integration\Model\Validator\BearerTokenValidator;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class ReaderTest extends TestCase
{
    /** @var TokenFactory&MockObject */
    private $tokenFactory;

    /** @var Reader */
    private Reader $model;

    protected function setUp(): void
    {
        $this->tokenFactory = $this->createMock(TokenFactory::class);
        $helper = $this->createStub(OauthHelper::class);
        $helper->method('getCustomerTokenLifetime')->willReturn(1);
        $this->model = new Reader(
            $this->tokenFactory,
            $helper,
            $this->createStub(IntegrationServiceInterface::class),
            $this->createStub(BearerTokenValidator::class)
        );
    }

    public function testReadCustomerToken(): void
    {
        $token = str_repeat('a', Oauth::LENGTH_TOKEN);
        $this->expectTokenLoad($token, [
            'id' => 1,
            'user_type' => UserContextInterface::USER_TYPE_CUSTOMER,
            'customer_id' => 5,
            'created_at' => '2026-01-01 10:00:00',
        ]);

        $result = $this->model->read($token);

        $this->assertSame(5, $result->getUserContext()->getUserId());
        $this->assertSame(UserContextInterface::USER_TYPE_CUSTOMER, $result->getUserContext()->getUserType());
        $this->assertSame('2026-01-01 11:00:00', $result->getData()->getExpires()->format('Y-m-d H:i:s'));
    }

    public function testLongTokenIsRejectedWithoutLoading(): void
    {
        $this->tokenFactory->expects($this->never())->method('create');
        $this->expectException(UserTokenException::class);
        $this->expectExceptionMessage('Token does not exist');

        $this->model->read(str_repeat('a', Oauth::LENGTH_TOKEN + 1));
    }

    public function testUnknownTokenIsRejected(): void
    {
        $this->expectTokenLoad('unknown', []);
        $this->expectException(UserTokenException::class);
        $this->expectExceptionMessage('Token does not exist');

        $this->model->read('unknown');
    }

    public function testRevokedTokenIsRejected(): void
    {
        $this->expectTokenLoad('revoked', ['id' => 1, 'revoked' => 1]);
        $this->expectException(UserTokenException::class);
        $this->expectExceptionMessage('Token was revoked');

        $this->model->read('revoked');
    }

    private function expectTokenLoad(string $token, array $data): void
    {
        $model = $this->createPartialMock(Token::class, ['load', 'getId']);
        $model->method('getId')->willReturn($data['id'] ?? null);
        $model->setData($data);
        $model->expects($this->once())->method('load')->with($token, 'token')->willReturnSelf();
        $this->tokenFactory->expects($this->once())->method('create')->willReturn($model);
    }
}
