<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\GraphQl\Config;

use Laminas\Http\Headers;
use Magento\Framework\App\Cache;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Config\FileResolverInterface;
use Magento\Framework\GraphQl\Config;
use Magento\Framework\GraphQl\Schema\SchemaGenerator;
use Magento\Framework\GraphQl\Schema\Type\Output\OutputMapper;
use Magento\Framework\GraphQlSchemaStitching\GraphQlReader;
use Magento\Framework\GraphQlSchemaStitching\Reader;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\GraphQl\Controller\GraphQl;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Default values declared on input object fields in the SDL reach introspection and resolvers
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
#[AppArea('graphql')]
class InputObjectFieldDefaultsTest extends TestCase
{
    /**
     * @var ObjectManagerInterface
     */
    private $objectManager;

    /**
     * @var GraphQl
     */
    private $graphQlController;

    /**
     * @var SerializerInterface
     */
    private $jsonSerializer;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->objectManager = Bootstrap::getObjectManager();
        $this->objectManager->get(Cache::class)->clean();
        $schemaFile = __DIR__ . '/../_files/schema_input_field_defaults.graphqls';
        $fileResolver = $this->createStub(FileResolverInterface::class);
        $fileResolver->method('get')->willReturn([$schemaFile => file_get_contents($schemaFile)]);
        $graphQlReader = $this->objectManager->create(GraphQlReader::class, ['fileResolver' => $fileResolver]);
        $reader = $this->objectManager->create(
            Reader::class, // phpstan:ignore
            ['readers' => ['graphql_reader' => $graphQlReader]]
        );
        $data = $this->objectManager->create(Data::class, ['reader' => $reader]); // phpstan:ignore
        $config = $this->objectManager->create(Config::class, ['data' => $data]);
        $outputMapper = $this->objectManager->create(OutputMapper::class, ['config' => $config]);
        $schemaGenerator = $this->objectManager->create(SchemaGenerator::class, ['outputMapper' => $outputMapper]);
        $this->graphQlController = $this->objectManager->create(
            GraphQl::class,
            ['schemaGenerator' => $schemaGenerator]
        );
        $this->jsonSerializer = $this->objectManager->get(SerializerInterface::class);
    }

    public function testDefaultsAreIntrospected(): void
    {
        $output = $this->dispatchQuery(
            '{ __type(name: "InputFieldDefaultsInput") { inputFields { name defaultValue } } }'
        );

        $this->assertEquals(
            [
                'limit' => '10',
                'ratio' => '1.5',
                'ids' => '[1, 2]',
                'enabled' => 'false',
                'label' => '"none"',
                'sort' => 'DESC',
                'plain' => null,
            ],
            array_column($output['data']['__type']['inputFields'], 'defaultValue', 'name')
        );
    }

    /**
     * @param string $input
     * @param array $expectedArgument
     */
    #[DataProvider('resolverArgumentDataProvider')]
    public function testDefaultsReachResolver(string $input, array $expectedArgument): void
    {
        $output = $this->dispatchQuery('{ inputFieldDefaults(input: ' . $input . ') }');

        $this->assertEquals(
            $expectedArgument,
            $this->jsonSerializer->unserialize($output['data']['inputFieldDefaults'])
        );
    }

    /**
     * @return array
     */
    public static function resolverArgumentDataProvider(): array
    {
        return [
            'omitted fields get their defaults' => [
                '{}',
                [
                    'limit' => 10,
                    'ratio' => 1.5,
                    'ids' => [1, 2],
                    'enabled' => false,
                    'label' => 'none',
                    'sort' => 'DESC',
                ],
            ],
            'given fields keep their values' => [
                '{limit: 3, ratio: 0.5, ids: [7], enabled: true, label: "x", sort: ASC, plain: "y"}',
                [
                    'limit' => 3,
                    'ratio' => 0.5,
                    'ids' => [7],
                    'enabled' => true,
                    'label' => 'x',
                    'sort' => 'ASC',
                    'plain' => 'y',
                ],
            ],
        ];
    }

    /**
     * Dispatch a GraphQL query to the controller and return the decoded response
     *
     * @param string $query
     * @return array
     */
    private function dispatchQuery(string $query): array
    {
        /** @var Http $request */
        $request = $this->objectManager->get(Http::class);
        $request->setPathInfo('/graphql');
        $request->setMethod('POST');
        $request->setContent(json_encode(['query' => $query]));
        $request->setHeaders(
            $this->objectManager->create(Headers::class)->addHeaders(['Content-Type' => 'application/json'])
        );

        $output = $this->jsonSerializer->unserialize($this->graphQlController->dispatch($request)->getContent());
        $this->assertArrayNotHasKey('errors', $output, json_encode($output['errors'] ?? []));

        return $output;
    }
}
