<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Config\Test\Unit\App\Config\Type;

use Magento\Config\App\Config\Type\System;
use Magento\Config\App\Config\Type\System\Reader;
use Magento\Framework\App\Cache\StateInterface;
use Magento\Framework\App\Config\ConfigSourceInterface;
use Magento\Framework\App\Config\Initial;
use Magento\Framework\App\Config\Spi\PostProcessorInterface;
use Magento\Framework\App\Config\Spi\PreProcessorInterface;
use Magento\Framework\Cache\FrontendInterface;
use Magento\Framework\Cache\LockGuardedCacheLoader;
use Magento\Framework\Encryption\Encryptor;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\Store\Model\Config\Processor\Fallback;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class SystemTest extends TestCase
{
    /**
     * The config.xml files are read again before the config is built, and the cache is cleaned after that
     *
     * @param bool $isCacheEnabled
     * @param string[] $expectedCalls
     * @return void
     */
    #[DataProvider('cleanAndWarmDataProvider')]
    public function testCleanAndWarmDefaultScopeData(bool $isCacheEnabled, array $expectedCalls): void
    {
        $calls = [];
        $initialConfig = $this->createMock(Initial::class);
        $initialConfig->method('reload')->willReturnCallback(function () use (&$calls) {
            $calls[] = 'reload';
        });
        $reader = $this->createMock(Reader::class);
        $reader->method('read')->willReturnCallback(function () use (&$calls) {
            $calls[] = 'read';
            return ['default' => []];
        });
        $postProcessor = $this->createMock(PostProcessorInterface::class);
        $postProcessor->method('process')->willReturnArgument(0);
        $lockQuery = $this->createMock(LockGuardedCacheLoader::class);
        $lockQuery->method('lockedLoadData')->willReturnCallback(
            function (...$arguments) {
                [, , $dataCollector, $dataSaver] = $arguments;
                $dataSaver($dataCollector());
            }
        );
        $cacheState = $this->createMock(StateInterface::class);
        $cacheState->method('isEnabled')->willReturn($isCacheEnabled);
        $serializer = $this->createMock(SerializerInterface::class);
        $serializer->method('serialize')->willReturn('');
        $encryptor = $this->createMock(Encryptor::class);
        $encryptor->method('encryptWithFastestAvailableAlgorithm')->willReturn('');

        $system = new System(
            $this->createMock(ConfigSourceInterface::class),
            $postProcessor,
            $this->createMock(Fallback::class),
            $this->createMock(FrontendInterface::class),
            $serializer,
            $this->createMock(PreProcessorInterface::class),
            1,
            System::CONFIG_TYPE,
            $reader,
            $encryptor,
            $this->createMock(LockManagerInterface::class),
            $lockQuery,
            $cacheState,
            $this->createMock(LoggerInterface::class),
            $initialConfig
        );
        $system->cleanAndWarmDefaultScopeData(function () use (&$calls) {
            $calls[] = 'clean';
        });

        $this->assertSame($expectedCalls, $calls);
    }

    /**
     * State of the config cache type and the expected order of the calls
     *
     * @return array
     */
    public static function cleanAndWarmDataProvider(): array
    {
        return [
            'config cache enabled' => [true, ['reload', 'read', 'clean']],
            'config cache disabled' => [false, ['clean']],
        ];
    }
}
