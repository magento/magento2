<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\GraphQl\Test\Unit\Query;

use GraphQL\Error\Error;
use Magento\Framework\App\State as AppState;
use Magento\Framework\GraphQl\Exception\GraphQlAlreadyExistsException;
use Magento\Framework\GraphQl\Exception\GraphQlAuthenticationException;
use Magento\Framework\GraphQl\Exception\GraphQlAuthorizationException;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Exception\GraphQlNoSuchEntityException;
use Magento\Framework\GraphQl\Exception\GraphQlServerException;
use Magento\Framework\GraphQl\Query\ErrorHandler;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class ErrorHandlerTest extends TestCase
{
    /**
     * @var ErrorHandler
     */
    private $errorHandler;

    /**
     * @var MockObject|LoggerInterface
     */
    private $loggerMock;

    /**
     * @var MockObject|AppState
     */
    private $appStateMock;

    protected function setUp(): void
    {
        $this->loggerMock = $this->createMock(LoggerInterface::class);
        $this->appStateMock = $this->createMock(AppState::class);
        $this->errorHandler = new ErrorHandler($this->loggerMock, $this->appStateMock);
    }

    #[DataProvider('errorsDataProvider')]
    public function testHandle(array $errors, string $mode, int $logCallCount): void
    {
        $formatter = fn ($str) => $str;
        $this->appStateMock->expects(self::atLeastOnce())->method('getMode')->willReturn($mode);
        $this->loggerMock->expects(self::exactly($logCallCount))->method('error');
        $this->errorHandler->handle($errors, $formatter);
    }

    public static function errorsDataProvider(): array
    {
        $inputException = new GraphQlInputException(__('Input error'));
        $serverException = new GraphQlServerException(__('Server error'));
        return [
            [
                [new Error('Error 1'), new Error('Error 2')], AppState::MODE_DEVELOPER, 2
            ],
            [
                [new Error('Error 1'), new Error('Error 2')], AppState::MODE_PRODUCTION, 1
            ],
            [
                [new Error('Error 1', extensions: ['category' => 'graphql-input'])], AppState::MODE_DEVELOPER, 0
            ],
            [
                [new Error('Error 1', extensions: ['category' => 'graphql-server'])], AppState::MODE_DEVELOPER, 1
            ],
            [
                [new Error('Error 1', previous: $inputException)], AppState::MODE_DEVELOPER, 0
            ],
            [
                [new Error('Error 1', previous: $serverException)], AppState::MODE_DEVELOPER, 1
            ],
            'already-exists category' => [
                [new Error('Error 1', extensions: ['category' => 'graphql-already-exists'])],
                AppState::MODE_DEVELOPER,
                0
            ],
            'authentication category' => [
                [new Error('Error 1', extensions: ['category' => 'graphql-authentication'])],
                AppState::MODE_DEVELOPER,
                0
            ],
            'authorization category' => [
                [new Error('Error 1', extensions: ['category' => 'graphql-authorization'])],
                AppState::MODE_DEVELOPER,
                0
            ],
            'no-such-entity category' => [
                [new Error('Error 1', extensions: ['category' => 'graphql-no-such-entity'])],
                AppState::MODE_DEVELOPER,
                0
            ],
            'already-exists previous' => [
                [new Error('Error 1', previous: new GraphQlAlreadyExistsException(__('Already exists')))],
                AppState::MODE_DEVELOPER,
                0
            ],
            'authentication previous' => [
                [new Error('Error 1', previous: new GraphQlAuthenticationException(__('Authentication error')))],
                AppState::MODE_DEVELOPER,
                0
            ],
            'authorization previous' => [
                [new Error('Error 1', previous: new GraphQlAuthorizationException(__('Authorization error')))],
                AppState::MODE_DEVELOPER,
                0
            ],
            'no-such-entity previous' => [
                [new Error('Error 1', previous: new GraphQlNoSuchEntityException(__('No such entity')))],
                AppState::MODE_DEVELOPER,
                0
            ],
            'mixed client and server errors' => [
                [
                    new Error('Error 1', extensions: ['category' => 'graphql-no-such-entity']),
                    new Error('Error 2', extensions: ['category' => 'graphql-server']),
                    new Error('Error 3'),
                ],
                AppState::MODE_DEVELOPER,
                2
            ],
        ];
    }
}
