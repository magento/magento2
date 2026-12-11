<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Webapi\Model;

use Magento\TestFramework\Helper\Bootstrap;
use Magento\Webapi\Model\Cache\Type\Webapi;
use Magento\Webapi\Model\Config\ClassReflector;
use Magento\Webapi\Model\Fixture\NativeTypesService\Api\ServiceInterface;
use Magento\Webapi\Model\Rest\Swagger\Generator;
use PHPUnit\Framework\TestCase;

class NativeTypesServiceSchemaTest extends TestCase
{
    public function testSchemaContainsNativeDataPropertiesAndOperations(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $methods = $objectManager->get(ClassReflector::class)->reflectClassMethods(
            ServiceInterface::class,
            ['save', 'get']
        );
        foreach ($methods as &$method) {
            $method['resources'] = [];
        }
        unset($method);
        $metadata = $this->createStub(ServiceMetadata::class);
        $metadata->method('getRouteMetadata')->willReturnMap([
            ['nativeTypesService', [
                'description' => '',
                'methods' => $methods,
                'routes' => [
                    '/V1/native-types' => ['POST' => ['method' => 'save']],
                    '/V1/native-types/:id' => ['GET' => ['method' => 'get']],
                ],
            ]],
        ]);
        $cache = $this->createStub(Webapi::class);
        $cache->method('load')->willReturn(false);
        $generator = $objectManager->create(Generator::class, ['serviceMetadata' => $metadata, 'cache' => $cache]);

        $schema = json_decode(
            $generator->generate(['nativeTypesService'], 'https', 'example.com', '/rest/default/schema'),
            true,
            512,
            JSON_THROW_ON_ERROR
        );

        self::assertArrayHasKey('post', $schema['paths']['/V1/native-types']);
        self::assertArrayHasKey('get', $schema['paths']['/V1/native-types/{id}']);
        $reference = $schema['paths']['/V1/native-types']['post']['responses']['200']['schema']['$ref'];
        $definition = $schema['definitions'][substr($reference, strlen('#/definitions/'))];
        self::assertSame(['id' => ['type' => 'integer'], 'name' => ['type' => 'string']], $definition['properties']);
        self::assertSame(['id'], $definition['required']);
    }
}
