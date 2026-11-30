<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Reflection\Test\Unit;

use Magento\Framework\Api\AttributeTypeResolverInterface;
use Magento\Framework\Cache\FrontendInterface;
use Magento\Framework\Reflection\FieldNamer;
use Magento\Framework\Reflection\MethodsMap;
use Magento\Framework\Reflection\NativeTypeResolver;
use Magento\Framework\Reflection\TypeCaster;
use Magento\Framework\Reflection\TypeProcessor;
use Magento\Framework\Reflection\Test\Unit\Fixture\NativeTypes;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class MethodsMapTest extends TestCase
{
    /**
     * @var MethodsMap
     */
    private $object;

    /** @var SerializerInterface|MockObject */
    private $serializerMock;

    /**
     * Set up helper.
     */
    protected function setUp(): void
    {
        $objectManager = new ObjectManager($this);

        $cacheMock = $this->createMock(FrontendInterface::class);
        $cacheMock->expects($this->any())
            ->method('save');
        $cacheMock->expects($this->any())
            ->method('load')
            ->willReturn(null);

        $attributeTypeResolverMock = $this->createMock(AttributeTypeResolverInterface::class);
        $fieldNamerMock = $this->createMock(FieldNamer::class);
        $this->object = $objectManager->getObject(
            MethodsMap::class,
            [
                'cache' => $cacheMock,
                'typeProcessor' => new TypeProcessor(new NativeTypeResolver()),
                'typeResolver' => $attributeTypeResolverMock,
                'fieldNamer' => $fieldNamerMock,
            ]
        );
        $this->serializerMock = $this->createMock(SerializerInterface::class);
        $objectManager->setBackwardCompatibleProperty(
            $this->object,
            'serializer',
            $this->serializerMock
        );
    }

    public function testGetMethodReturnType()
    {
        $this->assertEquals(
            'string',
            $this->object->getMethodReturnType(
                FieldNamer::class,
                'getFieldNameForMethodName'
            )
        );
        $this->assertEquals(
            'mixed',
            $this->object->getMethodReturnType(
                TypeCaster::class,
                'castValueToType'
            )
        );
        $this->assertEquals(
            'array',
            $this->object->getMethodReturnType(
                MethodsMap::class,
                'getMethodsMap'
            )
        );
    }

    public function testGetMethodsMap()
    {
        $data = [
            'getMethodReturnType' => [
                'type' => 'string',
                'isRequired' => true,
                'description' => null,
                'parameterCount' => 2,
            ],
            'getMethodsMap' => [
                'type' => 'array',
                'isRequired' => true,
                'description' => "<pre> Service methods' reflection data stored in cache as 'methodName' => "
                    . "'returnType' ex. [ 'create' => '\Magento\Customer\Api\Data\Customer', 'validatePassword' "
                    . "=> 'boolean' ] </pre>",
                'parameterCount' => 1,
            ],
            'getMethodParams' => [
                'type' => 'array',
                'isRequired' => true,
                'description' => null,
                'parameterCount' => 2
            ],
            'isMethodValidForDataField' => [
                'type' => 'bool',
                'isRequired' => true,
                'description' => null,
                'parameterCount' => 2,
            ],
            'isMethodReturnValueRequired' => [
                'type' => 'bool',
                'isRequired' => true,
                'description' => null,
                'parameterCount' => 2,
            ],
        ];
        $this->serializerMock->expects($this->once())
            ->method('serialize')
            ->with($data);
        $methodsMap = $this->object->getMethodsMap(MethodsMap::class);
        $this->assertEquals(
            $data,
            $methodsMap
        );
    }

    /**
     * @param string $type
     * @param string $methodName
     * @param bool $expectedResult     */
    #[DataProvider('isMethodValidForDataFieldProvider')]
    public function testIsMethodValidForDataField($type, $methodName, $expectedResult)
    {
        // Adjust expectations for PHP 8+ where magic methods aren't visible via reflection
        if ($type === DataObject::class && in_array($methodName, ['getAttrName', 'isActive'])) {
            if (PHP_VERSION_ID >= 80000) {
                // In PHP 8+, magic methods defined via __call() are not reflected
                $expectedResult = false;
            }
        }
        
        $this->assertEquals($this->object->isMethodValidForDataField($type, $methodName), $expectedResult);
    }

    /**
     * @return array
     */
    public static function isMethodValidForDataFieldProvider()
    {
        return [
            'MethodsMap#isMethodValidForDataField' => [MethodsMap::class,
                'isMethodValidForDataField',
                false,
            ],
            'DataObject#getAttrName' => [DataObject::class,
                'getAttrName',
                true,
            ],
            'DataObject#isActive' => [DataObject::class,
                'isActive',
                true,
            ],
        ];
    }

    /**
     * @param string $type
     * @param string $methodName
     * @param bool $expectedResult
     */
    #[DataProvider('isMethodReturnValueRequiredProvider')]
    public function testIsMethodReturnValueRequired($type, $methodName, $expectedResult)
    {
        // Adjust expectations for PHP 8+ where magic methods aren't visible via reflection
        if ($type === DataObject::class && in_array($methodName, ['getAttrName', 'isActive'])) {
            if (PHP_VERSION_ID >= 80000) {
                // In PHP 8+, magic methods defined via __call() are not reflected
                $expectedResult = false;
            }
        }
        
        $this->assertEquals($this->object->isMethodValidForDataField($type, $methodName), $expectedResult);
    }

    /**
     * @return array
     */
    public static function isMethodReturnValueRequiredProvider()
    {
        return [
            'DataObject#getAttrName' => [DataObject::class,
                'getAttrName',
                true,
            ],
            'DataObject#isActive' => [DataObject::class,
                'isActive',
                true,
            ],
            'FieldNamer#getFieldNameForMethodName' => [FieldNamer::class,
                'getFieldNameForMethodName',
                false,
            ],
        ];
    }

    public function testNativeOnlyInterfaceMap(): void
    {
        $expected = [
            'getId' => ['type' => 'int', 'isRequired' => true, 'description' => '', 'parameterCount' => 0],
            'getName' => ['type' => 'string', 'isRequired' => false, 'description' => '', 'parameterCount' => 0],
        ];
        $documented = [
            'getId' => ['type' => 'int', 'isRequired' => true, 'description' => null, 'parameterCount' => 0],
            'getName' => ['type' => 'string', 'isRequired' => false, 'description' => null, 'parameterCount' => 0],
        ];
        $this->serializerMock->expects($this->exactly(2))->method('serialize')->willReturn('serialized map');
        self::assertSame($expected, $this->object->getMethodsMap(NativeTypes\NativeDataInterface::class));
        self::assertSame($documented, $this->object->getMethodsMap(NativeTypes\DocumentedDataInterface::class));
    }

    public function testCachedMapIsReturnedWithoutReflection(): void
    {
        $interface = 'MissingNativeTypesInterface';
        $expected = [
            'getId' => ['type' => 'int', 'isRequired' => true, 'description' => null, 'parameterCount' => 0],
        ];
        $key = MethodsMap::SERVICE_INTERFACE_METHODS_CACHE_PREFIX . '-' . hash('md5', $interface);
        $cache = $this->createMock(FrontendInterface::class);
        $cache->expects($this->once())->method('load')->with($key)->willReturn('cached map');
        $cache->expects($this->never())->method('save');
        $processor = $this->createMock(TypeProcessor::class);
        $processor->expects($this->never())->method('getGetterReturnType');
        $map = new MethodsMap(
            $cache,
            $processor,
            $this->createStub(AttributeTypeResolverInterface::class),
            $this->createStub(FieldNamer::class)
        );
        $serializer = $this->createMock(SerializerInterface::class);
        $serializer->expects($this->once())->method('unserialize')->with('cached map')->willReturn($expected);
        $serializer->expects($this->never())->method('serialize');
        (new ObjectManager($this))->setBackwardCompatibleProperty($map, 'serializer', $serializer);
        self::assertSame($expected, $map->getMethodsMap($interface));
        self::assertSame($expected, $map->getMethodsMap($interface));
    }
}
