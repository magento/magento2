<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Config\Test\Unit\Dom;

use Magento\Framework\Config\Dom\NodeIndex;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * @see NodeIndex
 */
class NodeIndexTest extends TestCase
{
    private const XML = <<<XML
<root>
    <item id="one" n="1"/>
    <item id="two" n="2"><sub name="a" type="x"/><sub name="a" type="y"/></item>
    <item id="same" n="3"/>
    <item id="same" n="4"/>
    <item n="5"/>
    <single n="6"><sub name="b" n="7"/></single>
</root>
XML;

    #[DataProvider('findDataProvider')]
    public function testFind(string $path, ?array $expected): void
    {
        $index = new NodeIndex($this->createDom(self::XML), null);

        $this->assertSame($expected, $this->getNumbers($index->find($path)));
    }

    public static function findDataProvider(): array
    {
        return [
            'by attribute' => ["/root/item[@id='one']", ['1']],
            'by name' => ['/root/single', ['6']],
            'several matches' => ["/root/item[@id='same']", ['3', '4']],
            'no matches' => ["/root/item[@id='none']", []],
            'missing name' => ['/root/none', []],
            'nested' => ["/root/single/sub[@name='b']", ['7']],
            'parent is not found' => ["/root/item[@id='none']/sub", null],
            'parent is not unique' => ["/root/item[@id='same']/sub", null],
            'unsupported expression' => ['/root/item[1]', null],
            'prefix without namespace' => ['/x:root', null],
        ];
    }

    public function testFindBySeveralAttributes(): void
    {
        $index = new NodeIndex($this->createDom(self::XML), null);

        $nodes = $index->find("/root/item[@id='two']/sub[@name='a' and @type='y']");

        $this->assertCount(1, $nodes);
        $this->assertSame('y', $nodes[0]->getAttribute('type'));
    }

    public function testFindWithNamespace(): void
    {
        $dom = $this->createDom(
            '<root xmlns="urn:a" xmlns:b="urn:b"><item id="one" n="1"/><b:item id="one" n="2"/></root>'
        );
        $index = new NodeIndex($dom, 'urn:a');

        $this->assertSame(['1'], $this->getNumbers($index->find("/x:root/x:item[@id='one']")));
        $this->assertNull($index->find('/root'));
    }

    public function testAdd(): void
    {
        $dom = $this->createDom(self::XML);
        $index = new NodeIndex($dom, null);
        $this->assertSame([], $index->find("/root/item[@id='new']"));

        $node = $dom->createElement('item');
        $node->setAttribute('id', 'new');
        $node->setAttribute('n', '8');
        $dom->documentElement->appendChild($node);
        $index->add($dom->documentElement, $node);

        $this->assertSame(['8'], $this->getNumbers($index->find("/root/item[@id='new']")));
        $this->assertSame(['1', '2', '3', '4', '5', '8'], $this->getNumbers($index->find('/root/item')));
    }

    public function testReplace(): void
    {
        $dom = $this->createDom(self::XML);
        $index = new NodeIndex($dom, null);
        $old = $index->find('/root/single')[0];
        $this->assertSame(['7'], $this->getNumbers($index->find("/root/single/sub[@name='b']")));

        $new = $dom->createElement('single');
        $new->setAttribute('n', '9');
        $dom->documentElement->replaceChild($new, $old);
        $index->replace($dom->documentElement);

        $this->assertSame([], $index->find("/root/single/sub[@name='b']"));
        $this->assertSame(['9'], $this->getNumbers($index->find('/root/single')));
    }

    public function testFindByChangedAttribute(): void
    {
        $index = new NodeIndex($this->createDom(self::XML), null);
        $this->assertSame([], $index->find("/root/single[@id='changed']"));

        $index->find('/root/single')[0]->setAttribute('id', 'changed');

        $this->assertSame(['6'], $this->getNumbers($index->find("/root/single[@id='changed']")));
    }

    private function createDom(string $xml): \DOMDocument
    {
        $dom = new \DOMDocument();
        $dom->loadXML($xml);

        return $dom;
    }

    private function getNumbers(?array $nodes): ?array
    {
        return $nodes === null
            ? null
            : array_map(static fn (\DOMElement $node): string => $node->getAttribute('n'), $nodes);
    }
}
