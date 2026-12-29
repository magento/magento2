<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\MessageQueue\Test\Unit;

use Magento\Framework\Communication\ConfigInterface as CommunicationConfig;
use Magento\Framework\MessageQueue\NamedParameterResolver;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class NamedParameterResolverTest extends TestCase
{
    #[DataProvider('parameterNamesProvider')]
    public function testResolve(array $names, array $expected): void
    {
        $parameters = array_map(
            static fn (string $name): array => [CommunicationConfig::SCHEMA_METHOD_PARAM_NAME => $name],
            $names
        );

        self::assertSame($expected, (new NamedParameterResolver())->resolve($parameters));
    }

    public static function parameterNamesProvider(): array
    {
        return [
            'empty metadata' => [[], []],
            'eligible and already declared names' => [
                ['invoiceId', 'isOnline', 'items', 'stock_item'],
                ['invoiceId' => 'invoice_id', 'isOnline' => 'is_online', 'items' => null, 'stock_item' => null],
            ],
            'exact name reserves alias even when declared later' => [
                ['isOnline', 'is_online'],
                ['isOnline' => null, 'is_online' => null],
            ],
            'exact name reserves alias when declared first' => [
                ['is_online', 'isOnline'],
                ['is_online' => null, 'isOnline' => null],
            ],
            'multiple owners disable only their shared alias' => [
                ['isOnline', 'IsOnline', 'invoiceId'],
                ['isOnline' => null, 'IsOnline' => null, 'invoiceId' => 'invoice_id'],
            ],
            'multiple owners remain disabled in reverse order' => [
                ['IsOnline', 'isOnline'],
                ['IsOnline' => null, 'isOnline' => null],
            ],
        ];
    }
}
