<?php
/**
 * Copyright 2018 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\GraphQlSchemaStitching;

use GraphQL\Language\AST\DocumentNode;
use GraphQL\Language\AST\EnumTypeDefinitionNode;
use GraphQL\Language\AST\InputObjectTypeDefinitionNode;
use GraphQL\Language\AST\TypeDefinitionNode;
use GraphQL\Language\Parser;
use GraphQL\Type\Definition\Type;
use GraphQL\Utils\BuildSchema;
use Magento\Framework\Config\FileResolverInterface;
use Magento\Framework\Config\ReaderInterface;
use Magento\Framework\GraphQl\Type\TypeManagement;
use Magento\Framework\GraphQlSchemaStitching\GraphQlReader\Reader\InterfaceType;
use Magento\Framework\GraphQlSchemaStitching\GraphQlReader\TypeMetaReaderInterface as TypeReaderComposite;

/**
 * Reads *.graphqls files from modules and combines the results as array to be used with a library to configure objects
 */
class GraphQlReader implements ReaderInterface
{
    public const GRAPHQL_PLACEHOLDER_FIELD_NAME = 'placeholder_graphql_field';

    public const GRAPHQL_SCHEMA_FILE = 'schema.graphqls';

    /** @deprecated */
    public const GRAPHQL_INTERFACE = 'graphql_interface';

    /**
     * @var FileResolverInterface
     */
    private $fileResolver;

    /**
     * @var TypeReaderComposite
     */
    private $typeReader;

    /**
     * @var string
     */
    private $fileName;

    /**
     * @var string
     */
    private $defaultScope;

    /**
     * @param FileResolverInterface $fileResolver
     * @param TypeReaderComposite $typeReader
     * @param string $fileName
     * @param string $defaultScope
     */
    public function __construct(
        FileResolverInterface $fileResolver,
        TypeReaderComposite $typeReader,
        $fileName = self::GRAPHQL_SCHEMA_FILE,
        $defaultScope = 'global'
    ) {
        $this->fileResolver = $fileResolver;
        $this->typeReader = $typeReader;
        $this->defaultScope = $defaultScope;
        $this->fileName = $fileName;
        $typeManagement = new TypeManagement();
        $typeManagement->overrideStandardGraphQLTypes();
    }

    /**
     * @inheritdoc
     * @SuppressWarnings(PHPMD.CyclomaticComplexity)
     * @param string|null $scope
     * @return array
     */
    public function read($scope = null): array
    {
        $results = [];
        $scope = $scope ?: $this->defaultScope;
        $schemaFiles = $this->fileResolver->get($this->fileName, $scope);
        if (!count($schemaFiles)) {
            return $results;
        }

        /**
         * Gather as many schema together to be parsed in one go for performance
         * Collect any duplicate types in an array to retry after the initial large parse
         *
         * Compatible with @see GraphQlReader::parseTypes
         */
        $typeParts = [];
        foreach ($schemaFiles as $partialSchemaContent) {
            foreach ($this->parseTypesWithUnionHandling($partialSchemaContent) as $typeName => $typeContent) {
                $typeParts[$typeName][] = $typeContent;
            }
        }

        $results = $this->readTypes($this->sortTypeParts($typeParts));
        $results = $this->copyInterfaceFieldsToConcreteTypes($results);
        return $results;
    }

    /**
     * Put first declarations before repeated ones
     *
     * @param array $typeParts
     * @return string[]
     */
    private function sortTypeParts(array $typeParts): array
    {
        $result = [];
        for ($position = 0; $typeParts; $position++) {
            foreach ($typeParts as $typeName => $parts) {
                if (isset($parts[$position])) {
                    $result[] = $parts[$position];
                } else {
                    unset($typeParts[$typeName]);
                }
            }
        }

        return $result;
    }

    /**
     * Read types and merge repeated ones
     *
     * @param string[] $typeContents
     * @return array
     * @throws \LogicException
     */
    private function readTypes(array $typeContents): array
    {
        $document = Parser::parse(
            $this->addPlaceHolderInSchema(implode("\n", $typeContents)),
            ['noLocation' => true]
        );
        $repeatedTypes = $this->separateRepeatedTypes($document);
        $schema = BuildSchema::build($document, null, ['assumeValid'=> true, 'assumeValidSDL' => true]);
        $partNames = array_merge([], ...array_values($repeatedTypes));

        $results = [];
        foreach ($schema->getTypeMap() as $typeName => $typeMeta) {
            // Skip built-in types
            if (isset($partNames[$typeName]) || in_array($typeMeta, Type::builtInTypes())) {
                continue;
            }
            foreach (array_keys($repeatedTypes[$typeName] ?? [$typeName => true]) as $partName) {
                $partMeta = $schema->getType($partName);
                $partMeta->name = $typeName;
                $type = $this->typeReader->read($partMeta);
                if (empty($type)) {
                    throw new \LogicException("'{$typeName}' cannot be processed.");
                }
                $results = array_replace_recursive(
                    $results,
                    $this->removePlaceholderFromResults([$typeName => $type])
                );
            }
        }

        return $results;
    }

