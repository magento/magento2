<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\GraphQl\Schema\Type\Input;

use Magento\Framework\GraphQl\Config\Element\ArgumentFactory;
use Magento\Framework\GraphQl\Schema\Type\EnumType;
use Magento\Framework\GraphQl\Schema\Type\TypeRegistry;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Default values of field arguments, given as the PHP values that the GraphQL config holds for them
 */
class InputMapperTest extends TestCase
{
    /**
     * @param string $type
     * @param mixed $configuredDefault
     * @param mixed $expectedDefault
     * @param bool $required
     */
    #[DataProvider('defaultValueDataProvider')]
    public function testArgumentDefaultValueReachesSchema(
        string $type,
        mixed $configuredDefault,
        mixed $expectedDefault,
        bool $required = false
    ): void {
        $objectManager = Bootstrap::getObjectManager();
        $typeRegistry = $this->createStub(TypeRegistry::class);
        $typeRegistry->method('get')->willReturn(
            new EnumType(['name' => 'TestStatus', 'values' => ['DRAFT' => ['value' => 'DRAFT']]])
        );
        $inputMapper = $objectManager->create(InputMapper::class, ['typeRegistry' => $typeRegistry]);
        $argument = $objectManager->get(ArgumentFactory::class)->createFromConfigData(
            ['name' => 'arg', 'type' => $type, 'defaultValue' => $configuredDefault, 'required' => $required]
        );

        $representation = $inputMapper->getRepresentation($argument);

        $this->assertArrayHasKey('defaultValue', $representation);
        $this->assertSame($expectedDefault, $representation['defaultValue']);
    }

    /**
     * @return array
     */
    public static function defaultValueDataProvider(): array
    {
        return [
            'Boolean false' => ['Boolean', false, false],
            'Boolean true' => ['Boolean', true, true],
            'Int zero' => ['Int', 0, 0],
            'Int five' => ['Int', 5, 5],
            'Non-null Int zero' => ['Int', 0, 0, true],
            'Float zero' => ['Float', 0.0, 0.0],
            'Float half' => ['Float', 0.5, 0.5],
            'String empty' => ['String', '', ''],
            'String zero' => ['String', '0', '0'],
            'String x' => ['String', 'x', 'x'],
            'ID zero' => ['ID', '0', '0'],
            'Enum value' => ['TestStatus', 'DRAFT', 'DRAFT'],
        ];
    }
}
