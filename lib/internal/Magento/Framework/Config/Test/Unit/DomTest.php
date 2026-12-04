<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Config\Test\Unit;

use Magento\Framework\Config\Dom;
use Magento\Framework\Config\ValidationStateInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Test for \Magento\Framework\Config\Dom class.
 */
class DomTest extends TestCase
{
    /**
     * @var ValidationStateInterface|MockObject
     */
    protected $validationStateMock;

    protected function setUp(): void
    {
        $this->validationStateMock = $this->createMock(
            ValidationStateInterface::class
        );
        $this->validationStateMock->method('isValidationRequired')
            ->willReturn(true);
    }

    /**
     * @param string $xmlFile
     * @param string $newXmlFile
     * @param array $ids
     * @param string|null $typeAttributeName
     * @param string $expectedXmlFile     */
    #[DataProvider('mergeDataProvider')]
    public function testMerge($xmlFile, $newXmlFile, $ids, $typeAttributeName, $expectedXmlFile)
    {
        $xml = file_get_contents(__DIR__ . "/_files/dom/{$xmlFile}");
        $newXml = file_get_contents(__DIR__ . "/_files/dom/{$newXmlFile}");
        $config = new Dom($xml, $this->validationStateMock, $ids, $typeAttributeName);
        $config->merge($newXml);
        $this->assertXmlStringEqualsXmlFile(__DIR__ . "/_files/dom/{$expectedXmlFile}", $config->getDom()->saveXML());
    }

    /**
     * @return array
     */
    public static function mergeDataProvider()
    {
        // note differences of XML declaration in fixture files: sometimes encoding is specified, sometimes isn't
        return [
            [
                'ids.xml',
                'ids_new.xml',
                [
                    '/root/node/subnode' => 'id',
                    '/root/other_node' => 'id',
                    '/root/other_node/child' => 'identifier',
                ],
                null,
                'ids_merged.xml',
            ],
            ['no_ids.xml', 'no_ids_new.xml', [], null, 'no_ids_merged.xml'],
            ['ambiguous_one.xml', 'ambiguous_new_two.xml', [], null, 'ambiguous_merged.xml'],
            ['namespaced.xml', 'namespaced_new.xml', ['/root/node' => 'id'], null, 'namespaced_merged.xml'],
            ['override_node.xml', 'override_node_new.xml', [], null, 'override_node_merged.xml'],
            ['override_node_new.xml', 'override_node.xml', [], null, 'override_node_merged.xml'],
            ['text_node.xml', 'text_node_new.xml', [], null, 'text_node_merged.xml'],
            'text node replaced with cdata' => [
                'text_node_cdata.xml',
                'text_node_cdata_new.xml',
                [],
                null,
                'text_node_cdata_merged.xml'
            ],
            'cdata' => ['cdata.xml', 'cdata_new.xml', [], null, 'cdata_merged.xml'],
            'cdata with html' => ['cdata_html.xml', 'cdata_html_new.xml', [], null, 'cdata_html_merged.xml'],
            'cdata replaced with text node' => [
                'cdata_text.xml',
                'cdata_text_new.xml',
                [],
                null,
                'cdata_text_merged.xml'
            ],
            'big cdata' => ['big_cdata.xml', 'big_cdata_new.xml', [], null, 'big_cdata_merged.xml'],
            'big cdata with attribute' => [
                'big_cdata_attribute.xml',
                'big_cdata_attribute_new.xml',
                [],
                null,
                'big_cdata_attribute_merged.xml'
            ],
            'big cdata replaced with text' => [
                'big_cdata_text.xml',
                'big_cdata_text_new.xml',
                [],
                null,
                'big_cdata_text_merged.xml'
            ],
            [
                'recursive.xml',
                'recursive_new.xml',
                ['/root/(node|another_node)(/param)?' => 'name', '/root/node/param(/complex/item)+' => 'key'],
                null,
                'recursive_merged.xml',
            ],
            [
                'recursive_deep.xml',
                'recursive_deep_new.xml',
                ['/root(/node)+' => 'name'],
                null,
                'recursive_deep_merged.xml',
            ],
            [
                'types.xml',
                'types_new.xml',
                ['/root/item' => 'id', '/root/item/subitem' => 'id'],
                'xsi:type',
                'types_merged.xml',
            ],
            [
                'attributes.xml',
                'attributes_new.xml',
                ['/root/item' => 'id', '/root/item/subitem' => 'id'],
                'xsi:type',
                'attributes_merged.xml',
            ],
            'numeric zero id attribute value preserves existing nodes (issue #36861)' => [
                'numeric_id_zero.xml',
                'numeric_id_zero_new.xml',
                ['/root/item' => 'name'],
                null,
                'numeric_id_zero_merged.xml',
            ],
        ];
    }

    public function testMergeAfterReloadingDocument(): void
    {
        $config = new Dom('<root><old/></root>', $this->validationStateMock);
        $config->merge('<root><old>first</old></root>');
        $config->getDom()->loadXML('<root><current/></root>');

        $config->merge('<root><current>second</current></root>');

        self::assertSame(
            '<root><current>second</current></root>',
            $config->getDom()->saveXML($config->getDom()->documentElement)
        );
    }

