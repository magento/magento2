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
            proc_terminate($this->runningConsumer);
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
        $controller = new PublisherConsumerController(
            $this->createMock(PublisherInterface::class),
            $this->createMock(OsInfo::class),
            $this->createMock(Amqp::class),
            sys_get_temp_dir() . '/PublisherConsumerControllerTest.txt',
            [self::CONSUMER],
            ['MAGE_MODE' => 'developer'],
            null,
            $this->createMock(ClearQueueProcessor::class)
        );
        $this->assertNotEmpty(
            $controller->getConsumersProcessIds()[self::CONSUMER],
            'The process that stands for a running consumer was not found.'
        );

        $start = microtime(true);
        $controller->startConsumers();
        $elapsed = microtime(true) - $start;

        $this->assertLessThan(3, $elapsed, 'startConsumers() waited although the consumer was already running.');
    }

    /**
     * Start a process whose command line holds the start command of the consumer, which is how the controller finds it
     *
     * @return resource
     */
    private function startProcessThatLooksLikeTheConsumer()
    {
        $startCommand = 'php ' . realpath(INTEGRATION_TESTS_DIR . '/bin/') . '/magento queue:consumers:start -vvv '
            . self::CONSUMER;
        // A real process is needed: the controller looks for the consumer in the process list.
        // phpcs:ignore Magento2.Security.InsecureFunction
        $process = proc_open([PHP_BINARY, '-r', 'sleep(60);', '--', $startCommand], [], $pipes);
        $this->assertIsResource($process);
        // Let the process show up in the process list.
        usleep(200000);

        return $process;
    }
}
