<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\GraphQl\Test\Unit\Controller\HttpRequestValidator;

use GraphQL\Language\Parser;
use Magento\Framework\App\Request\Http;
use Magento\Framework\GraphQl\Query\QueryParser;
use Magento\GraphQl\Controller\HttpRequestValidator\HttpVerbValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class HttpVerbValidatorTest extends TestCase
{
    #[DataProvider('nonStringQueries')]
    public function testNonStringQueryIsLeftToController(mixed $query): void
    {
        $request = $this->createMock(Http::class);
        $request->method('isPost')->willReturn(false);
        $request->method('getParam')->with('query', '')->willReturn($query);
        $parser = $this->createMock(QueryParser::class);
        $parser->expects($this->never())->method('parse');

        (new HttpVerbValidator($parser))->validate($request);

        $validRequest = $this->createMock(Http::class);
        $validRequest->method('isPost')->willReturn(false);
        $validRequest->method('getParam')->willReturnMap([['query', '', '{ __typename }']]);
        $validParser = $this->createMock(QueryParser::class);
        $validParser->expects($this->once())->method('parse')->with('{ __typename }')
            ->willReturnCallback(static fn (string $value) => Parser::parse($value));
        (new HttpVerbValidator($validParser))->validate($validRequest);

        $emptyRequest = $this->createMock(Http::class);
        $emptyRequest->method('isPost')->willReturn(false);
        $emptyRequest->method('getParam')->willReturnMap([['query', '', '']]);
        (new HttpVerbValidator($parser))->validate($emptyRequest);
    }

    public static function nonStringQueries(): array
    {
        return [
            'array' => [['x']],
            'boolean' => [true],
            'integer' => [5],
            'float' => [1.5],
        ];
    }
}