    public function testMergeAfterChangingRootNamespace(): void
    {
        $xml = '<root xmlns="urn:one"><node>old</node></root>';
        $config = new class ($xml, $this->validationStateMock) extends Dom {
            /**
             * Replace the root element in place and follow its namespace.
             *
             * @param \DOMElement $root
             * @return void
             */
            public function replaceRoot(\DOMElement $root): void
            {
                $this->dom->replaceChild($root, $this->dom->documentElement);
                $this->rootNamespace = $root->namespaceURI;
            }
        };
        $config->merge('<root xmlns="urn:one"><node>first</node></root>');
        $root = $config->getDom()->createElementNS('urn:two', 'root');
        $root->appendChild($config->getDom()->createElementNS('urn:two', 'node', 'current'));
        $config->replaceRoot($root);

        $config->merge('<root xmlns="urn:two"><node>second</node></root>');

        self::assertSame(
            '<root xmlns="urn:two"><node>second</node></root>',
            $config->getDom()->saveXML($config->getDom()->documentElement)
        );
    }

    public function testMergeException()
    {
        $this->expectException('Magento\Framework\Exception\LocalizedException');
        $this->expectExceptionMessage('More than one node matching the query: /root/node/subnode');
        $xml = file_get_contents(__DIR__ . "/_files/dom/ambiguous_two.xml");
        $newXml = file_get_contents(__DIR__ . "/_files/dom/ambiguous_new_one.xml");
        $config = new Dom($xml, $this->validationStateMock);
        $config->merge($newXml);
    }

    /**
     * @param string $xml
     * @param array $expectedErrors     */
    #[DataProvider('validateDataProvider')]
    public function testValidate($xml, array $expectedErrors)
    {
        $actualErrors = [];

        $dom = new Dom($xml, $this->validationStateMock, [], null, null);
        $actualResult = $dom->validate(__DIR__ . '/_files/sample.xsd', $actualErrors);
        $this->assertEquals(empty($expectedErrors), $actualResult);
        $this->assertEquals($expectedErrors, $actualErrors);
    }

    /**
     * @return array
     */
    public static function validateDataProvider()
    {
        return [
            'valid' => ['<root><node id="id1"/><node id="id2"/></root>', []],
            'invalid' => [
                '<root><node id="id1"/><unknown_node/></root>',
                [
                    "Element 'unknown_node': This element is not expected. Expected is ( node ).\nLine: 1\n" .
                    "The xml was: \n0:<?xml version=\"1.0\"?>\n1:<root><node id=\"id1\"/><unknown_node/></root>\n2:\n"
                ],
            ],
        ];
    }

    public function testValidateCustomErrorFormat()
    {
        $xml = '<root><unknown_node/></root>';
        $errorFormat = 'Error: `%message%`';
        $expectedErrors = [
            "Error: `Element 'unknown_node': This element is not expected. Expected is ( node ).`The xml was: \n" .
            "0:<?xml version=\"1.0\"?>\n1:<root><unknown_node/></root>\n2:\n",
        ];
        $dom = new Dom($xml, $this->validationStateMock, [], null, null, $errorFormat);
        $actualResult = $dom->validate(__DIR__ . '/_files/sample.xsd', $actualErrors);
        $this->assertFalse($actualResult);
        $this->assertEquals($expectedErrors, $actualErrors);
    }

    public function testValidateCustomErrorFormatInvalid()
    {
        $this->expectException('InvalidArgumentException');
        $this->expectExceptionMessage('Error format \'%message%,%unknown%\' contains unsupported placeholders');
        $xml = '<root><unknown_node/></root>';
        $errorFormat = '%message%,%unknown%';
        $dom = new Dom($xml, $this->validationStateMock, [], null, null, $errorFormat);
        $dom->validate(__DIR__ . '/_files/sample.xsd');
    }

    public function testValidateUnknownError()
    {
        $xml = '<root><node id="id1"/><node id="id2"/></root>';
        $schemaFile = __DIR__ . '/_files/sample.xsd';
        $dom = new Dom($xml, $this->validationStateMock);
        $domMock = $this->createPartialMock(\DOMDocument::class, ['schemaValidate']);
        $domMock->expects($this->once())
            ->method('schemaValidate')
            ->with($schemaFile)
            ->willReturn(false);
        $this->assertEquals(
            ["Unknown validation error"],
            $dom->validateDomDocument($domMock, $schemaFile)
        );
    }

    public function testValidateDomDocumentThrowsException()
    {
        $this->expectException('Magento\Framework\Config\Dom\ValidationSchemaException');
        $xml = '<root><node id="id1"/><node id="id2"/></root>';
        $schemaFile = __DIR__ . '/_files/sample.xsd';
        $dom = new Dom($xml, $this->validationStateMock);
        $domMock = $this->createPartialMock(\DOMDocument::class, ['schemaValidate']);
        $domMock->expects($this->once())
            ->method('schemaValidate')
            ->with($schemaFile)
            ->willThrowException(new \Exception());
        $dom->validateDomDocument($domMock, $schemaFile);
    }
}
