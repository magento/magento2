<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Setup\Test\Unit\Module\Di\Code\Scanner;

use Magento\Framework\Reflection\NativeTypeResolver;
use Magento\Framework\Reflection\TypeProcessor;
use Magento\Framework\TestFramework\Unit\Autoloader\GeneratedClassesAutoloader;

require_once __DIR__ . '/../../_files/app/code/Magento/SomeModule/Helper/TestHelper.php';
require_once __DIR__ . '/../../_files/app/code/Magento/SomeModule/ElementFactory.php';
require_once __DIR__ . '/../../_files/app/code/Magento/SomeModule/Model/DoubleColon.php';
require_once __DIR__ . '/../../_files/app/code/Magento/SomeModule/Api/Data/SomeInterface.php';
require_once __DIR__ . '/../../_files/app/code/Magento/SomeModule/Model/StubWithAnonymousClass.php';

use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Setup\Module\Di\Code\Scanner\PhpScanner;
use Magento\Setup\Module\Di\Compiler\Log\Log;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class PhpScannerTest extends TestCase
{
    /**
     * @var PhpScanner
     */
    private $scanner;

    /**
     * @var string
     */
    private $testDir;

    /**
     * @var Log|MockObject
     */
    private $log;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $objectManagerHelper = new ObjectManager($this);
        $objects = [
            [
                LoggerInterface::class,
                $this->createMock(LoggerInterface::class)
            ],
        ];
        $objectManagerHelper->prepareObjectManager($objects);
        $this->log = $this->createMock(Log::class);
        $this->scanner = new PhpScanner($this->log, new TypeProcessor(new NativeTypeResolver()));
        $this->testDir = str_replace('\\', '/', realpath(__DIR__ . '/../../') . '/_files');
    }

    /**
     * @return void
     */
    public function testCollectEntities(): void
    {
        $testFiles = [
            $this->testDir . '/app/code/Magento/SomeModule/Helper/TestHelper.php',
            $this->testDir . '/app/code/Magento/SomeModule/Model/DoubleColon.php',
            $this->testDir . '/app/code/Magento/SomeModule/Api/Data/SomeInterface.php',
            $this->testDir . '/app/code/Magento/SomeModule/Model/StubWithAnonymousClass.php'
        ];

        $this->log
            ->method('add')
            ->willReturnCallback(function ($arg1, $arg2, $arg3) use ($testFiles) {
                if ($arg1 == 4 && $arg2 == 'Magento\SomeModule\Module\Factory'
                    && $arg3 == 'Invalid Factory for nonexistent class Magento\SomeModule\Module in file '
                    . $testFiles[0]
                ) {
                    return null;
                } elseif ($arg1 == 4 && $arg2 == 'Magento\SomeModule\Element\Factory'
                    && $arg3 == 'Invalid Factory declaration for class Magento\SomeModule\Element in file '
                    . $testFiles[0]
                ) {
                    return null;
                }
            });

        $result = $this->scanner->collectEntities($testFiles);

        self::assertEquals(
            ['\\' . \Magento\Eav\Api\Data\AttributeExtensionInterface::class],
            $result
        );
    }

    public function testCollectNativeExtensionAttributes(): void
    {
        $fixtureDir = $this->testDir . '/app/code/Magento/SomeModule/Api/Data/';
        require_once $fixtureDir . 'DocumentedExtensibleInterface.php';
        require_once $fixtureDir . 'NativeExtensibleInterface.php';

        $expectedNative = [
            '\\Magento\\SomeModule\\Api\\Data\\NativeExtensibleExtensionInterface',
            '\\Magento\\SomeModule\\Api\\Data\\NativeExtensibleExtension',
            '\\Magento\\SomeModule\\Api\\Data\\NativeExtensibleExtensionFactory',
        ];
        $expectedDocumented = [
            '\\Magento\\SomeModule\\Api\\Data\\DocumentedExtensibleExtensionInterface',
            '\\Magento\\SomeModule\\Api\\Data\\DocumentedExtensibleExtension',
            '\\Magento\\SomeModule\\Api\\Data\\DocumentedExtensibleExtensionFactory',
        ];
        $removedAutoloaders = [];
        foreach (spl_autoload_functions() as $autoloader) {
            if (is_array($autoloader) && $autoloader[0] instanceof GeneratedClassesAutoloader) {
                spl_autoload_unregister($autoloader);
                $removedAutoloaders[] = $autoloader;
            }
        }

        try {
            $documented = $this->scanner->collectEntities([$fixtureDir . 'DocumentedExtensibleInterface.php']);
            $native = $this->scanner->collectEntities([$fixtureDir . 'NativeExtensibleInterface.php']);

            self::assertSame($expectedDocumented, $documented);
            self::assertSame($expectedNative, $native);
        } finally {
            foreach ($removedAutoloaders as $autoloader) {
                spl_autoload_register($autoloader, true, false);
            }
        }
    }
}
