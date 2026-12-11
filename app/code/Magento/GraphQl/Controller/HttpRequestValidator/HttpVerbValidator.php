<?php
/**
 * Copyright 2019 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\GraphQl\Controller\HttpRequestValidator;

use GraphQL\Language\AST\Node;
use GraphQL\Language\AST\NodeKind;
use GraphQL\Language\Visitor;
use Magento\Framework\App\HttpRequestInterface;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\App\Request\Http;
use Magento\Framework\GraphQl\Exception\MethodNotAllowedException;
use Magento\Framework\GraphQl\Query\QueryParser;
use Magento\Framework\Phrase;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\GraphQl\Controller\HttpRequestValidatorInterface;

/**
 * Validator to check HTTP verb for Graphql requests
 */
class HttpVerbValidator implements HttpRequestValidatorInterface
{
    /**
     * @var QueryParser
     */
    private $queryParser;

    /**
     * @var Json
     */
    private $json;

    /**
     * @param QueryParser|null $queryParser
     * @param Json|null $json
     */
    public function __construct(?QueryParser $queryParser = null, ?Json $json = null)
    {
        $this->queryParser = $queryParser ?: ObjectManager::getInstance()->get(QueryParser::class);
        $this->json = $json ?: ObjectManager::getInstance()->get(Json::class);
    }

    /**
     * Check if request is using correct verb for query or mutation
     *
     * @param HttpRequestInterface $request
     * @return void
     * @throws MethodNotAllowedException
     */
    public function validate(HttpRequestInterface $request): void
    {
        /** @var Http $request */
        if (false === $request->isPost()) {
            $query = $this->getQuery($request);
            if (!empty($query)) {
                $operationType = '';
                $parsedQuery = $this->queryParser->parse($query);
                Visitor::visit(
                    $parsedQuery,
                    [
                        'leave' => [
                            NodeKind::OPERATION_DEFINITION => function (Node $node) use (&$operationType) {
                                $operationType = $node->operation;
                            }
                        ]
                    ]
                );

                if ($operationType !== null && strtolower($operationType) === 'mutation') {
                    throw new MethodNotAllowedException(
                        new Phrase('Mutation requests allowed only for POST requests')
                    );
                }
            }
        }
    }

    /**
     * Read the GraphQL document from the query string, or from the JSON body of a QUERY request
     *
     * @param Http $request
     * @return string
     */
    private function getQuery(Http $request): string
    {
        if ($request->getMethod() !== 'QUERY') {
            return (string)$request->getParam('query', '');
        }

        try {
            $data = $this->json->unserialize((string)$request->getContent());
        } catch (\InvalidArgumentException) {
            return '';
        }

        return is_array($data) && is_string($data['query'] ?? null) ? $data['query'] : '';
    }
}
