<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\AsynchronousOperations\Test\Unit\Model;

use Magento\AsynchronousOperations\Api\Data\OperationInterface;
use Magento\AsynchronousOperations\Model\OperationProcessor;
use Magento\Framework\Bulk\OperationManagementInterface;
use Magento\Framework\Communication\ConfigInterface as CommunicationConfig;
use Magento\Framework\DB\Adapter\DeadlockException;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Exception\State\InvalidTransitionException;
use Magento\Framework\Exception\StateException;
use Magento\Framework\MessageQueue\ConsumerConfigurationInterface;
use Magento\Framework\MessageQueue\MessageEncoder;
use Magento\Framework\MessageQueue\MessageValidator;
use Magento\Framework\Phrase;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\Webapi\ServiceOutputProcessor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class OperationProcessorTest extends TestCase
{
    /**
     * @param \Exception $exception
     * @param string $expectedLevel
     * @param int $expectedStatus
     * @param string|null $expectedMessage
     * @return void
     */
    #[DataProvider('handlerExceptionDataProvider')]
    public function testHandlerExceptionLogLevel(
        \Exception $exception,
        string $expectedLevel,
        int $expectedStatus = OperationInterface::STATUS_TYPE_NOT_RETRIABLY_FAILED,
        ?string $expectedMessage = null
    ): void {
        $operation = $this->createStub(OperationInterface::class);
        $operation->method('getTopicName')->willReturn('async.topic');
        $operation->method('getSerializedData')->willReturn('{"meta_information":"[]"}');
        $operation->method('getBulkUuid')->willReturn('bulk-uuid');
        $operation->method('getId')->willReturn(7);

        $messageEncoder = $this->createStub(MessageEncoder::class);
        $messageEncoder->method('decode')->willReturnOnConsecutiveCalls($operation, []);

        $configuration = $this->createStub(ConsumerConfigurationInterface::class);
        $configuration->method('getHandlers')->willReturn([
            function () use ($exception) {
                throw $exception;
            }
        ]);

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method($expectedLevel)->with($exception->getMessage());
        foreach (array_diff(['warning', 'error', 'critical'], [$expectedLevel]) as $otherLevel) {
            $logger->expects($this->never())->method($otherLevel);
        }

        $operationManagement = $this->createMock(OperationManagementInterface::class);
        $operationManagement->expects($this->once())
            ->method('changeOperationStatus')
            ->with(
                'bulk-uuid',
                7,
                $expectedStatus,
                $exception->getCode(),
                $expectedMessage ?? $exception->getMessage()
            );

        $processor = new OperationProcessor(
            $this->createStub(MessageValidator::class),
            $messageEncoder,
            $configuration,
            new Json(),
            $operationManagement,
            $this->createStub(ServiceOutputProcessor::class),
            $this->createStub(CommunicationConfig::class),
            $logger
        );
        $processor->process('message');
    }

    /**
     * @return array
     */
    public static function handlerExceptionDataProvider(): array
    {
        return [
            'missing entity' => [
                new NoSuchEntityException(new Phrase('The product does not exist.')),
                'warning'
            ],
            'conflict with the current state' => [
                new InvalidTransitionException(new Phrase('The product is already attached.')),
                'warning'
            ],
            'state exception that hides a failure' => [
                new StateException(new Phrase('The product couldn\'t be removed.')),
                'error'
            ],
            'failed save' => [
                new CouldNotSaveException(new Phrase('The product was unable to be saved.')),
                'error'
            ],
            'unexpected exception' => [
                new \RuntimeException('Unexpected failure'),
                'error'
            ],
            'deadlock' => [
                new DeadlockException('Deadlock found when trying to get lock'),
                'critical',
                OperationInterface::STATUS_TYPE_RETRIABLY_FAILED
            ],
            'database failure' => [
                new \Zend_Db_Adapter_Exception('Unknown column'),
                'critical',
                OperationInterface::STATUS_TYPE_NOT_RETRIABLY_FAILED,
                'Sorry, something went wrong during product prices update. Please see log for details.'
            ],
        ];
    }
}
