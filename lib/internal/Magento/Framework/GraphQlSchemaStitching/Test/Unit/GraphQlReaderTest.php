<?php
/**
 * Copyright 2027 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\GraphQlSchemaStitching\Test\Unit;

use GraphQL\Error\Error;
use Magento\Framework\Config\FileResolverInterface;
use Magento\Framework\GraphQlSchemaStitching\GraphQlReader;
use Magento\Framework\GraphQlSchemaStitching\GraphQlReader\MetaReader\CacheAnnotationReader;
use Magento\Framework\GraphQlSchemaStitching\GraphQlReader\MetaReader\DeprecatedAnnotationReader;
use Magento\Framework\GraphQlSchemaStitching\GraphQlReader\MetaReader\DocReader;
use Magento\Framework\GraphQlSchemaStitching\GraphQlReader\MetaReader\FieldMetaReader;
use Magento\Framework\GraphQlSchemaStitching\GraphQlReader\MetaReader\ImplementsReader;
use Magento\Framework\GraphQlSchemaStitching\GraphQlReader\MetaReader\TypeMetaWrapperReader;
use Magento\Framework\GraphQlSchemaStitching\GraphQlReader\Reader\EnumType;
use Magento\Framework\GraphQlSchemaStitching\GraphQlReader\Reader\InputObjectType;
use Magento\Framework\GraphQlSchemaStitching\GraphQlReader\Reader\InterfaceType;
use Magento\Framework\GraphQlSchemaStitching\GraphQlReader\Reader\ObjectType;
use Magento\Framework\GraphQlSchemaStitching\GraphQlReader\Reader\ScalarType;
use Magento\Framework\GraphQlSchemaStitching\GraphQlReader\Reader\UnionType;
use Magento\Framework\GraphQlSchemaStitching\GraphQlReader\TypeReaderComposite;
use PHPUnit\Framework\TestCase;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class GraphQlReaderTest extends TestCase
{
    public function testReadWithoutFiles(): void
    {
        $this->assertSame([], $this->read([]));
    }

    public function testFieldsFromSeveralFilesAreMerged(): void
    {
        $result = $this->read([
            'type Query { first: String }',
            'type Query { second: Int }',
            'type Query { third: Boolean }',
        ]);

        $this->assertSame(['Query'], array_keys($result));
        $this->assertSame('Query', $result['Query']['name']);
        $this->assertSame(['first', 'second', 'third'], array_keys($result['Query']['fields']));
        $this->assertSame('Int', $result['Query']['fields']['second']['type']);
    }

    public function testLastDeclarationOfFieldWins(): void
    {
        $result = $this->read([
            'type Query { item: String @doc(description: "Item") @resolver(class: "First") }',
            'type Query { item: Int! @resolver(class: "Second") }',
        ]);

        $field = $result['Query']['fields']['item'];
        $this->assertSame('Int', $field['type']);
        $this->assertTrue($field['required']);
        $this->assertSame('Second', $field['resolver']);
        $this->assertSame('Item', $field['description']);
    }

    public function testRepeatedTypeIsReferencedByItsName(): void
    {
        $result = $this->read([
            'type Query { item: Item } type Item { id: Int }',
            'type Item { name: String }',
            'type Query { items: [Item] }',
        ]);

        $this->assertSame(['Query', 'Item'], array_keys($result));
        $this->assertSame('Item', $result['Query']['fields']['item']['type']);
        $this->assertSame('Item', $result['Query']['fields']['items']['itemType']);
        $this->assertSame(['id', 'name'], array_keys($result['Item']['fields']));
    }

    public function testEnumDefaultValuesWithSeveralDeclarations(): void
    {
        $result = $this->read([
            'type Query { first: Int } enum SortEnum { ASC }',
            'enum SortEnum { DESC } type Query { second(sort: SortEnum = DESC): Int }',
            'type Query { third(sort: SortEnum = ASC): Int }',
        ]);

        $fields = $result['Query']['fields'];
        $this->assertSame(['ASC', 'DESC'], array_keys($result['SortEnum']['items']));
        $this->assertSame('DESC', $fields['second']['arguments']['sort']['defaultValue']);
        $this->assertSame('ASC', $fields['third']['arguments']['sort']['defaultValue']);
    }

    public function testInputFieldsFromSeveralFilesAreMerged(): void
    {
        $result = $this->read([
            'type Query { item(input: ItemInput): Int } input ItemInput { id: Int }',
            'input ItemInput { name: String! }',
        ]);

        $this->assertSame(['id', 'name'], array_keys($result['ItemInput']['fields']));
        $this->assertTrue($result['ItemInput']['fields']['name']['required']);
    }

    public function testEmptyTypesHaveNoPlaceholder(): void
    {
        $result = $this->read([
            'type Query { item: Item status: StatusEnum } type Item { } enum StatusEnum { }',
            'type Item { id: Int }',
            'enum StatusEnum { ACTIVE }',
        ]);

        $this->assertSame(['id'], array_keys($result['Item']['fields']));
        $this->assertSame(['ACTIVE'], array_keys($result['StatusEnum']['items']));
    }

    public function testInterfaceFieldsAreCopiedToTypes(): void
    {
        $result = $this->read([
            'type Query { item: Item }'
            . ' interface ItemInterface @typeResolver(class: "Resolver") { id: Int }'
            . ' type Item implements ItemInterface { size: Int }'
            . ' type Other { code: String }',
            'interface ItemInterface { name: String }',
        ]);

        $this->assertSame(['id', 'name', 'size'], array_keys($result['Item']['fields']));
        $this->assertSame(['id', 'name'], array_keys($result['ItemInterface']['fields']));
        $this->assertSame(['code'], array_keys($result['Other']['fields']));
    }

    public function testRepeatedReadReturnsSameResult(): void
    {
        $reader = $this->createReader([
            'type Query { item(name: String = "a"): Item } type Item { id: Int }',
            'type Item { name: String }',
        ]);

        $this->assertSame($reader->read(), $reader->read());
    }

    public function testUnknownTypeIsRejected(): void
    {
        $this->expectException(Error::class);
        $this->expectExceptionMessage('Unknown type: "Missing"');

        $this->read(['type Query { first: Int }', 'type Query { second: Missing }']);
    }

    private function read(array $files): array
    {
        return $this->createReader($files)->read();
    }

    private function createReader(array $files): GraphQlReader
    {
        $fileResolver = $this->createMock(FileResolverInterface::class);
        $fileResolver->method('get')->willReturn($files);

        $docReader = new DocReader();
        $cacheReader = new CacheAnnotationReader();
        $deprecatedReader = new DeprecatedAnnotationReader();
        $typeMetaReader = new TypeMetaWrapperReader();
        $fieldReader = new FieldMetaReader($typeMetaReader, $docReader, $cacheReader, $deprecatedReader);

        return new GraphQlReader(
            $fileResolver,
            new TypeReaderComposite([
                new UnionType($fieldReader, $docReader, $cacheReader),
                new EnumType($docReader),
                new ObjectType($fieldReader, $docReader, new ImplementsReader(), $cacheReader, $deprecatedReader),
                new InputObjectType($typeMetaReader, $docReader, $cacheReader),
                new InterfaceType($fieldReader, $docReader, $cacheReader),
                new ScalarType($docReader),
            ])
        );
    }
}
