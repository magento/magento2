<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Customer\Test\Unit\Model\RegistrationBenefits;

use Magento\Customer\Model\RegistrationBenefits\Sanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class SanitizerTest extends TestCase
{
    #[DataProvider('markup')]
    public function testSanitize(string $input, string $expected): void
    {
        self::assertSame($expected, (new Sanitizer())->sanitize($input));
    }

    #[DataProvider('markup')]
    public function testEnsureSafeGivesTheSameResult(string $input, string $expected): void
    {
        self::assertSame($expected, (new Sanitizer())->ensureSafe($input));
    }

    public static function markup(): array
    {
        return [
            'allowed tags' => [
                '<p>A<br />B</p><ul><li><strong>C</strong></li></ul><ol><li><em>D</em></li></ol>',
                '<p>A<br />B</p><ul><li><strong>C</strong></li></ul><ol><li><em>D</em></li></ol>',
            ],
            'attributes stripped' => ['<p style="color:red" onclick="x()">A</p>', '<p>A</p>'],
            'script removed' => ['<p>A</p><script>alert(1)</script>', '<p>A</p>'],
            'image removed' => ['<p>A<img src="x" onerror="alert(1)"></p>', '<p>A</p>'],
            'link reduced to text' => ['<p><a href="https://example.test">A</a></p>', '<p>A</p>'],
            'uppercase disallowed tag' => ['<P>A</P><SCRIPT>alert(1)</SCRIPT>', '<p>A</p>'],
            'blank' => ["  \n ", ''],
        ];
    }

    public function testSanitizedOutputTakesTheCheapPathUnchanged(): void
    {
        $sanitizer = new Sanitizer();
        $stored = $sanitizer->sanitize('<p class="x">Fast &amp; easy</p><ul><li>One</li></ul>');

        self::assertSame($stored, $sanitizer->ensureSafe($stored));
    }
}
