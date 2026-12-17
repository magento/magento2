<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\App\Test\Unit\Response\HeaderProvider;

use Magento\Framework\App\Response\HeaderProvider\PermissionsPolicy;
use PHPUnit\Framework\TestCase;

class PermissionsPolicyTest extends TestCase
{
    public function testGetName()
    {
        $object = new PermissionsPolicy();
        $this->assertEquals('Permissions-Policy', $object->getName(), 'Wrong header name');
    }

    public function testGetDefaultValue()
    {
        $object = new PermissionsPolicy();
        $this->assertEquals(PermissionsPolicy::DEFAULT_VALUE, $object->getValue(), 'Wrong header value');
        $this->assertStringNotContainsString('payment', $object->getValue());
        $this->assertStringNotContainsString('fullscreen', $object->getValue());
        $this->assertTrue($object->canApply(), 'Incorrect canApply result');
    }

    public function testCustomValue()
    {
        $object = new PermissionsPolicy('camera=(), microphone=(), geolocation=()');
        $this->assertEquals('camera=(), microphone=(), geolocation=()', $object->getValue());
        $this->assertTrue($object->canApply(), 'Incorrect canApply result');
    }

    /**
     * @dataProvider disabledValueDataProvider
     * @param mixed $value
     */
    public function testCanApplyDisabled($value)
    {
        $object = new PermissionsPolicy($value);
        $this->assertFalse($object->canApply(), 'Incorrect canApply result');
    }

    /**
     * @return array
     */
    public function disabledValueDataProvider()
    {
        return [
            'empty' => [''],
            'whitespace' => ['   '],
            'disabled' => ['disabled'],
            'disabled uppercase' => ['DISABLED'],
            'null' => [null],
            'false' => [false],
            'array' => [[]],
            'crlf' => ["camera=()\r\nX-Injected: 1"],
        ];
    }
}
