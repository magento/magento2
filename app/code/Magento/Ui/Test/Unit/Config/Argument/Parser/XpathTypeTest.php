<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Ui\Test\Unit\Config\Argument\Parser;

use Magento\Ui\Config\Argument\Parser\XpathType;
use PHPUnit\Framework\TestCase;

/**
 * @see XpathType
 */
class XpathTypeTest extends TestCase
{
    public function testParseNodesOfDifferentDocuments(): void
    {
        $parser = new XpathType();
        $first = $this->createNode('<settings><label>First</label><title>Title</title></settings>');
        $second = $this->createNode('<settings><label>Second</label></settings>');

        $this->assertSame('First', $parser->parse(['type' => 'string', 'value' => 'label'], $first)['value']);
        $this->assertSame('Title', $parser->parse(['type' => 'string', 'value' => 'title'], $first)['value']);
        $this->assertSame('Second', $parser->parse(['type' => 'string', 'value' => 'label'], $second)['value']);
        $this->assertNull($parser->parse(['type' => 'string', 'value' => 'title'], $second));
        $this->assertSame('First', $parser->parse(['type' => 'string', 'value' => 'label'], $first)['value']);
    }

    private function createNode(string $xml): \DOMElement
    {
        $dom = new \DOMDocument();
        $dom->loadXML($xml);

        return $dom->documentElement;
    }
}
