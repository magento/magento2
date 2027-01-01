<?php
/**
 * Copyright 2027 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Csp\Test\Unit\Model\Policy\Renderer;

use Laminas\Http\Header\Exception\InvalidArgumentException;
use Magento\Csp\Model\Policy\Renderer\PolicyHeader;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PolicyHeaderTest extends TestCase
{
    public function testPrepend(): void
    {
        $header = new PolicyHeader('Content-Security-Policy-Report-Only');
        $header->prepend("img-src 'self';");
        $header->prepend('font-src a.com data:; report-uri /csp;');

        $this->assertSame(
            "Content-Security-Policy-Report-Only: font-src a.com data:; report-uri /csp; img-src 'self';",
            $header->toString()
        );
    }

    public function testLastAddedPolicyIsUsed(): void
    {
        $header = new PolicyHeader();
        $header->prepend('img-src a.com;');
        $header->prepend('img-src b.com;');

        $this->assertSame('Content-Security-Policy: img-src b.com;', $header->toString());
    }

    #[DataProvider('invalidValueDataProvider')]
    public function testInvalidValueDoesNotChangeHeader(string $value): void
    {
        $header = new PolicyHeader();
        $header->prepend('img-src a.com;');

        try {
            $header->prepend($value);
            $this->fail('Invalid value must be rejected');
        } catch (InvalidArgumentException $exception) {
            $this->assertSame('img-src a.com;', $header->getFieldValue());
        }
    }

    public static function invalidValueDataProvider(): array
    {
        return [['new-directive a.com;'], ["font-src a.com\r\nX-Header: 1;"]];
    }
}