    /**
     * Rename declarations of repeated types
     *
     * @param DocumentNode $document
     * @return array
     */
    private function separateRepeatedTypes(DocumentNode $document): array
    {
        $definitions = [];
        foreach ($document->definitions as $definition) {
            if ($definition instanceof TypeDefinitionNode) {
                $definitions[$definition->getName()->value][] = $definition;
            }
        }

        $result = [];
        foreach ($definitions as $typeName => $parts) {
            if (count($parts) === 1) {
                continue;
            }
            // Other types refer to this one
            $mainType = $parts[0];
            $parts[0] = clone $mainType;
            $parts[0]->name = clone $mainType->name;
            $document->definitions[] = $parts[0];
            foreach ($parts as $position => $part) {
                if ($position > 0) {
                    $this->addValues($mainType, $part);
                }
                $part->name->value = $typeName . '#' . $position;
                $result[$typeName][$part->name->value] = true;
            }
        }

        return $result;
    }

    /**
     * Add values needed to read argument defaults
     *
     * @param TypeDefinitionNode $type
     * @param TypeDefinitionNode $part
     * @return void
     */
    private function addValues(TypeDefinitionNode $type, TypeDefinitionNode $part): void
    {
        if ($type instanceof EnumTypeDefinitionNode && $part instanceof EnumTypeDefinitionNode) {
            $type->values = $type->values->merge($part->values);
        } elseif ($type instanceof InputObjectTypeDefinitionNode && $part instanceof InputObjectTypeDefinitionNode) {
            $type->fields = $type->fields->merge($part->fields);
        }
    }

    /**
     * Extract types as string from a larger string that represents the graphql schema using regular expressions
     *
     * The regex in parseTypes does not have the ability to split out the union data from the type below it for example
     *
     *  > union X = Y | Z
     *  >
     *  > type foo {}
     *
     * This would produce only type key from parseTypes, X, which would contain also the type foo entry.
     *
     * This wrapper does some post processing as a workaround to split out the union data from the type data below it
     * which would give us two entries, X and foo
     *
     * @param string $graphQlSchemaContent
     * @return string[] [$typeName => $typeDeclaration, ...]
     */
    private function parseTypesWithUnionHandling(string $graphQlSchemaContent): array
    {
        $types = $this->parseTypes($graphQlSchemaContent);

        /*
         * A union schema contains also the data from the schema below it
         *
         * If there are two newlines in this union schema then it has data below its definition, meaning it contains
         * type information not relevant to its actual type
         */
        $unionTypes = array_filter(
            $types,
            function ($t) {
                return (strpos((string)$t, 'union ') !== false) && (strpos((string)$t, PHP_EOL . PHP_EOL) !== false);
            }
        );

        foreach ($unionTypes as $type => $schema) {
            $splitSchema = explode(PHP_EOL . PHP_EOL, (string)$schema);
            // Get the type data at the bottom, this will be the additional type data not related to the union
            $additionalTypeSchema = end($splitSchema);
            // Parse the additional type from the bottom so we can have its type key => schema pair
            $additionalTypeData = $this->parseTypes($additionalTypeSchema);
            // Fix the union type schema so it does not contain the definition below it
            $types[$type] = str_replace($additionalTypeSchema, '', $schema);
            // Append the additional data to types array
            $additionalTypeKey = array_key_first($additionalTypeData);
            $types[$additionalTypeKey] = $additionalTypeData[$additionalTypeKey];
        }

        return $types;
    }

    /**
     * Extract types as string from a larger string that represents the graphql schema using regular expressions
     *
     * @param string $graphQlSchemaContent
     * @return string[] [$typeName => $typeDeclaration, ...]
     */
    private function parseTypes(string $graphQlSchemaContent): array
    {
        $typeKindsPattern = '(type|interface|union|enum|input|scalar)';
        $typeNamePattern = '([_A-Za-z][_0-9A-Za-z]+)';
        $typeDefinitionPattern = '([^\{\}]*)(\{[^\}]*\})';
        $spacePattern = '[\s\t\n\r]+';

        preg_match_all(
            "/{$typeKindsPattern}{$spacePattern}{$typeNamePattern}{$spacePattern}{$typeDefinitionPattern}/i",
            $graphQlSchemaContent,
            $matches
        );

        foreach ($matches[0] as $matchKey => $matchValue) {
            $matches[0][$matchKey] = $this->convertInterfacesToAnnotations($matchValue);
        }

        /**
         * $matches[0] is an indexed array with the whole type definitions
         * $matches[2] is an indexed array with type names
         */
        return array_combine($matches[2], $matches[0]);
    }

