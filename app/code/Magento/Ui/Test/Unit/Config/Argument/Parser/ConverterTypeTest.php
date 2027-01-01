<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Ui\Test\Unit\Config\Argument\Parser;

use Magento\Ui\Config\Argument\Parser\ConverterType;
use Magento\Ui\Config\ConverterInterface;
use PHPUnit\Framework\TestCase;

/**
 * @see ConverterType
 */
class ConverterTypeTest extends TestCase
{
    public function testParseNodesOfDifferentDocuments(): void
    {
        $converter = $this->createMock(ConverterInterface::class);
        $converter->method('convert')
            ->willReturnCallback(static fn (\DOMNode $node): array => ['value' => $node->nodeValue]);
        $parser = new ConverterType($converter);
        $data = ['name' => 'label', 'value' => 'label'];

        foreach (['First', 'Second'] as $value) {
            $dom = new \DOMDocument();
            $dom->loadXML("<settings><label>$value</label></settings>");

            $this->assertSame(
                ['value' => $value, 'name' => 'label'],
                $parser->parse($data, $dom->documentElement)
            );
        }
    }
}
