<?php
/**
 * Copyright 2018 Adobe
 * All Rights Reserved.
 */

declare(strict_types=1);

namespace Magento\TestFramework\MessageQueue;

use Magento\Framework\MessageQueue\PublisherInterface;
use Magento\Framework\OsInfo;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\Helper\Amqp;

class PublisherConsumerController
{
    /**
     * @var string[]
     */
    private $consumers = [];

    /**
     * @var PublisherInterface
     */
    private $publisher;

    /**
     * @var string
     */
    private $logFilePath;

    /**
     * @var int|null
     */
    private $maxMessages = null;

    /**
     * @var OsInfo
     */
    private $osInfo;

    /**
     * @var array
     */
    private $appInitParams;

    /**
     * @var Amqp
     */
    private $amqpHelper;

    /**
     * @var ClearQueueProcessor
     */
    private $clearQueueProcessor;

    /**
     * @var int
     */
    private $stopTimeout;

    /**
     * @param PublisherInterface $publisher
     * @param OsInfo $osInfo
     * @param Amqp $amqpHelper
     * @param string $logFilePath
     * @param array $consumers
     * @param array $appInitParams
     * @param null|int $maxMessages
     * @param ClearQueueProcessor $clearQueueProcessor
     * @param int $stopTimeout Seconds to wait for the stopped consumers to exit
     */
    public function __construct(
        PublisherInterface $publisher,
        OsInfo $osInfo,
        Amqp $amqpHelper,
        string $logFilePath = TESTS_TEMP_DIR . '/MessageQueueTestLog.txt',
        array $consumers = [],
        array $appInitParams = [],
        ?int $maxMessages = null,
        ?ClearQueueProcessor $clearQueueProcessor = null,
        int $stopTimeout = 30
    ) {
        $this->stopTimeout = $stopTimeout;
        $this->consumers = $consumers;
        $this->publisher = $publisher;
        $this->logFilePath = $logFilePath;
        $this->maxMessages = $maxMessages;
        $this->osInfo = $osInfo;
        $this->appInitParams = $appInitParams ?: Bootstrap::getInstance()->getAppInitParams();
        $this->amqpHelper = $amqpHelper;
        $this->clearQueueProcessor = $clearQueueProcessor
            ?: Bootstrap::getObjectManager()->get(ClearQueueProcessor::class);
    }

    /**
     * Initialize Environment and Consumers
     *
     * @throws EnvironmentPreconditionException
     * @throws PreconditionFailedException
     */
    public function initialize()
    {
        $this->validateEnvironmentPreconditions();

        $this->clearQueueProcessor->execute("async.operations.all");
        $this->stopConsumers();
        $this->startConsumers();

        if (file_exists($this->logFilePath)) {
            // try to remove before failing the test
            unlink($this->logFilePath);
            if (file_exists($this->logFilePath)) {
                throw new PreconditionFailedException(
                    "Precondition failed: test log ({$this->logFilePath}) cannot be deleted before test execution."
                );
            }
        }
    }

    /**
     * Validate environment preconditions
     *
     * @throws EnvironmentPreconditionException
     * @throws PreconditionFailedException
     */
    private function validateEnvironmentPreconditions()
    {
        if ($this->osInfo->isWindows()) {
            throw new EnvironmentPreconditionException(
                "This test relies on *nix shell and should be skipped in Windows environment."
            );
        }
    }

    /**
     * Stop Consumers
     *
     * Returns when the stopped processes are gone. A process that is still shutting down would be taken for a running
     * consumer by startConsumers(), and no new one would be started.
     *
     * @throws PreconditionFailedException
     */
    public function stopConsumers()
    {
        $stoppedProcessIds = [];
        foreach ($this->consumers as $consumer) {
            $stoppedProcessIds[$consumer] = $this->getConsumerProcessIds($consumer);
            foreach ($stoppedProcessIds[$consumer] as $consumerProcessId) {
                // exec() have to be here since this is test.
                // phpcs:ignore Magento2.Security.InsecureFunction
                exec("kill {$consumerProcessId}");
            }
        }
        $this->waitForStoppedConsumers(array_filter($stoppedProcessIds));
    }

