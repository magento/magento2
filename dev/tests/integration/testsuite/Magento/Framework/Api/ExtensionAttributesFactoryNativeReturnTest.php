<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Api;

use Laminas\Code\Reflection\ClassReflection;
use Magento\Framework\Reflection\TypeProcessor;
use PHPUnit\Framework\Attributes\DataProvider;

class ExtensionAttributesFactoryNativeReturnTest extends \PHPUnit\Framework\TestCase
{
    #[DataProvider('getterReturnTypeProvider')]
    public function testGetterReturnType(string $fixtureName, bool $accepted): void
    {
        $interfaceName = $this->loadFixture($fixtureName);
        $objectManager = $this->createMock(\Magento\Framework\ObjectManagerInterface::class);
        $factory = new ExtensionAttributesFactory($objectManager);

        if (!$accepted) {
            $objectManager->expects(self::never())->method('create');
            $this->expectException(\LogicException::class);
            $this->expectExceptionMessage(
                "Method 'getExtensionAttributes' must be overridden in the interfaces "
                . "which extend 'Magento\\Framework\\Api\\ExtensibleDataInterface'. "
                . "Concrete return type must be specified. Please fix :\\" . $interfaceName
            );
            $factory->create($interfaceName);
            return;
        }

        $data = ['attribute' => 'value'];
        $extension = $this->createStub(ExtensionAttributesInterface::class);
        $extensionFactory = $this->createMock(ExtensionAttributesFactory::class);
        $extensionFactory->expects(self::once())->method('create')->with($data)->willReturn($extension);
        $objectManager->expects(self::once())->method('create')
            ->with('\\Magento\\Framework\\Api\\TestFixture\\' . $fixtureName . 'ExtensionFactory')
            ->willReturn($extensionFactory);

        self::assertSame($extension, $factory->create($interfaceName, $data));
    }

    public static function getterReturnTypeProvider(): array
    {
        return [
            'native only' => ['NativeOnly', true],
            'returns in description' => ['NativeReturnsDescription', true],
            'nullable native with description' => ['NativeDescription', true],
            'wrong documented return takes precedence' => ['WrongDocReturn', false],
            'empty documented return takes precedence' => ['EmptyDocReturn', false],
            'no return type' => ['MissingReturn', false],
            'documented return' => ['DocumentedReturn', true],
            'wrong native return' => ['WrongNativeReturn', false],
            'union native return' => ['UnionNativeReturn', false],
            'undocumented child overrides documented parent' => ['NativeChild', true],
            'described child inherits documented parent return' => ['DescribedChild', false],
        ];
    }

    #[DataProvider('acceptedFixtureProvider')]
    public function testTypeProcessorResolvesAcceptedReturnType(string $fixtureName): void
    {
        $interfaceName = $this->loadFixture($fixtureName);
        $method = (new ClassReflection($interfaceName))->getMethod('getExtensionAttributes');

        self::assertSame(
            '\\Magento\\Framework\\Api\\TestFixture\\' . $fixtureName . 'ExtensionInterface',
            (new TypeProcessor())->getGetterReturnType($method)['type']
        );
    }

    public static function acceptedFixtureProvider(): array
    {
        $accepted = array_filter(
            self::getterReturnTypeProvider(),
            static fn (array $case): bool => $case[1]
        );
        return array_map(static fn (array $case): array => [$case[0]], $accepted);
    }

    private function loadFixture(string $fixtureName): string
    {
        require_once __DIR__ . '/Fixture/ExtensionAttributesFactory/DocumentedReturnInterface.php';
        require_once __DIR__ . '/Fixture/ExtensionAttributesFactory/' . $fixtureName . 'Interface.php';
        return 'Magento\\Framework\\Api\\TestFixture\\' . $fixtureName . 'Interface';
    }
}
