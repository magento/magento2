<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Sales\Test\Integration\Report\Order;

use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\ResourceConnection\ConnectionFactory;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\ResourceModel\Report\Order\Createdat;
use Magento\Sales\Model\ResourceModel\Report\Order\Updatedat;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Orders report aggregation while another connection is saving an order.
 */
class ConcurrentOrderSaveTest extends TestCase
{
    /**
     * @var AdapterInterface
     */
    private AdapterInterface $connection;

    /**
     * @var AdapterInterface
     */
    private AdapterInterface $checkoutConnection;

    /**
     * @var string
     */
    private string $lockWaitTimeout;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $this->connection = $objectManager->get(ResourceConnection::class)->getConnection('sales');
        $this->checkoutConnection = $objectManager->get(ConnectionFactory::class)->create(
            $objectManager->get(DeploymentConfig::class)->get('db/connection/default')
        );
        $this->lockWaitTimeout = $this->connection->fetchOne('SELECT @@SESSION.innodb_lock_wait_timeout');
        $this->connection->query('SET SESSION innodb_lock_wait_timeout = 1');
    }

    /**
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        $this->checkoutConnection->closeConnection();
        $this->connection->query('SET SESSION innodb_lock_wait_timeout = ' . (int)$this->lockWaitTimeout);
        foreach (['sales_order_aggregated_created', 'sales_order_aggregated_updated'] as $table) {
            $this->connection->delete($this->connection->getTableName($table));
        }
    }

    /**
     * Scenario: The report is refreshed while a transaction holds an uncommitted change to an order.
     * Expected: The refresh completes without waiting and ignores the change. The next refresh counts the order once.
     *
     * @param class-string<Createdat> $reportClass
     * @param string $table
     */
    #[
        DbIsolation(false),
        DataFixture('Magento/Sales/_files/order.php'),
        DataProvider('reportDataProvider')
    ]
    public function testAggregateDoesNotWaitForOrderBeingSaved(string $reportClass, string $table): void
    {
        $order = Bootstrap::getObjectManager()->create(Order::class)->loadByIncrementId('100000001');
        $orderTable = $this->connection->getTableName('sales_order');
        $where = ['entity_id = ?' => $order->getId()];
        $this->connection->update($orderTable, ['state' => Order::STATE_NEW], $where);

        $this->checkoutConnection->beginTransaction();
        $this->checkoutConnection->update($orderTable, ['state' => Order::STATE_PROCESSING], $where);

        try {
            $before = $this->aggregate($reportClass, $table);
        } finally {
            $this->checkoutConnection->commit();
        }
        $after = $this->aggregate($reportClass, $table);

        $this->assertSame($before['stores'] + 1, $after['stores']);
        $this->assertSame($before['total'] + 1, $after['total']);
    }

    /**
     * @return array
     */
    public static function reportDataProvider(): array
    {
        return [
            'created date' => [Createdat::class, 'sales_order_aggregated_created'],
            'updated date' => [Updatedat::class, 'sales_order_aggregated_updated'],
        ];
    }

    /**
     * Refresh the last day and return order counts for individual stores and for all stores together.
     *
     * @param class-string<Createdat> $reportClass
     * @param string $table
     * @return int[]
     */
    private function aggregate(string $reportClass, string $table): array
    {
        Bootstrap::getObjectManager()->create($reportClass)->aggregate(new \DateTime('-1 day'));
        $select = $this->connection->select()->from(
            $this->connection->getTableName($table),
            [
                'stores' => 'COALESCE(SUM(IF(store_id <> 0, orders_count, 0)), 0)',
                'total' => 'COALESCE(SUM(IF(store_id = 0, orders_count, 0)), 0)',
            ]
        );

        return array_map('intval', $this->connection->fetchRow($select));
    }
}
