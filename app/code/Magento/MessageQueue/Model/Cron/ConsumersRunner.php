<?php
/**
 * Copyright 2017 Adobe
 * All Rights Reserved.
 */
namespace Magento\MessageQueue\Model\Cron;

use Magento\Framework\App\ObjectManager;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\MessageQueue\ConnectionLostException;
use Magento\Framework\MessageQueue\ConnectionTypeResolver;
use Magento\Framework\MessageQueue\Consumer\Config\ConsumerConfigItemInterface;
use Magento\Framework\ShellInterface;
use Magento\Framework\MessageQueue\Consumer\ConfigInterface as ConsumerConfigInterface;
use Magento\Framework\App\DeploymentConfig;
use Psr\Log\LoggerInterface;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\PhpExecutableFinder;
use Symfony\Component\Process\Process;
use Symfony\Component\Process\ProcessFactory;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\MessageQueue\Model\CheckIsAvailableMessagesInQueue;

/**
 * Class for running consumers processes by cron
 *
 * Keeps both launch modes in the existing coordinator to preserve its constructor contract.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class ConsumersRunner
{
    private const ERROR_OUTPUT_LIMIT = 8192;
    private const CONSUMER_RESTART_INTERVAL = 60;

    /**
     * Shell command line wrapper for executing command in background
     *
     * @var ShellInterface
     */
    private $shellBackground;

    /**
     * Consumer config provider
     *
     * @var ConsumerConfigInterface
     */
    private $consumerConfig;

    /**
     * Application deployment configuration
     *
     * @var DeploymentConfig
     */
    private $deploymentConfig;

    /**
     * The executable finder specifically designed for the PHP executable
     *
     * @var PhpExecutableFinder
     */
    private $phpExecutableFinder;

    /**
     * @var ConnectionTypeResolver
     */
    private $mqConnectionTypeResolver;

    /**
     * @var LoggerInterface
     */
    private $logger;

    /**
     * @var LockManagerInterface
     */
    private $lockManager;

    /**
     * @var CheckIsAvailableMessagesInQueue
     */
    private $checkIsAvailableMessages;

    /**
     * @var ProcessFactory
     */
    private ProcessFactory $processFactory;

    /**
     * @var ManagerInterface
     */
    private ManagerInterface $eventManager;

    /**
     * @var array<int, string>
     */
    private array $managedProcessErrorOutput = [];

    /**
     * @param PhpExecutableFinder $phpExecutableFinder The executable finder specifically designed
     *        for the PHP executable
     * @param ConsumerConfigInterface $consumerConfig The consumer config provider
     * @param DeploymentConfig $deploymentConfig The application deployment configuration
     * @param ShellInterface $shellBackground The shell command line wrapper for executing command in background
     * @param LockManagerInterface $lockManager The lock manager
     * @param ConnectionTypeResolver $mqConnectionTypeResolver Consumer connection resolver
     * @param LoggerInterface $logger Logger
     * @param CheckIsAvailableMessagesInQueue $checkIsAvailableMessages
     * @param ProcessFactory|null $processFactory
     * @param ManagerInterface|null $eventManager
     * @SuppressWarnings(PHPMD.ExcessiveParameterList)
     */
    public function __construct(
        PhpExecutableFinder $phpExecutableFinder,
        ConsumerConfigInterface $consumerConfig,
        DeploymentConfig $deploymentConfig,
        ShellInterface $shellBackground,
        LockManagerInterface $lockManager,
        ?ConnectionTypeResolver $mqConnectionTypeResolver = null,
        ?LoggerInterface $logger = null,
        ?CheckIsAvailableMessagesInQueue $checkIsAvailableMessages = null,
        ?ProcessFactory $processFactory = null,
        ?ManagerInterface $eventManager = null
    ) {
        $this->phpExecutableFinder = $phpExecutableFinder;
        $this->consumerConfig = $consumerConfig;
        $this->deploymentConfig = $deploymentConfig;
        $this->shellBackground = $shellBackground;
        $this->lockManager = $lockManager;
        $this->mqConnectionTypeResolver = $mqConnectionTypeResolver
            ?: ObjectManager::getInstance()->get(ConnectionTypeResolver::class);
        $this->logger = $logger
            ?: ObjectManager::getInstance()->get(LoggerInterface::class);
        $this->checkIsAvailableMessages = $checkIsAvailableMessages
            ?: ObjectManager::getInstance()->get(CheckIsAvailableMessagesInQueue::class);
        $this->processFactory = $processFactory
            ?: ObjectManager::getInstance()->get(ProcessFactory::class);
        $this->eventManager = $eventManager
            ?: ObjectManager::getInstance()->get(ManagerInterface::class);
    }

    /**
     * Runs consumers processes
     */
    public function run(): void
    {
        $runByCron = $this->deploymentConfig->get('cron_consumers_runner/cron_run', true);

        if (!$runByCron) {
            return;
        }

        $maxMessages = (int) $this->deploymentConfig->get('cron_consumers_runner/max_messages', 10000);
        $waitForConsumers = $this->getWaitForConsumers($maxMessages);
        $processes = [];
        $failure = null;

        try {
            $this->startConsumers($waitForConsumers, $processes, $maxMessages);
        } catch (\Throwable $exception) {
            $failure = $exception;
        }

        $this->waitForConsumers($processes, $failure, $waitForConsumers, $maxMessages);
    }

    /**
     * Launch eligible consumers while preserving worker locks during refresh.
     *
     * @param array $waitForConsumers
     * @param array $processes
     * @param int $maxMessages
     * @param bool $backgroundOnly
     * @return void
     * @SuppressWarnings(PHPMD.CyclomaticComplexity)
     */
    private function startConsumers(
        array $waitForConsumers,
        array &$processes,
        int $maxMessages,
        bool $backgroundOnly = false
    ): void {
        $multipleProcesses = $this->deploymentConfig->get('cron_consumers_runner/multiple_processes', []);
        $allowedConsumers = $this->deploymentConfig->get('cron_consumers_runner/consumers', []);
        $php = $this->phpExecutableFinder->find() ?: 'php';

        foreach ($this->consumerConfig->getConsumers() as $consumer) {
            if (($backgroundOnly && in_array($consumer->getName(), $waitForConsumers, true))
                || !$this->canBeRun($consumer, $allowedConsumers)
            ) {
                continue;
            }

            if (array_key_exists($consumer->getName(), $multipleProcesses)) {
                $numberOfProcesses = $multipleProcesses[$consumer->getName()];

                for ($i = 1; $i <= $numberOfProcesses; $i++) {
                    if ($this->lockManager->isLocked(md5($consumer->getName() . '-' . $i))) { //phpcs:ignore
                        continue;
                    }
                    $arguments = [
                        $consumer->getName(),
                        '--multi-process=' . $i
                    ];

                    if ($maxMessages) {
                        $arguments = $this->addMaxMessagesArgument($arguments, $consumer, $maxMessages);
                    }

                    $this->startConsumer($php, $arguments, $waitForConsumers, $processes);
                }
            } else if (!$this->lockManager->isLocked(md5($consumer->getName()))) { //phpcs:ignore
                $arguments = [
                    $consumer->getName(),
                    '--single-thread'
                ];

                if ($maxMessages) {
                    $arguments = $this->addMaxMessagesArgument($arguments, $consumer, $maxMessages);
                }

                $this->startConsumer($php, $arguments, $waitForConsumers, $processes);
            }
        }
    }

    /**
     * Validate that managed consumers can drain and terminate.
     *
     * @param int $maxMessages
     * @return array
     */
    private function getWaitForConsumers(int $maxMessages): array
    {
        $waitForConsumers = $this->deploymentConfig->get('cron_consumers_runner/wait_for_consumers', []);
        if (is_string($waitForConsumers)) {
            $waitForConsumers = array_filter(array_map('trim', explode(',', $waitForConsumers)), 'strlen');
        }
        $waitForConsumers = (array) $waitForConsumers;
        if ($waitForConsumers
            && ($maxMessages < 1 || $this->deploymentConfig->get('queue/consumers_wait_for_messages', 1))
        ) {
            throw new LocalizedException(
                __(
                    'Waiting for consumer completion requires a positive message limit'
                    . ' and queue message waiting disabled.'
                )
            );
        }
        return $waitForConsumers;
    }

    /**
     * Wait for every started child before rethrowing the first failure.
     *
     * @param array $processes
     * @param \Throwable|null $failure
     * @param array $waitForConsumers
     * @param int $maxMessages
     * @return void
     */
    private function waitForConsumers(
        array $processes,
        ?\Throwable $failure,
        array $waitForConsumers,
        int $maxMessages
    ): void {
        $nextRestart = hrtime(true) + self::CONSUMER_RESTART_INTERVAL * 1000000000;
        $this->finishStoppedConsumers($processes, $failure);
        while ($processes) {
            if ($failure === null && hrtime(true) >= $nextRestart) {
                try {
                    $this->startConsumers($waitForConsumers, $processes, $maxMessages, true);
                } catch (\Throwable $exception) {
                    $failure = $exception;
                }
                $nextRestart = hrtime(true) + self::CONSUMER_RESTART_INTERVAL * 1000000000;
            }
            usleep(100000);
            $this->finishStoppedConsumers($processes, $failure);
        }

        if ($failure !== null) {
            throw $failure;
        }
    }

    /**
     * Reconcile stopped children without waiting behind a running child.
     *
     * @param array $processes
     * @param \Throwable|null $failure
     * @return void
     */
    private function finishStoppedConsumers(array &$processes, ?\Throwable &$failure): void
    {
        foreach ($processes as $key => $process) {
            try {
                if ($process->isRunning()) {
                    continue;
                }
            } catch (\Throwable $exception) {
                $failure ??= $exception;
            }
            $this->finishConsumer($process, $failure);
            unset($processes[$key]);
        }
    }

    /**
     * Report a stopped child and reconcile only its owned work.
     *
     * @param Process $process
     * @param \Throwable|null $failure
     * @return void
     */
    private function finishConsumer(Process $process, ?\Throwable &$failure): void
    {
        $processId = spl_object_id($process);
        $environment = $process->getEnv();
        $context = [
            'consumer' => $environment['MAGENTO_CONSUMER_NAME'] ?? 'unknown',
        ];
        try {
            $exitCode = $process->wait();
            if ($exitCode !== 0) {
                $failure ??= new ProcessFailedException($process);
                $context['stderr'] = $this->managedProcessErrorOutput[$processId] ?? '';
                $context['exit_code'] = $exitCode;
                $this->logger->critical('Managed consumer process failed.', $context);
            }
        } catch (\Throwable $exception) {
            $failure ??= $exception;
            $context['stderr'] = $this->managedProcessErrorOutput[$processId] ?? '';
            $context['exception'] = $exception;
            $this->logger->critical('Managed consumer process failed.', $context);
        } finally {
            unset($this->managedProcessErrorOutput[$processId]);
        }
        try {
            if ($process->isTerminated()) {
                $this->eventManager->dispatch(
                    'consumer_process_terminated',
                    [
                        'consumer_name' => $environment['MAGENTO_CONSUMER_NAME'],
                        'run_token' => $environment['MAGENTO_CONSUMER_RUN_ID'],
                    ]
                );
            }
        } catch (\Throwable $exception) {
            $failure ??= $exception;
        }
    }

    /**
     * Defer managed waits until every eligible consumer has been launched.
     *
     * @param string $php
     * @param array $arguments
     * @param array $waitForConsumers
     * @param array $processes
     * @return void
     */
    private function startConsumer(
        string $php,
        array $arguments,
        array $waitForConsumers,
        array &$processes
    ): void {
        if (!in_array($arguments[0], $waitForConsumers, true)) {
            $command = $php . ' ' . BP . '/bin/magento queue:consumers:start '
                . implode(' ', array_fill(0, count($arguments), '%s'));
            $this->shellBackground->execute($command, $arguments);
            return;
        }

        $command = array_merge([$php, BP . '/bin/magento', 'queue:consumers:start'], $arguments);
        $process = $this->processFactory->create([
            'command' => $command,
            'cwd' => BP,
            'timeout' => null,
            'env' => [
                'MAGENTO_CONSUMER_NAME' => $arguments[0],
                'MAGENTO_CONSUMER_RUN_ID' => bin2hex(random_bytes(16)),
            ],
        ]);
        $process->disableOutput();
        $processId = spl_object_id($process);
        $this->managedProcessErrorOutput[$processId] = '';
        $process->start(function (string $type, string $data) use ($processId): void {
            if ($type === Process::ERR) {
                $tail = substr($data, -self::ERROR_OUTPUT_LIMIT);
                $this->managedProcessErrorOutput[$processId] = substr(
                    $this->managedProcessErrorOutput[$processId] . $tail,
                    -self::ERROR_OUTPUT_LIMIT
                );
            }
        });
        $processes[] = $process;
    }

    /**
     * Add max-messages argument and log warning if exceeds default
     *
     * @param array $arguments Arguments array to append to
     * @param ConsumerConfigItemInterface $consumer
     * @param int $defaultMaxMessages
     * @return array
     */
    private function addMaxMessagesArgument(
        array $arguments,
        ConsumerConfigItemInterface $consumer,
        int $defaultMaxMessages
    ): array {
        $consumerMaxMessages =$consumer->getMaxMessages() ?? $defaultMaxMessages;

        if ($consumerMaxMessages > $defaultMaxMessages) {
            $this->logger->warning(
                __(
                    'Consumer "%1" has max-messages=%2 which exceeds the configured default (%3). '
                    . 'This may probably cause high memory usage or long processing times.',
                    $consumer->getName(),
                    $consumerMaxMessages,
                    $defaultMaxMessages
                )
            );
        }

        $arguments[] = '--max-messages=' . $consumerMaxMessages;

        return $arguments;
    }

    /**
     * Checks that the consumer can be run
     *
     * @param ConsumerConfigItemInterface $consumerConfig The consumer config
     * @param array $allowedConsumers The list of allowed consumers
     *        If $allowedConsumers is empty it means that all consumers are allowed
     * @return bool Returns true if the consumer can be run
     * @throws \Magento\Framework\Exception\FileSystemException
     */
    private function canBeRun(ConsumerConfigItemInterface $consumerConfig, array $allowedConsumers = []): bool
    {
        $consumerName = $consumerConfig->getName();
        if (!empty($allowedConsumers) && !in_array($consumerName, $allowedConsumers)) {
            return false;
        }

        $connectionName = $consumerConfig->getConnection();
        try {
            $this->mqConnectionTypeResolver->getConnectionType($connectionName);
        } catch (\LogicException $e) {
            $this->logger->info(
                sprintf(
                    'Consumer "%s" skipped as required connection "%s" is not configured. %s',
                    $consumerName,
                    $connectionName,
                    $e->getMessage()
                )
            );
            return false;
        }

        $globalOnlySpawnWhenMessageAvailable = (bool)$this->deploymentConfig->get(
            'queue/only_spawn_when_message_available',
            true
        );
        if ($consumerConfig->getOnlySpawnWhenMessageAvailable() === true
            || ($consumerConfig->getOnlySpawnWhenMessageAvailable() === null && $globalOnlySpawnWhenMessageAvailable)) {
            try {
                return $this->checkIsAvailableMessages->execute(
                    $connectionName,
                    $consumerConfig->getQueue()
                );
            } catch (\LogicException | ConnectionLostException $e) {
                $this->logger->info(
                    sprintf(
                        'Consumer "%s" skipped as its related queue "%s" is not available. %s',
                        $consumerName,
                        $consumerConfig->getQueue(),
                        $e->getMessage()
                    )
                );
                return false;
            }
        }

        return true;
    }
}
