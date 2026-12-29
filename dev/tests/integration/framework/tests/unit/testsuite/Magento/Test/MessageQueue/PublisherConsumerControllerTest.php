<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Test\MessageQueue;

use Magento\Framework\MessageQueue\PublisherInterface;
use Magento\Framework\OsInfo;
use Magento\TestFramework\Helper\Amqp;
use Magento\TestFramework\MessageQueue\ClearQueueProcessor;
use Magento\TestFramework\MessageQueue\PreconditionFailedException;
use Magento\TestFramework\MessageQueue\PublisherConsumerController;
use PHPUnit\Framework\TestCase;

/**
 * Test for the controller that starts queue consumers for tests.
 */
class PublisherConsumerControllerTest extends TestCase
{
    private const CONSUMER = 'publisher.consumer.controller.test';

    /**
     * @var resource|null
     */
    private $runningConsumer;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        if (PHP_OS_FAMILY === 'Windows') {
            $this->markTestSkipped('The controller relies on a *nix shell.');
        }
        if (!defined('INTEGRATION_TESTS_DIR')) {
            define('INTEGRATION_TESTS_DIR', dirname(__DIR__, 7));
        }
    }

    /**
     * @inheritdoc
     */
    protected function tearDown(): void
    {
        if (is_resource($this->runningConsumer)) {
            // phpcs:ignore Magento2.Security.InsecureFunction
            proc_terminate($this->runningConsumer, 9);
            // phpcs:ignore Magento2.Security.InsecureFunction
            proc_close($this->runningConsumer);
        }
    }

    /**
     * Starting consumers does not wait for a consumer that is already running.
     *
     * @return void
     */
    public function testStartConsumersDoesNotWaitForRunningConsumer(): void
    {
        $this->runningConsumer = $this->startProcessThatLooksLikeTheConsumer();
        $controller = $this->createController();
        $this->assertConsumerIsRunning($controller);

        $start = microtime(true);
        $controller->startConsumers();
        $elapsed = microtime(true) - $start;

        $this->assertLessThan(3, $elapsed, 'startConsumers() waited although the consumer was already running.');
    }

    /**
     * Stopping consumers waits for a consumer that takes time to exit, so that a new one can be started after it.
     *
     * @return void
     */
    public function testStopConsumersWaitsForConsumerThatExitsWithDelay(): void
    {
        $this->runningConsumer = $this->startProcessThatLooksLikeTheConsumer("trap 'sleep 1; exit 0' TERM");
        $controller = $this->createController();
        $this->assertConsumerIsRunning($controller);

        $controller->stopConsumers();

        $this->assertSame(
            [],
            $controller->getConsumersProcessIds()[self::CONSUMER],
            'stopConsumers() returned while the stopped consumer was still in the process list.'
        );
    }

    /**
     * A consumer that does not exit is reported instead of being waited for without an end.
     *
     * @return void
     */
    public function testStopConsumersReportsConsumerThatDoesNotExit(): void
    {
        $this->runningConsumer = $this->startProcessThatLooksLikeTheConsumer("trap '' TERM");
        $controller = $this->createController(1);
        $this->assertConsumerIsRunning($controller);

        $this->expectException(PreconditionFailedException::class);
        $this->expectExceptionMessage('did not stop within 1 seconds');
        $controller->stopConsumers();
    }

    /**
     * Create the controller for the test consumer
     *
     * @param int $stopTimeout
     * @return PublisherConsumerController
     */
    private function createController(int $stopTimeout = 30): PublisherConsumerController
    {
        return new PublisherConsumerController(
            $this->createMock(PublisherInterface::class),
            $this->createMock(OsInfo::class),
            $this->createMock(Amqp::class),
            sys_get_temp_dir() . '/PublisherConsumerControllerTest.txt',
            [self::CONSUMER],
            ['MAGE_MODE' => 'developer'],
            null,
            $this->createMock(ClearQueueProcessor::class),
            $stopTimeout
        );
    }

    /**
     * Check that the controller sees the process that stands for a running consumer
     *
     * @param PublisherConsumerController $controller
     * @return void
     */
    private function assertConsumerIsRunning(PublisherConsumerController $controller): void
    {
        $this->assertNotEmpty(
            $controller->getConsumersProcessIds()[self::CONSUMER],
            'The process that stands for a running consumer was not found.'
        );
    }

    /**
     * Start a process whose command line holds the start command of the consumer, which is how the controller finds it
     *
     * @param string $signalHandling Shell command that sets what the process does when it is told to stop
     * @return resource
     */
    private function startProcessThatLooksLikeTheConsumer(string $signalHandling = ':')
    {
        $startCommand = 'php ' . realpath(INTEGRATION_TESTS_DIR . '/bin/') . '/magento queue:consumers:start -vvv '
            . self::CONSUMER;
        // Runs for a minute at most, in short sleeps, because the shell handles a signal only between two commands.
        $script = $signalHandling . '; i=0; while [ $i -lt 600 ]; do sleep 0.1; i=$((i+1)); done';
        // A real process is needed: the controller looks for the consumer in the process list.
        // phpcs:ignore Magento2.Security.InsecureFunction
        $process = proc_open(['sh', '-c', $script, $startCommand], [], $pipes);
        $this->assertIsResource($process);
        // Let the process show up in the process list.
        usleep(200000);

        return $process;
    }
}
