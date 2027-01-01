<?php
/**
 * Copyright 2025 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\CustomerGraphQl\Controller\HttpRequestValidator;

use Magento\Framework\App\HttpRequestInterface;
use Magento\Framework\Exception\AuthorizationException;
use Magento\Framework\GraphQl\Exception\GraphQlAuthenticationException;
use Magento\Framework\ObjectManager\ResetAfterRequestInterface;
use Magento\GraphQl\Controller\HttpRequestValidatorInterface;
use Magento\Integration\Api\Exception\UserTokenException;
use Magento\Integration\Api\UserTokenReaderInterface;
use Magento\Integration\Api\UserTokenValidatorInterface;

class AuthorizationRequestValidator implements HttpRequestValidatorInterface, ResetAfterRequestInterface
{
    private const AUTH = 'Authorization';
    private const BEARER = 'bearer';
    private const HEADER_PIECES_COUNT = 2;

    /**
     * @var string|null
     */
    private ?string $checkedToken = null;

    /**
     * @var string|null
     */
    private ?string $tokenError = null;

    /**
     * AuthorizationRequestValidator Constructor
     *
     * @param UserTokenReaderInterface $tokenReader
     * @param UserTokenValidatorInterface $tokenValidator
     */
    public function __construct(
        private readonly UserTokenReaderInterface $tokenReader,
        private readonly UserTokenValidatorInterface $tokenValidator
    ) {
    }

    /**
     * Validate the authorization header bearer token if it is set
     *
     * @param HttpRequestInterface $request
     * @return void
     * @throws GraphQlAuthenticationException
     */
    public function validate(HttpRequestInterface $request): void
    {
        $authorizationHeaderValue = $request->getHeader(self::AUTH);
        if (!$authorizationHeaderValue) {
            return;
        }

        $headerPieces = explode(' ', $authorizationHeaderValue);
        if (count($headerPieces) !== self::HEADER_PIECES_COUNT || strtolower($headerPieces[0]) !== self::BEARER) {
            return;
        }

        // Called more than once per request
        $token = $headerPieces[1];
        if ($token !== $this->checkedToken) {
            $this->tokenError = $this->getTokenError($token);
            $this->checkedToken = $token;
        }

        if ($this->tokenError !== null) {
            throw new GraphQlAuthenticationException(__($this->tokenError));
        }
    }

    /**
     * Get the reason why the token is rejected
     *
     * @param string $token
     * @return string|null
     */
    private function getTokenError(string $token): ?string
    {
        try {
            $this->tokenValidator->validate($this->tokenReader->read($token));
        } catch (UserTokenException | AuthorizationException $exception) {
            return $exception->getMessage();
        }

        return null;
    }

    /**
     * @inheritDoc
     */
    public function _resetState(): void
    {
        $this->checkedToken = null;
        $this->tokenError = null;
    }
}