    /**
     * Copy interface fields to concrete types
     *
     * @param array $source
     * @return array
     */
    private function copyInterfaceFieldsToConcreteTypes(array $source): array
    {
        foreach ($source as $interface) {
            if (($interface['type'] ?? '') === InterfaceType::GRAPHQL_INTERFACE) {
                foreach ($source as $typeName => $type) {
                    if (isset($type['implements'])
                        && isset($type['implements'][$interface['name']])
                        && isset($type['implements'][$interface['name']]['copyFields'])
                        && $type['implements'][$interface['name']]['copyFields'] === true
                    ) {
                        $source[$typeName]['fields'] = isset($type['fields'])
                            ? array_replace($interface['fields'], $type['fields']) : $interface['fields'];
                    }
                }
            }
        }

        return $source;
    }

    /**
     * Find the implements statement and convert them to annotation to enable copy fields feature
     *
     * @param string $graphQlSchemaContent
     * @return string
     */
    private function convertInterfacesToAnnotations(string $graphQlSchemaContent): string
    {
        $implementsKindsPattern = 'implements';
        $typeNamePattern = '([_A-Za-z][_0-9A-Za-z]+)';
        $spacePattern = '([\s\t\n\r]+)';
        $spacePatternNotMandatory = '[\s\t\n\r]*';
        preg_match_all(
            "/{$spacePattern}{$implementsKindsPattern}{$spacePattern}{$typeNamePattern}"
            . "(,{$spacePatternNotMandatory}|({$spacePatternNotMandatory}&{$spacePatternNotMandatory})?"
            . "$typeNamePattern)*/im",
            $graphQlSchemaContent,
            $allMatchesForImplements
        );

        foreach (array_unique($allMatchesForImplements[0]) as $implementsString) {
            $implementsStatementString = preg_replace(
                "/{$spacePattern}{$implementsKindsPattern}{$spacePattern}/m",
                '',
                $implementsString
            );
            preg_match_all(
                "/{$typeNamePattern}+/im",
                $implementsStatementString,
                $implementationsMatches
            );

            $annotationString = ' @implements(interfaces: [';
            foreach ($implementationsMatches[0] as $interfaceName) {
                $annotationString.= "\"{$interfaceName}\", ";
            }
            $annotationString = rtrim($annotationString, ', ');
            $annotationString .= ']) ';
            $graphQlSchemaContent = str_replace($implementsString, $annotationString, $graphQlSchemaContent);
        }

        return $graphQlSchemaContent;
    }

    /**
     * Add a placeholder field into the schema to allow parser to not throw error on empty types
     * This method is paired with @see self::removePlaceholderFromResults()
     * This is needed so that the placeholder doens't end up in the actual schema
     *
     * @param string $graphQlSchemaContent
     * @return string
     */
    private function addPlaceHolderInSchema(string $graphQlSchemaContent): string
    {
        $placeholderField = self::GRAPHQL_PLACEHOLDER_FIELD_NAME;
        $typesKindsPattern = '(type|interface|input|union|scalar)';
        $enumKindsPattern = '(enum)';
        $typeNamePattern = '([_A-Za-z][_0-9A-Za-z]+)';
        $typeDefinitionPattern = '([^\{\}]*)(\{[\s\t\n\r^\}]*\})';
        $spacePattern = '([\s\t\n\r]+)';

        //add placeholder in empty types
        $graphQlSchemaContent = preg_replace(
            "/{$typesKindsPattern}{$spacePattern}{$typeNamePattern}{$spacePattern}{$typeDefinitionPattern}/im",
            "\$1\$2\$3\$4\$5{\n{$placeholderField}: String\n}",
            $graphQlSchemaContent
        );

        //add placeholder in empty enums
        $graphQlSchemaContent = preg_replace(
            "/{$enumKindsPattern}{$spacePattern}{$typeNamePattern}{$spacePattern}{$typeDefinitionPattern}/im",
            "\$1\$2\$3\$4\$5{\n{$placeholderField}\n}",
            $graphQlSchemaContent
        );
        return $graphQlSchemaContent;
    }

    /**
     * Remove parsed placeholders as these should not be present in final result
     *
     * @param array $partialResults
     * @return array
     */
    private function removePlaceholderFromResults(array $partialResults): array
    {
        $placeholderField = self::GRAPHQL_PLACEHOLDER_FIELD_NAME;
        //remove parsed placeholders
        foreach ($partialResults as $typeKeyName => $partialResultTypeArray) {
            if (isset($partialResultTypeArray['fields'][$placeholderField])) {
                //unset placeholder for fields
                unset($partialResults[$typeKeyName]['fields'][$placeholderField]);
            } elseif (isset($partialResultTypeArray['items'][$placeholderField])) {
                //unset placeholder for enums
                unset($partialResults[$typeKeyName]['items'][$placeholderField]);
            }
        }
        return $partialResults;
    }
}
