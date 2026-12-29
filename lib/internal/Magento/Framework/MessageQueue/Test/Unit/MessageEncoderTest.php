<?php
/**
 * Copyright 2018 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\MessageQueue\Test\Unit;

use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Framework\Communication\ConfigInterface as CommunicationConfig;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Json\EncoderInterface;
use Magento\Framework\MessageQueue\MessageEncoder;
use Magento\Framework\MessageQueue\NamedParameterResolver;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Framework\Webapi\ServiceOutputProcessor;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Test class for Magento\Framework\MessageQueue\MessageEncoder
 */
class MessageEncoderTest extends TestCase
{
    /** @var MessageEncoder */
    protected $encoder;

    /** @var ObjectManager */
    protected $objectManager;

    /** @var CommunicationConfig|MockObject */
    protected $communicationConfigMock;

    /** @var ServiceOutputProcessor|MockObject */
    protected $dataObjectEncoderMock;

    /** @var EncoderInterface|MockObject */
    protected $jsonEncoderMock;

    protected function setUp(): void
    {
        $this->objectManager = new ObjectManager($this);

        $this->jsonEncoderMock = $this->getMockBuilder(EncoderInterface::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['encode'])
            ->getMock();
        $this->jsonEncoderMock->method('encode')->willReturnCallback('json_encode');
        $this->dataObjectEncoderMock = $this->getMockBuilder(ServiceOutputProcessor::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['convertValue'])
            ->getMock();
        $this->encoder = $this->objectManager->getObject(
            MessageEncoder::class,
            [
                'jsonEncoder' => $this->jsonEncoderMock,
                'dataObjectEncoder' => $this->dataObjectEncoderMock,
                'namedParameterResolver' => new NamedParameterResolver()
            ]
        );
        $this->communicationConfigMock = $this->getMockBuilder(CommunicationConfig::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->objectManager->setBackwardCompatibleProperty(
            $this->encoder,
            'communicationConfig',
            $this->communicationConfigMock
        );
        parent::setUp();
    }

    public function testEncodeInvalidTopic()
    {
        $this->expectException('Magento\Framework\Exception\LocalizedException');
        $this->expectExceptionMessage('Specified topic "customer.created" is not declared.');
        $this->encoder->encode('customer.created', 'Some message');
    }

    public function testDecodeInvalidTopic()
    {
        $this->expectException('Magento\Framework\Exception\LocalizedException');
        $this->expectExceptionMessage('Specified topic "customer.created" is not declared.');
        $this->encoder->decode('customer.created', 'Some message');
    }

    public function testEncodeInvalidMessage()
    {
        $this->expectException('Magento\Framework\Exception\LocalizedException');
        $this->expectExceptionMessage(
            'Message with topic "customer.created" must be an instance of "Magento\Customer\Api\Data'
        );
        $exceptionMessage = 'Message with topic "customer.created" must be an instance of "Magento\Customer\Api\Data"';
        $this->communicationConfigMock->expects($this->any())->method('getTopic')->willReturn(
            $this->getQueueConfigData()
        );
        $object = $this->createMock(CustomerInterface::class);
        $this->dataObjectEncoderMock
            ->expects($this->once())
            ->method('convertValue')
            ->willThrowException(new LocalizedException(__($exceptionMessage)));

        $this->encoder->encode('customer.created', $object);
    }

    public function testEncodeInvalidMessageArray()
    {
        $this->expectException('Magento\Framework\Exception\LocalizedException');
        $this->expectExceptionMessage(
            'Message with topic "customer.created" must be an instance of "Magento\Customer\Api\Data'
        );
        $exceptionMessage = 'Message with topic "customer.created" must be an instance of "Magento\Customer\Api\Data"';
        $this->communicationConfigMock->expects($this->any())->method('getTopic')->willReturn(
            $this->getQueueConfigData()
        );
        $object = $this->createMock(CustomerInterface::class);
        $this->dataObjectEncoderMock
            ->expects($this->once())
            ->method('convertValue')
            ->willThrowException(new LocalizedException(__($exceptionMessage)));

        $this->encoder->encode('customer.created', [$object]);
    }

    public function testEncodeNamedParametersUsesExactValueAndPreservesFalse(): void
    {
        $this->communicationConfigMock->expects($this->once())->method('getTopic')->willReturn(
            $this->getQueueConfigDataMethodType([
                ['param_name' => 'isOnline', 'param_position' => 0, 'is_required' => false, 'param_type' => 'bool']
            ])
        );
        $this->dataObjectEncoderMock->expects($this->once())
            ->method('convertValue')
            ->with(false, 'bool')
            ->willReturn(false);

        $encoded = $this->encoder->encode(
            'refund',
            ['isOnline' => false, 'is_online' => true]
        );

        $this->assertSame(['isOnline' => false], json_decode($encoded, true));
    }

    public function testEncodeNamedParametersUsesAliasWhenExactValueIsNull(): void
    {
        $this->communicationConfigMock->expects($this->once())->method('getTopic')->willReturn(
            $this->getQueueConfigDataMethodType([
                ['param_name' => 'isOnline', 'param_position' => 0, 'is_required' => false, 'param_type' => 'bool']
            ])
        );
        $this->dataObjectEncoderMock->expects($this->once())
            ->method('convertValue')
            ->with(false, 'bool')
            ->willReturn(false);

        $encoded = $this->encoder->encode(
            'refund',
            ['isOnline' => null, 'is_online' => false]
        );

        $this->assertSame(['isOnline' => false], json_decode($encoded, true));
    }

    public function testEncodeNamedParametersDoesNotUseAmbiguousAlias(): void
    {
        $this->communicationConfigMock->expects($this->once())->method('getTopic')->willReturn(
            $this->getQueueConfigDataMethodType([
                ['param_name' => 'isOnline', 'param_position' => 0, 'is_required' => false, 'param_type' => 'bool'],
                ['param_name' => 'is_online', 'param_position' => 1, 'is_required' => false, 'param_type' => 'string'],
            ])
        );
        $this->dataObjectEncoderMock->expects($this->once())
            ->method('convertValue')
            ->with('valid', 'string')
            ->willReturn('valid');

        $encoded = $this->encoder->encode('refund', ['is_online' => 'valid']);

        $this->assertSame(['is_online' => 'valid'], json_decode($encoded, true));
    }

    /**
     * Data provider for queue config
     *
     * @return array
     */
    private function getQueueConfigData()
    {
        return [
            CommunicationConfig::TOPIC_REQUEST_TYPE => CommunicationConfig::TOPIC_REQUEST_TYPE_CLASS,
            CommunicationConfig::TOPIC_REQUEST => CustomerInterface::class
        ];
    }

    private function getQueueConfigDataMethodType(array $parameters): array
    {
        return [
            CommunicationConfig::TOPIC_REQUEST_TYPE => CommunicationConfig::TOPIC_REQUEST_TYPE_METHOD,
            CommunicationConfig::TOPIC_REQUEST => $parameters
        ];
    }
}
