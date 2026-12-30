<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\GraphQl\Test\Unit\Controller;

use GraphQL\Language\Parser;
use Magento\Framework\App\Area;
use Magento\Framework\App\AreaList;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Response\Http as HttpResponse;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\GraphQl\Exception\ExceptionFormatter;
use Magento\Framework\GraphQl\Query\Fields;
use Magento\Framework\GraphQl\Query\QueryParser;
use Magento\Framework\GraphQl\Query\QueryProcessor;
use Magento\Framework\GraphQl\Query\Resolver\ContextInterface;
use Magento\Framework\GraphQl\Schema\SchemaGeneratorInterface;
use Magento\Framework\Serialize\Serializer\Json as JsonSerializer;
use Magento\Framework\Webapi\Response;
use Magento\GraphQl\Controller\GraphQl;
use Magento\GraphQl\Controller\HttpRequestProcessor;
use Magento\GraphQl\Controller\HttpRequestValidator\HttpVerbValidator;
use Magento\GraphQl\Helper\Query\Logger\LogData;
use Magento\GraphQl\Model\GraphQl\RequestConfiguration;
use Magento\GraphQl\Model\Query\ContextFactoryInterface;
use Magento\GraphQl\Model\Query\Logger\LoggerPool;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class GraphQlTest extends TestCase
{
    #[DataProvider('malformedRequests')]
    public function testMalformedRequestReturnsBadRequest(string $method, string $body, array $params): void
    {
        $request = $this->createMock(Http::class);
        $request->method('isPost')->willReturn($method === 'POST');
        $request->method('isGet')->willReturn($method === 'GET');
        $request->method('getMethod')->willReturn($method);
        $request->method('getContent')->willReturn($body);
        $request->method('getParams')->willReturn($params);
        $request->method('getParam')->willReturnMap([['query', '', $params['query'] ?? '']]);
        $result = $this->createMock(Json::class);
        $result->expects($this->once())->method('setHttpResponseCode')->with(400)->willReturnSelf();
        $result->expects($this->once())->method('setData')->with($this->callback(
            static fn (array $data): bool => count($data['errors']) === 1
                && $data['errors'][0]['message'] === 'Syntax Error: Unable to parse the request.'
        ))->willReturnSelf();
        $response = $this->createMock(HttpResponse::class);
        $result->expects($this->once())->method('renderResult')->with($response)->willReturnSelf();
        $factory = $this->createMock(JsonFactory::class);
        $factory->method('create')->willReturn($result);
        $areaList = $this->createMock(AreaList::class);
        $areaList->method('getArea')->willReturn($this->createMock(Area::class));
        $parser = $this->createMock(QueryParser::class);
        $parser->method('parse')->willReturnCallback(static fn (string $query) => Parser::parse($query));
        $logData = $this->createMock(LogData::class);
        $logData->expects($this->once())->method('getLogData')->with($request, [], null, $response)->willReturn([]);
        $configuration = $this->createMock(RequestConfiguration::class);
        $configuration->method('getMaxRequestBodySize')->willReturn(1048576);
        $controller = new GraphQl(
            $this->createMock(Response::class),
            $this->createMock(SchemaGeneratorInterface::class),
            new JsonSerializer(),
            $this->createMock(QueryProcessor::class),
            $this->createMock(ExceptionFormatter::class),
            $this->createMock(ContextInterface::class),
            new HttpRequestProcessor([], [new HttpVerbValidator($parser)]),
            $this->createMock(Fields::class),
            $factory,
            $response,
            $this->createMock(ContextFactoryInterface::class),
            $logData,
            $this->createMock(LoggerPool::class),
            $areaList,
            $parser,
            $configuration
        );

        self::assertSame($response, $controller->dispatch($request));
    }

    public static function malformedRequests(): array
    {
        return [
            'POST boolean query' => ['POST', '{"query":true}', []],
            'POST array query' => ['POST', '{"query":["x"]}', []],
            'POST integer query' => ['POST', '{"query":5}', []],
            'POST false query' => ['POST', '{"query":false}', []],
            'POST object query' => ['POST', '{"query":{"x":1}}', []],
            'POST boolean body' => ['POST', 'true', []],
            'POST string body' => ['POST', '"x"', []],
            'POST integer body' => ['POST', '5', []],
            'POST zero body' => ['POST', '0', []],
            'POST null body' => ['POST', 'null', []],
            'POST string variables' => ['POST', '{"query":"{ __typename }","variables":"x"}', []],
            'POST boolean variables' => ['POST', '{"query":"{ __typename }","variables":true}', []],
            'POST numeric variables' => ['POST', '{"query":"{ __typename }","variables":5}', []],
            'GET array query' => ['GET', '', ['query' => ['x']]],
            'GET JSON boolean variables' => ['GET', '', ['query' => '{ __typename }', 'variables' => 'true']],
            'GET JSON string variables' => ['GET', '', ['query' => '{ __typename }', 'variables' => '"x"']],
            'GET JSON false variables' => ['GET', '', ['query' => '{ __typename }', 'variables' => 'false']],
            'GET JSON zero variables' => ['GET', '', ['query' => '{ __typename }', 'variables' => '0']],
            'GET JSON number variables' => ['GET', '', ['query' => '{ __typename }', 'variables' => '5']],
        ];
    }
}
