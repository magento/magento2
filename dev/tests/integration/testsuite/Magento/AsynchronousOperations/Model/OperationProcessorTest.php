<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\AsynchronousOperations\Model;

use Magento\AsynchronousOperations\Api\Data\OperationInterface;
use Magento\AsynchronousOperations\Api\SaveMultipleOperationsInterface;
use Magento\AsynchronousOperations\Model\ConfigInterface as AsyncConfig;
use Magento\AsynchronousOperations\Model\ResourceModel\Operation\CollectionFactory;
use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\ConfigurableProduct\Api\LinkManagementInterface;
use Magento\ConfigurableProduct\Test\Fixture\Attribute as AttributeFixture;
use Magento\ConfigurableProduct\Test\Fixture\Product as ConfigurableProductFixture;
use Magento\Framework\Bulk\BulkManagementInterface;
use Magento\Framework\MessageQueue\ConsumerConfigurationInterface;
use Magento\Framework\MessageQueue\MessageEncoder;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Test for OperationProcessor
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class OperationProcessorTest extends TestCase
{
    /**
     * @param string $childSku
     * @param string $expectedMessage
     * @return void
     */
    #[
        DbIsolation(true),
        DataFixture(ProductFixture::class, ['sku' => 'test-child'], 'child'),
        DataFixture(AttributeFixture::class, as: 'attribute'),
        DataFixture(
            ConfigurableProductFixture::class,
            ['sku' => 'test-parent', '_options' => ['$attribute$'], '_links' => ['$child$']]
        ),
        DataProvider('rejectedLinkDataProvider')
    ]
    public function testRejectedProductLinkIsNotLoggedAsError(string $childSku, string $expectedMessage): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $topicName = 'async.magento.configurableproduct.api.linkmanagementinterface.addchild.post';
        $bulkUuid = uniqid('bulk-');

        $objectManager->get(BulkManagementInterface::class)->scheduleBulk($bulkUuid, [], 'test bulk');
        $operation = $objectManager->get(OperationRepositoryInterface::class)->create(
            $topicName,
            ['sku' => 'test-parent', 'childSku' => $childSku],
            $bulkUuid,
            0
        );
        $objectManager->get(SaveMultipleOperationsInterface::class)->execute([$operation]);

        $configuration = $this->createStub(ConsumerConfigurationInterface::class);
        $configuration->method('getHandlers')
            ->willReturn([[$objectManager->get(LinkManagementInterface::class), 'addChild']]);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('warning')->with($expectedMessage);
        $logger->expects($this->never())->method('error');

        $objectManager->create(
            OperationProcessor::class,
            ['configuration' => $configuration, 'logger' => $logger]
        )->process(
            $objectManager->get(MessageEncoder::class)->encode(AsyncConfig::SYSTEM_TOPIC_NAME, $operation)
        );

        $processedOperation = $objectManager->get(CollectionFactory::class)->create()
            ->addFieldToFilter(OperationInterface::BULK_ID, ['eq' => $bulkUuid])
            ->getFirstItem();
        $this->assertEquals(
            OperationInterface::STATUS_TYPE_NOT_RETRIABLY_FAILED,
            $processedOperation->getData(OperationInterface::STATUS)
        );
        $this->assertEquals(
            $expectedMessage,
            $processedOperation->getData(OperationInterface::RESULT_MESSAGE)
        );
    }

    /**
     * @return array
     */
    public static function rejectedLinkDataProvider(): array
    {
        return [
            'child is already linked' => ['test-child', 'The product is already attached.'],
            'child does not exist' => [
                'test-missing',
                'The product with SKU "test-missing" does not exist.'
            ],
        ];
    }
}
