<?php
/**
 * Copyright 2019 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\GraphQl\Query;

use GraphQL\Error\Error;
use Magento\Framework\App\State;
use Magento\Framework\Exception\AggregateExceptionInterface;
use Magento\Framework\GraphQl\Exception\GraphQlAlreadyExistsException;
use Magento\Framework\GraphQl\Exception\GraphQlAuthenticationException;
use Magento\Framework\GraphQl\Exception\GraphQlAuthorizationException;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Exception\GraphQlNoSuchEntityException;
use Psr\Log\LoggerInterface;

/**
 * @inheritDoc
 */
class ErrorHandler implements ErrorHandlerInterface
{
    /**
     * Client error categories that are returned to the caller and not logged
     */
    private const NOT_LOGGED_CATEGORIES = [
        GraphQlAlreadyExistsException::EXCEPTION_CATEGORY,
        GraphQlAuthenticationException::EXCEPTION_CATEGORY,
        GraphQlAuthorizationException::EXCEPTION_CATEGORY,
        GraphQlInputException::EXCEPTION_CATEGORY,
        GraphQlNoSuchEntityException::EXCEPTION_CATEGORY,
    ];

    /**
     * @var LoggerInterface
     */
    private $logger;

    /**
     * @var State
     */
    private $appState;

    /**
     * @param LoggerInterface $logger
     * @param State $appState
     */
    public function __construct(
        LoggerInterface $logger,
        State $appState
    ) {
        $this->logger = $logger;
        $this->appState = $appState;
    }

    /**
     * @inheritDoc
     */
    public function handle(array $errors, callable $formatter): array
    {
        $formattedErrors = [];

        // When not in developer mode, only log & report the first error for performance implications
        if ($this->appState->getMode() !== State::MODE_DEVELOPER) {
            $errors = array_splice($errors, 0, 1);
        }

        foreach ($errors as $error) {
            $this->log($error);
            $previousError = $error->getPrevious();
            if ($previousError instanceof AggregateExceptionInterface && !empty($previousError->getErrors())) {
                $aggregatedErrors = $previousError->getErrors();
                foreach ($aggregatedErrors as $aggregatedError) {
                    $this->logger->error($aggregatedError);
                    $formattedErrors[] = $formatter($aggregatedError);
                }
            } else {
                $formattedErrors[] = $formatter($error);
            }
        }
        return $formattedErrors;
    }

    /**
     * Log error.
     *
     * @param Error $error
     * @return void
     */
    private function log(Error $error): void
    {
        $extensions = $error->getExtensions();
        $category = $extensions['category'] ?? null;
        if (in_array($category, self::NOT_LOGGED_CATEGORIES, true)) {
            return;
        }

        $this->logger->error($error);
    }
}
