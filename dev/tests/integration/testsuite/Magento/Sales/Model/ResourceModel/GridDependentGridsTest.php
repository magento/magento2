<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Sales\Model\ResourceModel;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\ResourceConnection\ConnectionFactory;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\ObjectManagerInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\ResourceModel\Provider\UpdatedAtListProvider;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Invoice, shipment and credit memo grids follow changes to their order's projected fields.
 *
 * @magentoDataFixture Magento/Sales/_files/order_with_invoice_shipment_creditmemo.php
 * @magentoDbIsolation enabled
 */
class GridDependentGridsTest extends TestCase
{
    private const ORDER_GRID = 'Magento\Sales\Model\ResourceModel\Order\Grid';

    /**
     * Document table => grid table
     */
    private const DOCUMENT_TABLES = [
        'sales_invoice' => 'sales_invoice_grid',
        'sales_shipment' => 'sales_shipment_grid',
        'sales_creditmemo' => 'sales_creditmemo_grid',
    ];

    /**
     * @var ObjectManagerInterface
     */
    private $objectManager;

    /**
     * @var AdapterInterface
     */
    private $connection;

    /**
     * @var int
     */
    private $orderId;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->objectManager = Bootstrap::getObjectManager();
        $this->connection = $this->objectManager->get(\Magento\Framework\App\ResourceConnection::class)
            ->getConnection('sales');
        $this->orderId = (int)$this->objectManager->create(Order::class)
            ->loadByIncrementId('100000111')
            ->getId();
    }

    /**
     * Documents updated after the cutoff are left to their own grid's schedule, and their order row is written.
     *
     * A document row indexed with the document's current timestamp is marked out of sync, so its own schedule
     * still rewrites it with the order's new fields.
     */
    public function testScheduledRefreshLeavesDocumentsUpdatedAfterTheCutoffToTheirOwnSchedule(): void
    {
        $this->updateOrderAndSettleDocuments();
        $shipmentUpdatedAt = (new \DateTimeImmutable('+5 seconds'))->format('Y-m-d H:i:s');
        foreach (['sales_shipment', 'sales_shipment_grid'] as $table) {
            $this->connection->update(
                $this->connection->getTableName($table),
                ['updated_at' => $shipmentUpdatedAt],
                ['order_id = ?' => $this->orderId]
            );
        }

        $this->objectManager->get(self::ORDER_GRID)->refreshBySchedule();

        $this->assertSame('changed@example.com', $this->getGridEmail('sales_order_grid', 'entity_id'));
        $this->assertDocumentGridEmails([
            'sales_invoice_grid' => 'changed@example.com',
            'sales_shipment_grid' => 'customer@null.com',
            'sales_creditmemo_grid' => 'changed@example.com',
        ]);
        $shipmentIds = $this->connection->fetchCol(
            $this->connection->select()
                ->from($this->connection->getTableName('sales_shipment'), ['entity_id'])
                ->where('order_id = ?', $this->orderId)
        );
        $this->assertNotEmpty($shipmentIds);
        $outOfSyncIds = $this->objectManager->get(UpdatedAtListProvider::class)
            ->getIdsWithCutoff('sales_shipment', 'sales_shipment_grid', $shipmentUpdatedAt);
        $this->assertSame($shipmentIds, array_values(array_intersect($shipmentIds, $outOfSyncIds)));
    }

    /**
     * Documents whose order changed converge even when their own updated_at is unchanged.
     *
     * The order row is written after its dependent grids, so a failed refresh is retried on the next run.
     */
    public function testScheduledRefreshRetriesOrderWhenDependentGridRefreshFails(): void
    {
        $this->updateOrderAndSettleDocuments();
        $failingGrid = $this->createStub(Grid::class);
        $failingGrid->method('refreshByOrderIds')->willThrowException(new \RuntimeException('Lost connection'));
        $orderGrid = $this->objectManager->create(self::ORDER_GRID, ['dependentGrids' => [$failingGrid]]);

        try {
            $orderGrid->refreshBySchedule();
            $this->fail('The dependent grid refresh failure must propagate.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Lost connection', $e->getMessage());
        }
        $this->assertSame('customer@null.com', $this->getGridEmail('sales_order_grid', 'entity_id'));

        $this->objectManager->get(self::ORDER_GRID)->refreshBySchedule();

        $this->assertSame('changed@example.com', $this->getGridEmail('sales_order_grid', 'entity_id'));
        $this->assertDocumentGridEmails(array_fill_keys(self::DOCUMENT_TABLES, 'changed@example.com'));
    }

    /**
     * Saving an order refreshes its document grid rows after the commit when grids are indexed synchronously.
     *
     * A document save locks the document, then its order, so the open order save must not lock the documents.
     *
     * @magentoConfigFixture default/dev/grid/async_indexing 0
     * @magentoDbIsolation disabled
     */
    public function testOrderSaveRefreshesDocumentGridsWithoutLockingDocuments(): void
    {
        $otherConnection = $this->objectManager->get(ConnectionFactory::class)->create(
            $this->objectManager->get(DeploymentConfig::class)->get('db/connection/default')
        );
        $orderRepository = $this->objectManager->get(OrderRepositoryInterface::class);
        $this->connection->beginTransaction();
        try {
            $orderRepository->save($orderRepository->get($this->orderId)->setCustomerEmail('changed@example.com'));
            foreach (array_keys(self::DOCUMENT_TABLES) as $table) {
                $select = $otherConnection->select()
                    ->from($this->connection->getTableName($table), ['entity_id'])
                    ->where('order_id = ?', $this->orderId);
                $this->assertNotEmpty($otherConnection->fetchCol($select . ' FOR UPDATE NOWAIT'));
            }
            $this->connection->commit();
        } finally {
            if ($this->connection->getTransactionLevel() > 0) {
                $this->connection->rollBack();
            }
        }

        $this->assertDocumentGridEmails(array_fill_keys(self::DOCUMENT_TABLES, 'changed@example.com'));
    }

    /**
     * A document grid that fails to refresh after the order is committed does not stop the others.
     *
     * @magentoDbIsolation disabled
     */
    public function testFailedDocumentGridDoesNotStopTheOthers(): void
    {
        $failingGrid = $this->createMock(Grid::class);
        $failingGrid->expects($this->once())->method('refresh')
            ->willThrowException(new \RuntimeException('Lost connection'));
        $orderGrid = $this->objectManager->create(
            self::ORDER_GRID,
            ['dependentGrids' => [$failingGrid, $this->objectManager->get('ShipmentGridAggregator')]]
        );

        $this->connection->beginTransaction();
        try {
            $this->connection->update(
                $this->connection->getTableName('sales_order'),
                ['customer_email' => 'changed@example.com'],
                ['entity_id = ?' => $this->orderId]
            );
            $orderGrid->refresh($this->orderId);
        } finally {
            $this->connection->commit();
        }

        $this->assertDocumentGridEmails(['sales_shipment_grid' => 'changed@example.com']);
    }

    /**
     * Brings all grids in sync with old timestamps, then changes the order email without touching its documents.
     *
     * @return void
     */
    private function updateOrderAndSettleDocuments(): void
    {
        $settled = (new \DateTimeImmutable('-10 seconds'))->format('Y-m-d H:i:s');
        $this->connection->update(
            $this->connection->getTableName('sales_order'),
            ['updated_at' => $settled],
            ['entity_id = ?' => $this->orderId]
        );
        foreach (array_keys(self::DOCUMENT_TABLES) as $table) {
            $this->connection->update(
                $this->connection->getTableName($table),
                ['updated_at' => $settled],
                ['order_id = ?' => $this->orderId]
            );
        }
        $this->objectManager->get(GridPool::class)->refreshByOrderId($this->orderId);
        $this->assertDocumentGridEmails(array_fill_keys(self::DOCUMENT_TABLES, 'customer@null.com'));

        $this->connection->update(
            $this->connection->getTableName('sales_order'),
            [
                'customer_email' => 'changed@example.com',
                'updated_at' => (new \DateTimeImmutable('-5 seconds'))->format('Y-m-d H:i:s'),
            ],
            ['entity_id = ?' => $this->orderId]
        );
    }

    /**
     * @param array $expected Grid table => customer email
     * @return void
     */
    private function assertDocumentGridEmails(array $expected): void
    {
        $actual = [];
        foreach (array_keys($expected) as $gridTable) {
            $actual[$gridTable] = $this->getGridEmail($gridTable, 'order_id');
        }
        $this->assertSame($expected, $actual);
    }

    /**
     * @param string $gridTable
     * @param string $orderIdColumn
     * @return string|false
     */
    private function getGridEmail(string $gridTable, string $orderIdColumn)
    {
        return $this->connection->fetchOne(
            $this->connection->select()
                ->from($this->connection->getTableName($gridTable), ['customer_email'])
                ->where($orderIdColumn . ' = ?', $this->orderId)
        );
    }
}
