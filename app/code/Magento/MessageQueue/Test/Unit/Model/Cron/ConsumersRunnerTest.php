<?php
/**
 * Copyright 2017 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\MessageQueue\Test\Unit\Model\Cron;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Framework\MessageQueue\ConnectionLostException;
use Magento\Framework\MessageQueue\ConnectionTypeResolver;
use Magento\Framework\MessageQueue\Consumer\Config\ConsumerConfigItemInterface;
use Magento\Framework\MessageQueue\Consumer\ConfigInterface as ConsumerConfigInterface;
use Magento\Framework\ShellInterface;
use Magento\MessageQueue\Model\Cron\ConsumersRunner;
use Magento\MessageQueue\Model\CheckIsAvailableMessagesInQueue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;
use Symfony\Component\Process\ProcessFactory;
use Psr\Log\LoggerInterface;

/**
 * Unit tests for ConsumersRunner.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class ConsumersRunnerTest extends TestCase
{
    /**
     * @var LockManagerInterface|MockObject
     */
    private $lockManagerMock;

    /**
     * @var ShellInterface|MockObject
     */
    private $shellBackgroundMock;

    /**
     * @var ConsumerConfigInterface|MockObject
     */
    private $consumerConfigMock;

    /**
     * @var DeploymentConfig|MockObject
     */
    private $deploymentConfigMock;

    /**
     * @var PhpExecutableFinder|MockObject
     */
    private $phpExecutableFinderMock;

    /**
     * @var CheckIsAvailableMessagesInQueue|MockObject
     */
    private $checkIsAvailableMessagesMock;

    /**
     * @var ConnectionTypeResolver
     */
    private $connectionTypeResolver;

    /**
     * @var ConsumersRunner
     */
    private $consumersRunner;

    /**
     * @var LoggerInterface
     */
    private $loggerMock;

    /**
     * @var ProcessFactory|MockObject
     */
    private ProcessFactory $processFactoryMock;

    /**
     * {@inheritdoc}
     */
    protected function setUp(): void
    {
        require_once __DIR__ . '/../../_files/consumers_runner_functions_mocks.php';

        $this->phpExecutableFinderMock = $this->createMock(PhpExecutableFinder::class);
        $this->lockManagerMock = $this->createMock(LockManagerInterface::class);
        $this->shellBackgroundMock = $this->createMock(ShellInterface::class);
        $this->consumerConfigMock = $this->createMock(ConsumerConfigInterface::class);
        $this->deploymentConfigMock = $this->createMock(DeploymentConfig::class);
        $this->checkIsAvailableMessagesMock = $this->createMock(CheckIsAvailableMessagesInQueue::class);
        $this->connectionTypeResolver = $this->createMock(ConnectionTypeResolver::class);
        $this->connectionTypeResolver->method('getConnectionType')->willReturn('something');

        $this->loggerMock = $this->createMock(LoggerInterface::class);
        $this->processFactoryMock = $this->createMock(ProcessFactory::class);

        $this->consumersRunner = new ConsumersRunner(
            $this->phpExecutableFinderMock,
            $this->consumerConfigMock,
            $this->deploymentConfigMock,
            $this->shellBackgroundMock,
            $this->lockManagerMock,
            $this->connectionTypeResolver,
            $this->loggerMock,
            $this->checkIsAvailableMessagesMock,
            $this->processFactoryMock,
            $this->createMock(ManagerInterface::class)
        );
    }

    public function testRunDisabled()
    {
        $this->deploymentConfigMock->expects($this->atLeastOnce())
            ->method('get')
            ->willReturnMap(
                [
                    ['cron_consumers_runner/cron_run', true, false],
                    ['cron_consumers_runner/multiple_processes', [], []],
                ]
            );

        $this->consumerConfigMock->expects($this->never())
            ->method('getConsumers');
        $this->lockManagerMock->expects($this->never())
            ->method('isLocked');
        $this->shellBackgroundMock->expects($this->never())
            ->method('execute');

        $this->consumersRunner->run();
    }

    /**
     * @param int $maxMessages
     * @param int $maxMessagesConsumer
     * @param bool $isLocked
     * @param string $php
     * @param string $command
     * @param array $arguments
     * @param array $allowedConsumers
     * @param int $shellBackgroundExpects
     * @param int $isRunExpects
     */
    #[DataProvider('runDataProvider')]
    public function testRun(
        $maxMessages,
        $maxMessagesConsumer,
        $isLocked,
        $php,
        $command,
        $arguments,
        array $allowedConsumers,
        $shellBackgroundExpects,
        $isRunExpects
    ) {
        $consumerName = 'consumerName';
        $this->processFactoryMock->expects($this->never())->method('create');

        $this->deploymentConfigMock
            ->method('get')
            ->willReturnMap(
                [
                    ['cron_consumers_runner/cron_run', true, true],
                    ['cron_consumers_runner/max_messages', 10000, $maxMessages],
                    ['cron_consumers_runner/consumers', [], $allowedConsumers],
                    ['queue/only_spawn_when_message_available', null, 0],
                    ['cron_consumers_runner/multiple_processes', [], []]
                ]
            );

        /** @var ConsumerConfigInterface|MockObject $firstCunsumer */
        $consumer = $this->createMock(ConsumerConfigItemInterface::class);
        $consumer->method('getName')->willReturn($consumerName);
        $consumer->method('getMaxMessages')->willReturn($maxMessagesConsumer);

        $this->phpExecutableFinderMock->expects($this->once())
            ->method('find')
            ->willReturn($php);

        $this->consumerConfigMock->expects($this->once())
            ->method('getConsumers')
            ->willReturn([$consumer]);

        $this->lockManagerMock->expects($this->exactly($isRunExpects))
            ->method('isLocked')
            ->with(md5($consumerName)) //phpcs:ignore
            ->willReturn($isLocked);

        $this->shellBackgroundMock->expects($this->exactly($shellBackgroundExpects))
            ->method('execute')
            ->with($command, $arguments);

        $this->consumersRunner->run();
    }

    /**
     * @return array
     */
    public static function runDataProvider()
    {
        return [
            [
                'maxMessages' => 20000,
                'maxMessagesConsumer' => 20000,
                'isLocked' => false,
                'php' => '',
                'command' => 'php ' . BP . '/bin/magento queue:consumers:start %s %s %s',
                'arguments' => ['consumerName', '--single-thread', '--max-messages=20000'],
                'allowedConsumers' => [],
                'shellBackgroundExpects' => 1,
                'isRunExpects' => 1,
            ],
            [
                'maxMessages' => 10000,
                'maxMessagesConsumer' => 30000,
                'isLocked' => false,
                'php' => '',
                'command' => 'php ' . BP . '/bin/magento queue:consumers:start %s %s %s',
                'arguments' => ['consumerName', '--single-thread', '--max-messages=30000'],
                'allowedConsumers' => [],
                'shellBackgroundExpects' => 1,
                'isRunExpects' => 1,
            ],
            [
                'maxMessages' => 10000,
                'maxMessagesConsumer' => 10000,
                'isLocked' => false,
                'php' => '',
                'command' => 'php ' . BP . '/bin/magento queue:consumers:start %s %s %s',
                'arguments' => ['consumerName', '--single-thread', '--max-messages=10000'],
                'allowedConsumers' => ['someConsumer'],
                'shellBackgroundExpects' => 0,
                'isRunExpects' => 0,
            ],
            [
                'maxMessages' => 10000,
                'maxMessagesConsumer' => 10000,
                'isLocked' => true,
                'php' => '',
                'command' => 'php ' . BP . '/bin/magento queue:consumers:start %s %s %s',
                'arguments' => ['consumerName', '--single-thread', '--max-messages=10000'],
                'allowedConsumers' => ['someConsumer'],
                'shellBackgroundExpects' => 0,
                'isRunExpects' => 0,
            ],
            [
                'maxMessages' => 10000,
                'maxMessagesConsumer' => 10000,
                'isLocked' => true,
                'php' => '',
                'command' => 'php ' . BP . '/bin/magento queue:consumers:start %s %s %s',
                'arguments' => ['consumerName', '--single-thread', '--max-messages=10000'],
                'allowedConsumers' => [],
                'shellBackgroundExpects' => 0,
                'isRunExpects' => 1,
            ],
            [
                'maxMessages' => 10000,
                'maxMessagesConsumer' => 10000,
                'isLocked' => true,
                'php' => '',
                'command' => 'php ' . BP . '/bin/magento queue:consumers:start %s %s %s',
                'arguments' => ['consumerName', '--single-thread', '--max-messages=10000'],
                'allowedConsumers' => ['consumerName'],
                'shellBackgroundExpects' => 0,
                'isRunExpects' => 1,
            ],
            [
                'maxMessages' => 10000,
                'maxMessagesConsumer' => 500,
                'isLocked' => false,
                'php' => '',
                'command' => 'php ' . BP . '/bin/magento queue:consumers:start %s %s %s',
                'arguments' => ['consumerName', '--single-thread', '--max-messages=500'],
                'allowedConsumers' => ['consumerName'],
                'shellBackgroundExpects' => 1,
                'isRunExpects' => 1,
            ],
            [
                'maxMessages' => 0,
                'maxMessagesConsumer' => 0,
                'isLocked' => false,
                'php' => '/bin/php',
                'command' => '/bin/php ' . BP . '/bin/magento queue:consumers:start %s %s',
                'arguments' => ['consumerName', '--single-thread'],
                'allowedConsumers' => ['consumerName'],
                'shellBackgroundExpects' => 1,
                'isRunExpects' => 1,
            ],
        ];
    }

    /**
     * @param int $maxMessages
     * @param array $isLocked
     * @param string $php
     * @param array $returnMap
     * @param array $allowedConsumers
     * @param int $shellBackgroundExpects
     */
    #[DataProvider('runMultiProcessesDataProvider')]
    public function testRunMultiProcesses(
        int    $maxMessages,
        array  $isLocked,
        string $php,
        array  $returnMap,
        array  $allowedConsumers,
        int    $shellBackgroundExpects
    ): void {
        $consumerName = 'consumerName';

        $this->deploymentConfigMock
            ->method('get')
            ->willReturnMap(
                [
                    ['cron_consumers_runner/cron_run', true, true],
                    ['cron_consumers_runner/max_messages', 10000, $maxMessages],
                    ['cron_consumers_runner/consumers', [], $allowedConsumers],
                    ['queue/only_spawn_when_message_available', null, 0],
                    ['cron_consumers_runner/multiple_processes',
                        [],
                        ['consumerName' => 2]
                    ]
                ]
            );

        /** @var ConsumerConfigInterface|MockObject $firstCunsumer */
        $consumer = $this->createMock(ConsumerConfigItemInterface::class);
        $consumer->method('getName')->willReturn($consumerName);

        $this->phpExecutableFinderMock->expects($this->once())
            ->method('find')
            ->willReturn($php);

        $this->consumerConfigMock->expects($this->once())
            ->method('getConsumers')
            ->willReturn([$consumer]);

        $this->lockManagerMock->expects(self::exactly(2))
            ->method('isLocked')
            ->willReturnCallback(fn($param) => match ([$param]) {
                [md5($consumerName . '-' . 1)] => $isLocked[0],    //phpcs:ignore
                [md5($consumerName . '-' . 2)] => $isLocked[1]     //phpcs:ignore
            });

        $this->shellBackgroundMock->expects(self::exactly($shellBackgroundExpects))
            ->method('execute')
            ->willReturnMap($returnMap);

        $this->consumersRunner->run();
    }

    /**
     * @return array
     */
    public static function runMultiProcessesDataProvider()
    {
        return [
            [
                'maxMessages' => 20000,
                'isLocked' => [false, false],
                'php' => '',
                'returnMap' => [
                    [
                        'php ' . BP . '/bin/magento queue:consumers:start %s %s %s',
                        ['consumerName', '--multi-process=1', '--max-messages=20000'],
                        'value1'
                    ],
                    [
                        'php ' . BP . '/bin/magento queue:consumers:start %s %s %s',
                        ['consumerName', '--multi-process=2', '--max-messages=20000'],
                        'value2'
                    ]
                ],
                'allowedConsumers' => [],
                'shellBackgroundExpects' => 2
            ],
            [
                'maxMessages' => 20000,
                'isLocked' => [true, false],
                'php' => '',
                'returnMap' => [
                    [
                        'php ' . BP . '/bin/magento queue:consumers:start %s %s %s',
                        ['consumerName', '--multi-process=2', '--max-messages=20000'],
                        'value2'
                    ]
                ],
                'allowedConsumers' => [],
                'shellBackgroundExpects' => 1
            ],
            [
                'maxMessages' => 20000,
                'isLocked' => [true, true],
                'php' => '',
                'returnMap' => [
                    [
                        'php ' . BP . '/bin/magento queue:consumers:start %s %s %s',
                        ['consumerName', '--multi-process=2', '--max-messages=20000'],
                        'value2'
                    ]
                ],
                'allowedConsumers' => [],
                'shellBackgroundExpects' => 0
            ],
        ];
    }

    /**
     * @param boolean $onlySpawnWhenMessageAvailable
     * @param boolean $isMassagesAvailableInTheQueue
     * @param int $shellBackgroundExpects
     * @param boolean $globalOnlySpawnWhenMessageAvailable
     * @param int $getOnlySpawnWhenMessageAvailableCallCount
     * @param int $isMassagesAvailableInTheQueueCallCount
     */
    #[DataProvider('runBasedOnOnlySpawnWhenMessageAvailableConsumerConfigurationDataProvider')]
    public function testRunBasedOnOnlySpawnWhenMessageAvailableConsumerConfiguration(
        $onlySpawnWhenMessageAvailable,
        $isMassagesAvailableInTheQueue,
        $shellBackgroundExpects,
        $globalOnlySpawnWhenMessageAvailable,
        $getOnlySpawnWhenMessageAvailableCallCount,
        $isMassagesAvailableInTheQueueCallCount
    ) {
        $consumerName = 'consumerName';
        $connectionName = 'connectionName';
        $queueName = 'queueName';
        $this->deploymentConfigMock->expects($this->exactly(6))
            ->method('get')
            ->willReturnMap(
                [
                    ['cron_consumers_runner/cron_run', true, true],
                    ['cron_consumers_runner/max_messages', 10000, 1000],
                    ['cron_consumers_runner/consumers', [], []],
                    ['queue/only_spawn_when_message_available', true, $globalOnlySpawnWhenMessageAvailable],
                    ['cron_consumers_runner/multiple_processes', [], []],
                    ['cron_consumers_runner/wait_for_consumers', [], []]
                ]
            );

        /** @var ConsumerConfigInterface|MockObject $firstCunsumer */
        $consumer = $this->createMock(ConsumerConfigItemInterface::class);
        $consumer->method('getName')->willReturn($consumerName);
        $consumer->expects($this->once())
            ->method('getConnection')
            ->willReturn($connectionName);
        $consumer->method('getQueue')->willReturn($queueName);
        $consumer->expects($this->exactly($getOnlySpawnWhenMessageAvailableCallCount))
            ->method('getOnlySpawnWhenMessageAvailable')
            ->willReturn($onlySpawnWhenMessageAvailable);
        $this->consumerConfigMock->expects($this->once())
            ->method('getConsumers')
            ->willReturn([$consumer]);

        $this->phpExecutableFinderMock->expects($this->once())
            ->method('find')
            ->willReturn('');

        $this->lockManagerMock->method('isLocked')->willReturn(false);

        $this->checkIsAvailableMessagesMock->expects($this->exactly($isMassagesAvailableInTheQueueCallCount))
            ->method('execute')
            ->willReturn($isMassagesAvailableInTheQueue);

        $this->shellBackgroundMock->expects($this->exactly($shellBackgroundExpects))
            ->method('execute');

        $this->consumersRunner->run();
    }

    #[DataProvider('managedConsumerSelectionProvider')]
    public function testManagedConsumersWaitAfterAllConsumersLaunch(array|string $selection): void
    {
        $this->configureManagedConsumers(
            [
                $this->createConsumer('exportProcessor', 500),
                $this->createConsumer('backgroundConsumer'),
                $this->createConsumer('secondExport'),
            ],
            ['cron_consumers_runner/wait_for_consumers' => $selection]
        );
        $events = [];
        $processes = [];
        foreach (['exportProcessor', 'secondExport'] as $name) {
            $process = $this->createMock(Process::class);
            $process->expects($this->once())->method('disableOutput')->willReturnSelf();
            $process->expects($this->once())->method('start')->willReturnCallback(
                static function () use (&$events, $name): void {
                    $events[] = 'start:' . $name;
                }
            );
            $process->expects($this->once())->method('wait')->willReturnCallback(
                static function () use (&$events, $name): int {
                    $events[] = 'wait:' . $name;
                    return 0;
                }
            );
            $processes[$name] = $process;
        }
        $this->processFactoryMock->expects($this->exactly(2))->method('create')->willReturnCallback(
            function (array $data) use ($processes): Process {
                $name = $data['command'][3];
                $this->assertMatchesRegularExpression(
                    '/^[a-f0-9]{32}$/',
                    $data['env']['MAGENTO_CONSUMER_RUN_ID']
                );
                $this->assertSame(
                    [
                        'command' => [
                            '/usr/bin/php',
                            BP . '/bin/magento',
                            'queue:consumers:start',
                            $name,
                            '--single-thread',
                            '--max-messages=' . ($name === 'exportProcessor' ? 500 : 1000),
                        ],
                        'cwd' => BP,
                        'timeout' => null,
                        'env' => [
                            'MAGENTO_CONSUMER_NAME' => $name,
                            'MAGENTO_CONSUMER_RUN_ID' => $data['env']['MAGENTO_CONSUMER_RUN_ID'],
                        ],
                    ],
                    $data
                );
                return $processes[$name];
            }
        );
        $this->shellBackgroundMock->expects($this->once())
            ->method('execute')
            ->with(
                '/usr/bin/php ' . BP . '/bin/magento queue:consumers:start %s %s %s',
                ['backgroundConsumer', '--single-thread', '--max-messages=1000']
            )
            ->willReturnCallback(static function () use (&$events): string {
                $events[] = 'background';
                return '';
            });

        $this->consumersRunner->run();

        $this->assertSame(
            ['start:exportProcessor', 'background', 'start:secondExport', 'wait:exportProcessor', 'wait:secondExport'],
            $events
        );
    }

    public static function managedConsumerSelectionProvider(): array
    {
        return [
            'list' => [['exportProcessor', 'secondExport']],
            'environment string' => [' exportProcessor, , secondExport '],
        ];
    }

    public function testManagedConsumerFailureLogsBoundedStderr(): void
    {
        $this->configureManagedConsumers([$this->createConsumer('exportProcessor')]);
        $process = $this->createMock(Process::class);
        $outputCallback = null;
        $process->expects($this->once())->method('disableOutput')->willReturnSelf();
        $process->expects($this->once())->method('start')->willReturnCallback(
            static function (callable $callback) use (&$outputCallback): void {
                $outputCallback = $callback;
            }
        );
        $process->expects($this->once())->method('wait')->willReturnCallback(
            static function () use (&$outputCallback): int {
                $outputCallback(Process::OUT, 'not logged');
                $outputCallback(Process::ERR, str_repeat('x', 10000) . 'stderr-tail');
                return 1;
            }
        );
        $process->method('isTerminated')->willReturn(false);
        $process->method('isSuccessful')->willReturn(false);
        $process->method('isOutputDisabled')->willReturn(true);
        $process->method('getExitCode')->willReturn(1);
        $process->method('getEnv')->willReturn([
            'MAGENTO_CONSUMER_NAME' => 'exportProcessor',
            'MAGENTO_CONSUMER_RUN_ID' => str_repeat('a', 32),
        ]);
        $this->processFactoryMock->expects($this->once())->method('create')->willReturn($process);
        $this->shellBackgroundMock->expects($this->never())->method('execute');
        $this->loggerMock->expects($this->once())->method('critical')->with(
            'Managed consumer process failed.',
            $this->callback(static function (array $context): bool {
                return $context['consumer'] === 'exportProcessor'
                    && $context['exit_code'] === 1
                    && strlen($context['stderr']) === 8192
                    && str_ends_with($context['stderr'], 'stderr-tail')
                    && !str_contains($context['stderr'], 'not logged');
            })
        );

        $failure = $this->runConsumersAndGetFailure();

        $this->assertInstanceOf(ProcessFailedException::class, $failure);
        $this->assertSame($process, $failure->getProcess());
    }

    #[DataProvider('invalidManagedConsumerConfigurationProvider')]
    public function testManagedConsumersRequireBoundedDraining(int $maxMessages, int $waitForMessages): void
    {
        $this->configureManagedConsumers(
            [],
            [
                'cron_consumers_runner/max_messages' => $maxMessages,
                'queue/consumers_wait_for_messages' => $waitForMessages,
            ]
        );
        $this->consumerConfigMock->expects($this->never())->method('getConsumers');
        $this->processFactoryMock->expects($this->never())->method('create');
        $this->shellBackgroundMock->expects($this->never())->method('execute');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage(
            'Waiting for consumer completion requires a positive message limit and queue message waiting disabled.'
        );
        $this->consumersRunner->run();
    }

    public static function invalidManagedConsumerConfigurationProvider(): array
    {
        return [
            'unlimited messages' => [0, 0],
            'negative message limit' => [-1, 0],
            'queue waiting enabled' => [1000, 1],
        ];
    }

    #[DataProvider('ineligibleManagedConsumerProvider')]
    public function testManagedConsumersRespectEligibility(
        array $allowedConsumers,
        bool $locked,
        bool $onlySpawnWhenMessageAvailable
    ): void {
        $this->configureManagedConsumers(
            [$this->createConsumer('exportProcessor', null, $onlySpawnWhenMessageAvailable)],
            ['cron_consumers_runner/consumers' => $allowedConsumers]
        );
        $this->lockManagerMock->method('isLocked')->willReturn($locked);
        $this->checkIsAvailableMessagesMock->method('execute')->willReturn(false);
        $this->processFactoryMock->expects($this->never())->method('create');
        $this->shellBackgroundMock->expects($this->never())->method('execute');

        $this->consumersRunner->run();
    }

    public static function ineligibleManagedConsumerProvider(): array
    {
        return [
            'excluded by consumer list' => [['otherConsumer'], false, false],
            'existing consumer lock' => [[], true, false],
            'empty queue' => [[], false, true],
        ];
    }

    public function testManagedMultipleProcessesPreserveNumberedLocksAndArguments(): void
    {
        $this->configureManagedConsumers(
            [$this->createConsumer('exportProcessor', 500)],
            ['cron_consumers_runner/multiple_processes' => ['exportProcessor' => 3]]
        );
        $lockNames = [];
        $this->lockManagerMock->expects($this->exactly(3))->method('isLocked')->willReturnCallback(
            static function (string $name) use (&$lockNames): bool {
                $lockNames[] = $name;
                return $name === md5('exportProcessor-1'); // phpcs:ignore Magento2.Security.InsecureFunction
            }
        );
        $commands = [];
        $this->processFactoryMock->expects($this->exactly(2))->method('create')->willReturnCallback(
            function (array $data) use (&$commands): Process {
                $commands[] = $data['command'];
                $this->assertSame(BP, $data['cwd']);
                $this->assertNull($data['timeout']);
                $process = $this->createMock(Process::class);
                $process->expects($this->once())->method('disableOutput')->willReturnSelf();
                $process->expects($this->once())->method('start');
                $process->expects($this->once())->method('wait')->willReturn(0);
                return $process;
            }
        );
        $this->shellBackgroundMock->expects($this->never())->method('execute');

        $this->consumersRunner->run();

        $this->assertSame(
            // phpcs:ignore Magento2.Security.InsecureFunction
            [md5('exportProcessor-1'), md5('exportProcessor-2'), md5('exportProcessor-3')],
            $lockNames
        );
        $this->assertSame(
            [
                [
                    '/usr/bin/php', BP . '/bin/magento', 'queue:consumers:start',
                    'exportProcessor', '--multi-process=2', '--max-messages=500',
                ],
                [
                    '/usr/bin/php', BP . '/bin/magento', 'queue:consumers:start',
                    'exportProcessor', '--multi-process=3', '--max-messages=500',
                ],
            ],
            $commands
        );
    }

    #[DataProvider('managedConsumerLaunchFailureProvider')]
    public function testManagedConsumersWaitForStartedChildrenAfterLaunchFailure(string $stage): void
    {
        $this->configureManagedConsumers(
            [
                $this->createConsumer('exportProcessor'),
                $this->createConsumer('secondExport'),
                $this->createConsumer('backgroundConsumer'),
            ],
            ['cron_consumers_runner/wait_for_consumers' => ['exportProcessor', 'secondExport']]
        );
        $failure = new \RuntimeException('Expected consumer failure');
        $first = $this->createMock(Process::class);
        $second = $this->createMock(Process::class);
        $first->expects($this->once())->method('disableOutput')->willReturnSelf();
        $first->expects($this->once())->method('start');
        if ($stage === 'factory') {
            $second->expects($this->never())->method('disableOutput');
            $second->expects($this->never())->method('start');
        } else {
            $second->expects($this->once())->method('disableOutput')->willReturnSelf();
            $start = $second->expects($this->once())->method('start');
            if ($stage === 'start') {
                $start->willThrowException($failure);
            }
        }
        $this->processFactoryMock->expects($this->exactly(2))->method('create')->willReturnCallback(
            static function (array $data) use ($first, $second, $failure, $stage): Process {
                if ($data['command'][3] === 'exportProcessor') {
                    return $first;
                }
                if ($stage === 'factory') {
                    throw $failure;
                }
                return $second;
            }
        );
        $this->shellBackgroundMock
            ->expects(in_array($stage, ['factory', 'start'], true) ? $this->never() : $this->once())
            ->method('execute')->willThrowException($failure);
        $wait = $first->expects($this->once())->method('wait');
        if ($stage === 'background and wait') {
            $wait->willThrowException(new \RuntimeException('Secondary wait failure'));
        } else {
            $wait->willReturn(0);
        }
        $second->expects(in_array($stage, ['factory', 'start'], true) ? $this->never() : $this->once())
            ->method('wait')->willReturn(0);

        $this->assertSame($failure, $this->runConsumersAndGetFailure());
    }

    public function testManagedConsumersWaitForRemainingChildrenAfterWaitFailure(): void
    {
        $first = $this->createMock(Process::class);
        $second = $this->createMock(Process::class);
        $this->configureStartedManagedConsumers($first, $second);
        $failure = new \RuntimeException('Expected consumer failure');
        $first->expects($this->once())->method('wait')->willThrowException($failure);
        $second->expects($this->once())->method('wait')->willReturn(0);

        $this->assertSame($failure, $this->runConsumersAndGetFailure());
    }

    public function testManagedConsumersWaitForRemainingChildrenAfterNonzeroExit(): void
    {
        $first = $this->createMock(Process::class);
        $second = $this->createMock(Process::class);
        $this->configureStartedManagedConsumers($first, $second);
        $first->expects($this->once())->method('wait')->willReturn(1);
        $first->method('isSuccessful')->willReturn(false);
        $first->method('isOutputDisabled')->willReturn(true);
        $first->method('getExitCode')->willReturn(1);
        $second->expects($this->once())->method('wait')->willReturn(0);

        $failure = $this->runConsumersAndGetFailure();

        $this->assertInstanceOf(ProcessFailedException::class, $failure);
        $this->assertSame($first, $failure->getProcess());
    }

    public static function managedConsumerLaunchFailureProvider(): array
    {
        return [
            'second process creation fails' => ['factory'],
            'second process start fails' => ['start'],
            'background launch fails' => ['background'],
            'first launch failure survives later wait failure' => ['background and wait'],
        ];
    }

    private function configureStartedManagedConsumers(Process&MockObject $first, Process&MockObject $second): void
    {
        $this->configureManagedConsumers(
            [$this->createConsumer('exportProcessor'), $this->createConsumer('secondExport')],
            ['cron_consumers_runner/wait_for_consumers' => ['exportProcessor', 'secondExport']]
        );
        $this->processFactoryMock->expects($this->exactly(2))->method('create')
            ->willReturnOnConsecutiveCalls($first, $second);
        foreach ([$first, $second] as $process) {
            $process->expects($this->once())->method('disableOutput')->willReturnSelf();
            $process->expects($this->once())->method('start');
        }
        $this->shellBackgroundMock->expects($this->never())->method('execute');
    }

    private function runConsumersAndGetFailure(): \Throwable
    {
        try {
            $this->consumersRunner->run();
        } catch (\Throwable $exception) {
            return $exception;
        }
        $this->fail('Expected a consumer failure.');
    }

    private function configureManagedConsumers(array $consumers, array $overrides = []): void
    {
        $configuration = array_replace(
            [
                'cron_consumers_runner/cron_run' => true,
                'cron_consumers_runner/max_messages' => 1000,
                'cron_consumers_runner/multiple_processes' => [],
                'cron_consumers_runner/consumers' => [],
                'cron_consumers_runner/wait_for_consumers' => ['exportProcessor'],
                'queue/consumers_wait_for_messages' => 0,
                'queue/only_spawn_when_message_available' => false,
            ],
            $overrides
        );
        $this->deploymentConfigMock->method('get')->willReturnCallback(
            static fn(string $path, mixed $default = null): mixed => $configuration[$path] ?? $default
        );
        $this->consumerConfigMock->method('getConsumers')->willReturn($consumers);
        $this->phpExecutableFinderMock->method('find')->willReturn('/usr/bin/php');
    }

    private function createConsumer(
        string $name,
        ?int $maxMessages = null,
        bool $onlySpawnWhenMessageAvailable = false
    ): ConsumerConfigItemInterface {
        $consumer = $this->createMock(ConsumerConfigItemInterface::class);
        $consumer->method('getName')->willReturn($name);
        $consumer->method('getConnection')->willReturn('amqp');
        $consumer->method('getQueue')->willReturn('export');
        $consumer->method('getMaxMessages')->willReturn($maxMessages);
        $consumer->method('getOnlySpawnWhenMessageAvailable')->willReturn($onlySpawnWhenMessageAvailable);
        return $consumer;
    }

    /**
     * @return array
     */
    public static function runBasedOnOnlySpawnWhenMessageAvailableConsumerConfigurationDataProvider()
    {
        return [
            [
                'onlySpawnWhenMessageAvailable' => true,
                'isMassagesAvailableInTheQueue' => true,
                'shellBackgroundExpects' => 1,
                'globalOnlySpawnWhenMessageAvailable' => false,
                'getOnlySpawnWhenMessageAvailableCallCount' => 1,
                'isMassagesAvailableInTheQueueCallCount' => 1
            ],
            [
                'onlySpawnWhenMessageAvailable' => true,
                'isMassagesAvailableInTheQueue' => false,
                'shellBackgroundExpects' => 0,
                'globalOnlySpawnWhenMessageAvailable' => false,
                'getOnlySpawnWhenMessageAvailableCallCount' => 1,
                'isMassagesAvailableInTheQueueCallCount' => 1
            ],
            [
                'onlySpawnWhenMessageAvailable' => false,
                'isMassagesAvailableInTheQueue' => true,
                'shellBackgroundExpects' => 1,
                'globalOnlySpawnWhenMessageAvailable' => false,
                'getOnlySpawnWhenMessageAvailableCallCount' => 2,
                'isMassagesAvailableInTheQueueCallCount' => 0
            ],
            [
                'onlySpawnWhenMessageAvailable' => null,
                'isMassagesAvailableInTheQueue' => true,
                'shellBackgroundExpects' => 1,
                'globalOnlySpawnWhenMessageAvailable' => true,
                'getOnlySpawnWhenMessageAvailableCallCount' => 2,
                'isMassagesAvailableInTheQueueCallCount' => 1
            ],
            [
                'onlySpawnWhenMessageAvailable' => null,
                'isMassagesAvailableInTheQueue' => true,
                'shellBackgroundExpects' => 1,
                'globalOnlySpawnWhenMessageAvailable' => false,
                'getOnlySpawnWhenMessageAvailableCallCount' => 2,
                'isMassagesAvailableInTheQueueCallCount' => 0
            ],
            [
                'onlySpawnWhenMessageAvailable' => false,
                'isMassagesAvailableInTheQueue' => true,
                'shellBackgroundExpects' => 1,
                'globalOnlySpawnWhenMessageAvailable' => true,
                'getOnlySpawnWhenMessageAvailableCallCount' => 2,
                'isMassagesAvailableInTheQueueCallCount' => 0
            ],
        ];
    }

    public function testRunSkipsConsumerWhoseQueueCheckLosesConnection(): void
    {
        $this->deploymentConfigMock->method('get')
            ->willReturnMap(
                [
                    ['cron_consumers_runner/cron_run', true, true],
                    ['cron_consumers_runner/max_messages', 10000, 0],
                    ['cron_consumers_runner/consumers', [], []],
                    ['queue/only_spawn_when_message_available', true, true],
                    ['cron_consumers_runner/multiple_processes', [], []]
                ]
            );

        $brokenConsumer = $this->createStub(ConsumerConfigItemInterface::class);
        $brokenConsumer->method('getName')->willReturn('brokenConsumer');
        $brokenConsumer->method('getConnection')->willReturn('amqp');
        $brokenConsumer->method('getQueue')->willReturn('missingQueue');
        $brokenConsumer->method('getOnlySpawnWhenMessageAvailable')->willReturn(null);

        $healthyConsumer = $this->createStub(ConsumerConfigItemInterface::class);
        $healthyConsumer->method('getName')->willReturn('healthyConsumer');
        $healthyConsumer->method('getConnection')->willReturn('amqp');
        $healthyConsumer->method('getQueue')->willReturn('existingQueue');
        $healthyConsumer->method('getOnlySpawnWhenMessageAvailable')->willReturn(null);

        $this->consumerConfigMock->method('getConsumers')->willReturn([$brokenConsumer, $healthyConsumer]);
        $this->phpExecutableFinderMock->method('find')->willReturn('');
        $this->lockManagerMock->method('isLocked')->willReturn(false);

        $this->checkIsAvailableMessagesMock->expects($this->exactly(2))
            ->method('execute')
            ->willReturnCallback(
                function (string $connectionName, string $queueName): bool {
                    $this->assertSame('amqp', $connectionName);
                    if ($queueName === 'missingQueue') {
                        throw new ConnectionLostException("NOT_FOUND - no queue 'missingQueue' in vhost '/'");
                    }
                    return true;
                }
            );

        $this->loggerMock->expects($this->once())
            ->method('info')
            ->with($this->stringContains('Consumer "brokenConsumer" skipped'));

        $this->shellBackgroundMock->expects($this->once())
            ->method('execute')
            ->with(
                'php ' . BP . '/bin/magento queue:consumers:start %s %s',
                ['healthyConsumer', '--single-thread']
            );

        $this->consumersRunner->run();
    }
}
