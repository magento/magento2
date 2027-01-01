<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Ui\Test\Unit\Config\Reader;

use Magento\Framework\Config\ConverterInterface;
use Magento\Framework\Config\FileResolverInterface;
use Magento\Framework\Config\SchemaLocatorInterface;
use Magento\Framework\Config\ValidationStateInterface;
use Magento\Ui\Config\Reader\Definition;
use PHPUnit\Framework\TestCase;

/**
 * @see Definition
 */
class DefinitionTest extends TestCase
{
    public function testReadOncePerScope(): void
    {
        $fileResolver = $this->createMock(FileResolverInterface::class);
        $fileResolver->expects($this->exactly(2))
            ->method('get')
            ->willReturnCallback(
                static fn (string $fileName, string $scope): array => [$fileName => "<components scope=\"$scope\"/>"]
            );
        $converter = $this->createMock(ConverterInterface::class);
        $converter->expects($this->exactly(2))
            ->method('convert')
            ->willReturnCallback(static fn (\DOMElement $node): array => ['scope' => $node->getAttribute('scope')]);
        $validationState = $this->createMock(ValidationStateInterface::class);
        $validationState->method('isValidationRequired')->willReturn(false);

        $reader = new Definition(
            $fileResolver,
            $converter,
            $this->createMock(SchemaLocatorInterface::class),
            $validationState,
            'definition.xml'
        );

        $this->assertSame(['scope' => 'global'], $reader->read());
        $this->assertSame(['scope' => 'global'], $reader->read('global'));
        $this->assertSame(['scope' => 'adminhtml'], $reader->read('adminhtml'));
        $this->assertSame(['scope' => 'adminhtml'], $reader->read('adminhtml'));
    }
}