    /**
     * Wait until the processes that were told to stop are gone
     *
     * @param array $stoppedProcessIds Process ids by consumer
     * @return void
     * @throws PreconditionFailedException
     */
    private function waitForStoppedConsumers(array $stoppedProcessIds): void
    {
        $deadline = microtime(true) + $this->stopTimeout;
        foreach ($stoppedProcessIds as $consumer => $processIds) {
            while (array_intersect($processIds, $this->getConsumerProcessIds($consumer))) {
                if (microtime(true) >= $deadline) {
                    throw new PreconditionFailedException(
                        "Consumer {$consumer} did not stop within {$this->stopTimeout} seconds."
                    );
                }
                usleep(50000);
            }
        }
    }

    /**
     * Get Consumers ProcessIds
     *
     * @return array
     */
    public function getConsumersProcessIds()
    {
        $consumers = [];
        foreach ($this->consumers as $consumer) {
            $consumers[$consumer] = $this->getConsumerProcessIds($consumer);
        }
        return $consumers;
    }

    /**
     * Get Consumer ProcessIds
     *
     * @param string $consumer
     * @return string[]
     */
    private function getConsumerProcessIds($consumer)
    {
        // exec() have to be here since this is test.
        // phpcs:ignore Magento2.Security.InsecureFunction
        exec("ps ax | grep -v grep | grep '{$this->getConsumerStartCommand($consumer)}' | awk '{print $1}'", $output);
        return $output;
    }

    /**
     * Get CLI command for starting specified consumer.
     *
     * @param string $consumer
     * @param bool $withEnvVariables
     * @return string
     */
    private function getConsumerStartCommand($consumer, $withEnvVariables = false)
    {
        $binDirectory = realpath(INTEGRATION_TESTS_DIR . '/bin/');
        $magentoCli = $binDirectory . '/magento';
        $consumerStartCommand = "php {$magentoCli} queue:consumers:start -vvv " . $consumer;
        if ($this->maxMessages) {
            $consumerStartCommand .= " --max-messages={$this->maxMessages}";
        }
        if ($withEnvVariables) {
            $params = $this->appInitParams;
            $params['MAGE_DIRS']['base']['path'] = BP;
            $params = 'INTEGRATION_TEST_PARAMS="' . urldecode(http_build_query($params)) . '"';
            $consumerStartCommand = $params . ' ' . $consumerStartCommand;
        }
        return $consumerStartCommand;
    }

    /**
     * Wait for asynchronous result
     *
     * @param callable $condition
     * @param array $params
     * @param int $maxIterations Maximum loop iterations; each iteration sleeps 3 seconds before evaluating $condition
     * @throws PreconditionFailedException
     */
    public function waitForAsynchronousResult(callable $condition, $params = [], int $maxIterations = 20)
    {
        $i = 0;
        do {
            sleep(3);
            $assertion = call_user_func_array($condition, $params);
        } while (!$assertion && ($i++ < $maxIterations));

        if (!$assertion) {
            throw new PreconditionFailedException("No asynchronous messages were processed.");
        }
    }

    /**
     * Get publisher
     *
     * @return PublisherInterface
     */
    public function getPublisher()
    {
        return $this->publisher;
    }

    /**
     * Start consumers
     *
     * @return void
     */
    public function startConsumers(): void
    {
        foreach ($this->consumers as $consumer) {
            if ($this->getConsumerProcessIds($consumer)) {
                continue;
            }
            // exec() have to be here since this is test.
            // phpcs:ignore Magento2.Security.InsecureFunction
            exec("{$this->getConsumerStartCommand($consumer, true)} > /dev/null &");
            // Give the consumer that was just started time to boot. A consumer that already runs needs none.
            sleep(5);
        }
    }
}
