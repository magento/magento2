<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Sales\Model;

use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\DeadlockException;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Adapter\LockWaitException;
use Magento\Framework\DB\DeadlockRecoveryExecutor;
use Magento\Sales\Api\CreditmemoRepositoryInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Api\ShipmentRepositoryInterface;
use Magento\Sales\Exception\CouldNotInvoiceException;
use Magento\Sales\Exception\CouldNotRefundException;
use Magento\Sales\Exception\CouldNotShipException;
use Magento\Sales\Model\Order\Creditmemo\NotifierInterface as RefundNotifier;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Order\Invoice\NotifierInterface as InvoiceNotifier;
use Magento\Sales\Model\Order\InvoiceRepository;
use Magento\Sales\Model\Order\Shipment\NotifierInterface as ShipmentNotifier;
use Magento\Sales\Model\Service\InvoiceService;
use Magento\Sales\Test\Fixture\DocumentRecoveryPayment;
use Magento\Sales\Test\Fixture\OrderDocumentRecovery as OrderFixture;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Inject conflicts after real writes, exercising the production operation and retry boundary.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
#[DbIsolation(false)]
#[DataFixture(ProductFixture::class, ['price' => 50], 'product')]
#[DataFixture(
    OrderFixture::class,
    [
        'customer_is_guest' => true,
        'payment_method' => 'document_recovery',
        'items' => [['sku' => '$product.sku$', 'qty' => 2, 'price' => 50, 'base_price' => 50]],
    ],
    'order'
)]
class DocumentDeadlockRecoveryTest extends TestCase
{
    /**
     * Successful retries at either save boundary for both database exception types.
     *
     * @return array
     */
    public static function recoveries(): array
    {
        $cases = [];
        foreach (self::conflicts() as $key => [$flow, $exception]) {
            foreach ([1, 2] as $failures) {
                foreach (['document', 'order', 'commit'] as $stage) {
                    $cases["$key:$failures:$stage"] = [$flow, $exception, $failures, $stage];
                }
            }
        }
        return $cases;
    }

    /**
     * Operation/exception matrix.
     *
     * @return array
     */
    public static function conflicts(): array
    {
        $cases = [];
        foreach (['invoice', 'ship', 'refund_order', 'refund_invoice'] as $flow) {
            foreach ([DeadlockException::class, LockWaitException::class] as $exception) {
                $cases[$flow . ':' . $exception] = [$flow, $exception];
            }
        }
        return $cases;
    }

    /**
     * All document operations.
     *
     * @return array
     */
    public static function flows(): array
    {
        return array_map(static fn ($flow) => [$flow], ['invoice', 'ship', 'refund_order', 'refund_invoice']);
    }

    /**
     * @return array
     */
    public static function documentQuantities(): array
    {
        $cases = [];
        foreach (self::flows() as [$flow]) {
            foreach ([1, 2] as $quantity) {
                $cases["$flow:$quantity"] = [$flow, $quantity];
            }
        }
        return $cases;
    }

    /**
     * @param string $flow
     * @param string $exceptionClass
     * @param int $failures
     * @param string $stage
     */
    #[DataProvider('recoveries')]
    #[Config('payment/document_recovery/model', DocumentRecoveryPayment::class, 'store')]
    public function testRecoversWithFreshFinancialState(
        string $flow,
        string $exceptionClass,
        int $failures,
        string $stage
    ): void {
        $operation = $this->operation($flow, new $exceptionClass('transient write conflict'), $failures, $stage);
        $id = ($operation['execute'])();
        self::assertGreaterThan(0, (int) $id);
        $attempts = $operation['calls']->$stage;
        self::assertSame($failures + 1, $attempts);
        self::assertSame(1, $operation['calls']->notify);
        self::assertSame(0, $operation['calls']->critical);
        self::assertSame(0, DocumentRecoveryPayment::getCaptureCount());
        self::assertSame(0, DocumentRecoveryPayment::getRefundCount());
        $this->assertPersisted($flow, $operation, 2, 100);
    }

    /**
     * @param string $flow
     * @param string $exceptionClass
     */
    #[DataProvider('conflicts')]
    #[Config('payment/document_recovery/model', DocumentRecoveryPayment::class, 'store')]
    public function testExhaustionPreservesCauseAndRollsBack(string $flow, string $exceptionClass): void
    {
        $fault = new $exceptionClass('exhausted write conflict');
        $operation = $this->operation($flow, $fault, 4, 'document');
        try {
            ($operation['execute'])();
            self::fail('The retry limit must be enforced.');
        } catch (CouldNotInvoiceException|CouldNotShipException|CouldNotRefundException $exception) {
            self::assertInstanceOf($this->errorClass($flow), $exception);
            self::assertSame($fault, $exception->getPrevious());
        }
        self::assertSame(4, $operation['calls']->document);
        self::assertSame(1, $operation['calls']->critical);
        self::assertSame(0, $operation['calls']->notify);
        $this->assertRolledBack($flow, $operation);
        // The same shared repositories must be usable after exhaustion.
        $operation['calls']->failures = 0;
        self::assertGreaterThan(0, (int) ($operation['execute'])());
        $this->assertPersisted($flow, $operation, 2, 100);
    }

    /**
     * @param string $flow
     */
    #[DataProvider('flows')]
    #[Config('payment/document_recovery/model', DocumentRecoveryPayment::class, 'store')]
    public function testNonRetryableSaveFailureIsNotReplayed(string $flow): void
    {
        $fault = new \RuntimeException('permanent write failure');
        $operation = $this->operation($flow, $fault, 1, 'document');
        try {
            ($operation['execute'])();
            self::fail('A non-retryable failure must be surfaced.');
        } catch (CouldNotInvoiceException|CouldNotShipException|CouldNotRefundException $exception) {
            self::assertSame($fault, $exception->getPrevious());
        }
        self::assertSame(1, $operation['calls']->document);
        self::assertSame(1, $operation['calls']->critical);
        self::assertSame(0, $operation['calls']->notify);
        $this->assertRolledBack($flow, $operation);
    }

    /**
     * @param string $flow
     * @param int $quantity
     */
    #[DataProvider('documentQuantities')]
    #[Config('payment/document_recovery/model', DocumentRecoveryPayment::class, 'store')]
    public function testUncontendedAndPartialDocumentsRemainCorrect(string $flow, int $quantity): void
    {
        $operation = $this->operation($flow, new DeadlockException('unused'), 0, 'document', false, $quantity);
        self::assertGreaterThan(0, (int) ($operation['execute'])());
        self::assertSame(1, $operation['calls']->document);
        self::assertSame(1, $operation['calls']->notify);
        $this->assertPersisted($flow, $operation, $quantity, $quantity * 50);
    }

    /**
     * @param string $flow
     */
    #[DataProvider('flows')]
    #[Config('payment/document_recovery/model', DocumentRecoveryPayment::class, 'store')]
    public function testSuccessfulOperationPreservesCachedOrderAndItems(string $flow): void
    {
        $operation = $this->operation($flow, new LockWaitException('unused'), 0, 'document', false, 1);
        $cached = $operation['orderRepository']->get($operation['orderId']);
        $items = $cached->getAllItems();
        self::assertGreaterThan(0, (int) ($operation['execute'])());
        self::assertSame($cached, $operation['orderRepository']->get($operation['orderId']));
        self::assertSame($items, $cached->getAllItems());
        $quantityField = match ($flow) {
            'invoice' => 'qty_invoiced',
            'ship' => 'qty_shipped',
            default => 'qty_refunded',
        };
        self::assertEquals(1, reset($items)->getData($quantityField));
        $this->assertPersisted($flow, $operation, 1, 50);
    }

    /**
     * An outer owner must retry the whole transaction, not an inner document fragment.
     *
     * @param string $flow
     * @param string $exceptionClass
     */
    #[DataProvider('conflicts')]
    #[Config('payment/document_recovery/model', DocumentRecoveryPayment::class, 'store')]
    public function testNestedOperationPropagatesToOuterOwner(string $flow, string $exceptionClass): void
    {
        $operation = $this->operation($flow, new $exceptionClass('nested write conflict'), 1, 'document');
        $resource = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        $connection = $resource->getConnection('sales');
        $attempts = 0;
        (new DeadlockRecoveryExecutor(4, 0))->execute(
            $connection,
            function () use ($operation, $resource, $connection, &$attempts) {
                $attempts++;
                $connection->insert($resource->getTableName('sales_order_status_history'), [
                    'parent_id' => $operation['orderId'],
                    'status' => Order::STATE_PROCESSING,
                    'comment' => 'outer recovery marker',
                ]);
                ($operation['execute'])();
                self::assertSame(0, $operation['calls']->notify);
            },
            []
        );
        self::assertSame(2, $attempts);
        self::assertSame(1, $operation['calls']->notify);
        self::assertSame(0, $operation['calls']->critical);
        self::assertSame(1, (int) $connection->fetchOne(
            $connection->select()->from($resource->getTableName('sales_order_status_history'), 'COUNT(*)')
                ->where('parent_id = ?', $operation['orderId'])->where('comment = ?', 'outer recovery marker')
        ));
        $this->assertPersisted($flow, $operation, 2, 100);
    }

    /**
     * A provider call is not repeated after a save failure.
     *
     * @return array
     */
    public static function onlineConflicts(): array
    {
        return array_filter(self::conflicts(), static fn ($case) => in_array($case[0], ['invoice', 'refund_invoice']));
    }

    /**
     * Online errors during persistence or the final commit must not replay the provider call.
     *
     * @return array
     */
    public static function onlineFailures(): array
    {
        $cases = [];
        foreach (self::onlineConflicts() as $key => $case) {
            foreach (['document', 'commit'] as $stage) {
                $cases["$key:$stage"] = [...$case, $stage];
            }
        }
        return $cases;
    }

    /**
     * @param string $flow
     * @param string $exceptionClass
     * @param string $stage
     */
    #[DataProvider('onlineFailures')]
    #[Config('payment/document_recovery/model', DocumentRecoveryPayment::class, 'store')]
    public function testOnlinePaymentIsNotReplayedAfterSaveFailure(
        string $flow,
        string $exceptionClass,
        string $stage
    ): void {
        $fault = new $exceptionClass('failure after payment');
        $operation = $this->operation($flow, $fault, 1, $stage, true);
        try {
            ($operation['execute'])();
            self::fail('An online payment must not be automatically replayed.');
        } catch (CouldNotInvoiceException|CouldNotRefundException $exception) {
            self::assertSame($fault, $exception->getPrevious());
        }
        self::assertSame(1, $flow === 'invoice' ? DocumentRecoveryPayment::getCaptureCount()
            : DocumentRecoveryPayment::getRefundCount());
        self::assertSame(1, $operation['calls']->document);
        self::assertSame(0, $operation['calls']->notify);
        $this->assertRolledBack($flow, $operation);
    }

    /**
     * @param string $flow
     */
    #[DataProvider('flows')]
    #[Config('payment/document_recovery/model', DocumentRecoveryPayment::class, 'store')]
    public function testValidationFailureIsNotRetried(string $flow): void
    {
        $operation = $this->operation($flow, new DeadlockException('unused'), 1, 'document');
        $order = $operation['orderRepository']->get($operation['orderId']);
        $order->setState(Order::STATE_CANCELED)->setStatus(Order::STATE_CANCELED);
        $operation['orderRepository']->save($order);
        try {
            ($operation['execute'])();
            self::fail('Invalid requested quantities must fail validation.');
        } catch (\Magento\Sales\Exception\DocumentValidationException $exception) {
            self::assertNotEmpty($exception->getMessage());
        }
        self::assertSame(0, $operation['calls']->document);
        self::assertSame(0, $operation['calls']->critical);
        self::assertSame(0, $operation['calls']->notify);
        $this->assertRolledBack($flow, $operation);
    }

    /**
     * @param string $flow
     */
    #[DataProvider('flows')]
    #[Config('payment/document_recovery/model', DocumentRecoveryPayment::class, 'store')]
    public function testOuterRollbackDropsNotification(string $flow): void
    {
        $operation = $this->operation($flow, new DeadlockException('unused'), 0, 'document');
        $connection = Bootstrap::getObjectManager()->get(ResourceConnection::class)->getConnection('sales');
        $connection->beginTransaction();
        try {
            ($operation['execute'])();
            self::assertSame(0, $operation['calls']->notify);
        } finally {
            $connection->rollBack();
        }
        self::assertSame(0, $operation['calls']->notify);
        $this->assertRolledBack($flow, $operation);
    }

    /**
     * @param string $flow
     * @param string $exceptionClass
     */
    #[DataProvider('onlineConflicts')]
    #[Config('payment/document_recovery/model', DocumentRecoveryPayment::class, 'store')]
    public function testLockConflictBeforeOnlinePaymentCanStillRecover(string $flow, string $exceptionClass): void
    {
        $operation = $this->operation($flow, new $exceptionClass('lock conflict'), 1, 'lock', true);
        self::assertGreaterThan(0, (int) ($operation['execute'])());
        self::assertSame(2, $operation['calls']->lock);
        self::assertSame(1, $flow === 'invoice' ? DocumentRecoveryPayment::getCaptureCount()
            : DocumentRecoveryPayment::getRefundCount());
        self::assertSame(1, $operation['calls']->notify);
        $this->assertPersisted($flow, $operation, 2, 100);
    }

    /**
     * @return array
     */
    public static function onlineFlows(): array
    {
        return [['invoice'], ['refund_invoice']];
    }

    /**
     * @param string $flow
     */
    #[DataProvider('onlineFlows')]
    #[Config('payment/document_recovery/model', DocumentRecoveryPayment::class, 'store')]
    public function testUncontendedOnlinePaymentCallsProviderOnce(string $flow): void
    {
        $operation = $this->operation($flow, new DeadlockException('unused'), 0, 'document', true);
        self::assertGreaterThan(0, (int) ($operation['execute'])());
        self::assertSame(1, $flow === 'invoice' ? DocumentRecoveryPayment::getCaptureCount()
            : DocumentRecoveryPayment::getRefundCount());
        self::assertSame(1, $operation['calls']->notify);
        $this->assertPersisted($flow, $operation, 2, 100);
    }

    /**
     * Existing callers may capture or refund within an outer transaction.
     *
     * @param string $flow
     */
    #[DataProvider('onlineFlows')]
    #[Config('payment/document_recovery/model', DocumentRecoveryPayment::class, 'store')]
    public function testNestedOnlinePaymentCommitsAndNotifiesOnce(string $flow): void
    {
        $operation = $this->operation($flow, new DeadlockException('unused'), 0, 'document', true);
        $connection = Bootstrap::getObjectManager()->get(ResourceConnection::class)->getConnection('sales');
        $connection->beginTransaction();
        try {
            self::assertGreaterThan(0, (int) ($operation['execute'])());
            self::assertSame(0, $operation['calls']->notify);
            $connection->commit();
        } finally {
            if ($connection->getTransactionLevel() > 0) {
                $connection->rollBack();
            }
        }
        self::assertSame(1, $flow === 'invoice' ? DocumentRecoveryPayment::getCaptureCount()
            : DocumentRecoveryPayment::getRefundCount());
        self::assertSame(1, $operation['calls']->notify);
        $this->assertPersisted($flow, $operation, 2, 100);
    }

    /**
     * A retrying outer owner must not replay an online payment after a write conflict.
     *
     * @param string $flow
     * @param string $exceptionClass
     */
    #[DataProvider('onlineConflicts')]
    #[Config('payment/document_recovery/model', DocumentRecoveryPayment::class, 'store')]
    public function testNestedOnlinePaymentFailureIsNotReplayed(string $flow, string $exceptionClass): void
    {
        $fault = new $exceptionClass('nested conflict after payment');
        $operation = $this->operation($flow, $fault, 1, 'document', true);
        $connection = Bootstrap::getObjectManager()->get(ResourceConnection::class)->getConnection('sales');
        $attempts = 0;
        try {
            (new DeadlockRecoveryExecutor(4, 0))->execute(
                $connection,
                function () use ($operation, &$attempts) {
                    $attempts++;
                    return ($operation['execute'])();
                },
                []
            );
            self::fail('The outer transaction must not replay an online payment.');
        } catch (CouldNotInvoiceException|CouldNotRefundException $exception) {
            self::assertSame($fault, $exception->getPrevious());
        }
        self::assertSame(1, $attempts);
        self::assertSame(1, $flow === 'invoice' ? DocumentRecoveryPayment::getCaptureCount()
            : DocumentRecoveryPayment::getRefundCount());
        self::assertSame(0, $operation['calls']->notify);
        $this->assertRolledBack($flow, $operation);
    }

    /**
     * Scenario: Shipment persistence captures an invoice before a later outer order-save deadlock.
     * Expected: The completed capture prevents shipment replay and both documents roll back without notification.
     */
    #[Config('payment/document_recovery/model', DocumentRecoveryPayment::class, 'store')]
    public function testShipmentOrderSaveConflictDoesNotReplaySuccessfulNestedCapture(): void
    {
        $fault = new DeadlockException('outer order-save conflict after nested capture');
        $invoice = $this->operation('invoice', $fault, 0, 'document', true);
        $shipment = $this->operation(
            'ship',
            $fault,
            1,
            'order',
            afterDocumentSave: static function () use ($invoice) {
                self::assertGreaterThan(0, (int) ($invoice['execute'])());
                self::assertSame(0, $invoice['calls']->notify);
            }
        );
        $failure = null;
        try {
            ($shipment['execute'])();
        } catch (CouldNotShipException $exception) {
            $failure = $exception;
        }

        self::assertSame(
            1,
            DocumentRecoveryPayment::getCaptureCount(),
            'A successful nested capture must not be replayed after an outer order-save conflict.'
        );
        self::assertSame(1, $shipment['calls']->order);
        self::assertInstanceOf(CouldNotShipException::class, $failure);
        self::assertSame($fault, $failure->getPrevious());
        self::assertSame(0, $invoice['calls']->notify);
        self::assertSame(0, $shipment['calls']->notify);
        $this->assertRolledBack('invoice', $invoice);
        $this->assertRolledBack('ship', $shipment);
    }

    /**
     * Scenario: A shipment observer registers an online invoice directly, without InvoiceOrder.
     * Expected: The provider call itself prevents replay of the shipment after a later order-save deadlock.
     */
    #[Config('payment/document_recovery/model', DocumentRecoveryPayment::class, 'store')]
    public function testShipmentOrderSaveConflictDoesNotReplayDirectObserverCapture(): void
    {
        $fault = new DeadlockException('outer order-save conflict after direct capture');
        $orderId = (int) DataFixtureStorageManager::getStorage()->get('order')->getEntityId();
        $shipment = $this->operation(
            'ship',
            $fault,
            1,
            'order',
            afterDocumentSave: static function () use ($orderId) {
                $om = Bootstrap::getObjectManager();
                $order = $om->get(OrderRepositoryInterface::class)->get($orderId);
                $invoice = $om->get(InvoiceService::class)->prepareInvoice($order);
                $invoice->setRequestedCaptureCase(Invoice::CAPTURE_ONLINE);
                $invoice->register();
                $om->get(InvoiceRepository::class)->save($invoice);
            }
        );
        $failure = null;
        try {
            ($shipment['execute'])();
        } catch (CouldNotShipException $exception) {
            $failure = $exception;
        }

        self::assertSame(1, DocumentRecoveryPayment::getCaptureCount());
        self::assertSame(1, $shipment['calls']->order);
        self::assertInstanceOf(CouldNotShipException::class, $failure);
        self::assertSame($fault, $failure->getPrevious());
        self::assertSame(0, $shipment['calls']->notify);
        $this->assertRolledBack('invoice', $shipment);
        $this->assertRolledBack('ship', $shipment);
    }

    /**
     * Build real services with repository decorators that inject failures after persistence.
     *
     * @param string $flow
     * @param \Exception $fault
     * @param int $failures
     * @param string $stage
     * @param bool $online
     * @param int|null $quantity
     * @param callable|null $afterDocumentSave
     * @return array
     * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
     * @SuppressWarnings(PHPMD.ExcessiveParameterList)
     */
    private function operation(
        string $flow,
        \Exception $fault,
        int $failures,
        string $stage,
        bool $online = false,
        ?int $quantity = null,
        ?callable $afterDocumentSave = null
    ): array {
        $om = Bootstrap::getObjectManager();
        $resource = $om->get(ResourceConnection::class);
        $connection = $resource->getConnection('sales');
        self::assertSame(0, $connection->getTransactionLevel());
        $order = DataFixtureStorageManager::getStorage()->get('order');
        $orderId = (int) $order->getEntityId();
        $realOrderRepository = $om->get(OrderRepositoryInterface::class);
        $realOrderRepository->removeFromRegistry($orderId);
        $invoiceId = str_starts_with($flow, 'refund')
            ? (int) $om->create(InvoiceOrder::class)->execute($orderId)
            : null;
        DocumentRecoveryPayment::resetCalls();
        $calls = (object) ['document' => 0, 'order' => 0, 'notify' => 0, 'critical' => 0,
            'commit' => 0, 'lock' => 0, 'failures' => $failures];
        $operationResource = in_array($stage, ['commit', 'lock'], true)
            ? $this->faultResource($resource, $calls, $fault, $stage) : $resource;
        [$serviceType, $documentType, $documentArgument, $notifierType, $notifierArgument, $itemType]
            = $this->flowTypes($flow);
        $orderRepository = $this->getMockBuilder(OrderRepository::class)->disableOriginalConstructor()
            ->onlyMethods(['get', 'save', 'removeFromRegistry'])->getMock();
        $orderRepository->method('get')->willReturnCallback($realOrderRepository->get(...));
        $orderRepository->method('removeFromRegistry')->willReturnCallback(
            $realOrderRepository->removeFromRegistry(...)
        );
        $orderRepository->method('save')->willReturnCallback(
            static function ($entity) use ($realOrderRepository, $calls, $fault, $stage) {
                $result = $realOrderRepository->save($entity);
                if (++$calls->order <= $calls->failures && $stage === 'order') {
                    throw $fault;
                }
                return $result;
            }
        );
        $realDocumentRepository = $om->create($documentType);
        $documentRepository = $this->documentRepository($documentType);
        $documentRepository->method('save')->willReturnCallback(
            static function ($entity) use ($realDocumentRepository, $calls, $fault, $stage, $afterDocumentSave) {
                $result = $realDocumentRepository->save($entity);
                if ($afterDocumentSave !== null) {
                    $afterDocumentSave();
                }
                if (++$calls->document <= $calls->failures && $stage === 'document') {
                    throw $fault;
                }
                return $result;
            }
        );
        $notifier = $this->createMock($notifierType);
        $notifier->method('notify')->willReturnCallback(static function () use ($calls, $connection) {
            self::assertSame(0, $connection->getTransactionLevel());
            $calls->notify++;
        });
        $logger = $this->createMock(LoggerInterface::class);
        $logger->method('critical')->willReturnCallback(static function () use ($calls) {
            $calls->critical++;
        });
        $realInvoiceRepository = $om->get(InvoiceRepository::class);
        $arguments = [
            'orderRepository' => $orderRepository,
            'resourceConnection' => $operationResource,
            'orderMutex' => new OrderMutex($operationResource, new DeadlockRecoveryExecutor(4, 0)),
            'logger' => $logger,
            $documentArgument => $documentRepository,
            $notifierArgument => $notifier,
        ];
        if ($flow === 'refund_invoice') {
            $arguments['invoiceRepository'] = $realInvoiceRepository;
        }
        $service = $om->create($serviceType, $arguments);
        $items = $this->items($quantity, $itemType, $order);
        $executeArguments = $this->executeArguments($flow, $orderId, $invoiceId, $online, $items);
        return [
            'execute' => static fn () => $service->execute(...$executeArguments),
            'calls' => $calls,
            'orderId' => $orderId,
            'invoiceId' => $invoiceId,
            'orderRepository' => $realOrderRepository,
            'invoiceRepository' => $realInvoiceRepository,
            'online' => $online,
        ];
    }

    /**
     * @param string $flow
     * @param int $orderId
     * @param int|null $invoiceId
     * @param bool $online
     * @param array $items
     * @return array
     */
    private function executeArguments(
        string $flow,
        int $orderId,
        ?int $invoiceId,
        bool $online,
        array $items
    ): array {
        return match ($flow) {
            'invoice' => [$orderId, $online, $items, true],
            'ship', 'refund_order' => [$orderId, $items, true],
            default => [$invoiceId, $items, $online, true],
        };
    }

    /**
     * @param string $type
     * @return \PHPUnit\Framework\MockObject\MockObject
     */
    private function documentRepository(string $type): \PHPUnit\Framework\MockObject\MockObject
    {
        return interface_exists($type)
            ? $this->createMock($type)
            : $this->getMockBuilder($type)->disableOriginalConstructor()->onlyMethods(['save'])->getMock();
    }

    /**
     * @param int|null $quantity
     * @param string $itemType
     * @param Order $order
     * @return array
     */
    private function items(?int $quantity, string $itemType, Order $order): array
    {
        if ($quantity === null) {
            return [];
        }
        $item = Bootstrap::getObjectManager()->create($itemType);
        $item->setOrderItemId($order->getAllItems()[0]->getId());
        $item->setQty($quantity);
        return [$item];
    }

    /**
     * @param string $flow
     * @return array
     */
    private function flowTypes(string $flow): array
    {
        return match ($flow) {
            'invoice' => [InvoiceOrder::class, InvoiceRepository::class, 'invoiceRepository',
                InvoiceNotifier::class, 'notifierInterface', Order\Invoice\ItemCreation::class],
            'ship' => [ShipOrder::class, ShipmentRepositoryInterface::class, 'shipmentRepository',
                ShipmentNotifier::class, 'notifierInterface', Order\Shipment\ItemCreation::class],
            'refund_order' => [RefundOrder::class, CreditmemoRepositoryInterface::class, 'creditmemoRepository',
                RefundNotifier::class, 'notifier', Order\Creditmemo\ItemCreation::class],
            'refund_invoice' => [RefundInvoice::class, CreditmemoRepositoryInterface::class, 'creditmemoRepository',
                RefundNotifier::class, 'notifier', Order\Creditmemo\ItemCreation::class],
        };
    }

    /**
     * Decorate the owned transaction's lock/commit; resource-model saves still use the real adapter.
     *
     * @param ResourceConnection $resource
     * @param \stdClass $calls
     * @param \Exception $fault
     * @param string $stage
     * @return ResourceConnection
     */
    private function faultResource(
        ResourceConnection $resource,
        \stdClass $calls,
        \Exception $fault,
        string $stage
    ): ResourceConnection {
        $connection = $resource->getConnection('sales');
        $decorated = $this->createMock(AdapterInterface::class);
        foreach (['beginTransaction', 'rollBack', 'select', 'getTransactionLevel'] as $method) {
            $decorated->method($method)->willReturnCallback($connection->$method(...));
        }
        $decorated->method('query')->willReturnCallback(static function (...$args) use (
            $connection,
            $calls,
            $fault,
            $stage
        ) {
            if (++$calls->lock <= $calls->failures && $stage === 'lock') {
                throw $fault;
            }
            return $connection->query(...$args);
        });
        $decorated->method('commit')->willReturnCallback(static function () use ($connection, $calls, $fault, $stage) {
            if (++$calls->commit <= $calls->failures && $stage === 'commit') {
                throw $fault;
            }
            return $connection->commit();
        });
        $result = $this->createMock(ResourceConnection::class);
        $result->method('getConnection')->willReturn($decorated);
        $result->method('getTableName')->willReturnCallback($resource->getTableName(...));
        return $result;
    }

    /**
     * Verify persisted quantity, money and existing invoice state, not just successful execution.
     *
     * @param string $flow
     * @param array $operation
     * @param int $quantity
     * @param int $total
     */
    private function assertPersisted(string $flow, array $operation, int $quantity, int $total): void
    {
        $resource = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        $connection = $resource->getConnection('sales');
        self::assertSame(0, $connection->getTransactionLevel());
        $table = $this->table($flow);
        $documents = $connection->fetchAll(
            $connection->select()->from($resource->getTableName($table))
                ->where('order_id = ?', $operation['orderId'])
        );
        self::assertCount(1, $documents);
        self::assertSame((float) $quantity, (float) $connection->fetchOne(
            $connection->select()->from($resource->getTableName($table . '_item'), 'SUM(qty)')
                ->where('parent_id = ?', $documents[0]['entity_id'])
        ));
        $order = $operation['orderRepository']->get($operation['orderId']);
        $quantityField = match ($flow) {
            'invoice' => 'qty_invoiced',
            'ship' => 'qty_shipped',
            default => 'qty_refunded',
        };
        self::assertSame((float) $quantity, (float) $order->getAllItems()[0]->getData($quantityField));
        self::assertNotNull($order->getExtensionAttributes()->getShippingAssignments());
        if ($flow !== 'ship') {
            self::assertSame((float) $total, (float) $documents[0]['grand_total']);
            self::assertSame((float) $total, (float) $documents[0]['base_grand_total']);
            $orderTotal = $flow === 'invoice' ? $order->getTotalInvoiced() : $order->getTotalRefunded();
            self::assertSame((float) $total, (float) $orderTotal);
            $paymentTotal = $flow === 'invoice' ? $order->getPayment()->getAmountPaid()
                : $order->getPayment()->getAmountRefunded();
            self::assertSame((float) $total, (float) $paymentTotal);
        }
        if ($flow === 'refund_invoice') {
            $invoice = $operation['invoiceRepository']->get($operation['invoiceId']);
            if (!$operation['online']) {
                self::assertSame((float) $total, (float) $invoice->getBaseTotalRefunded());
                self::assertTrue((bool) $invoice->getIsUsedForRefund());
            }
            self::assertSame(100.0, (float) $invoice->getBaseGrandTotal());
            self::assertSame(2.0, (float) $invoice->getItemsCollection()->getFirstItem()->getQty());
        }
    }

    /**
     * @param string $flow
     * @param array $operation
     */
    private function assertRolledBack(string $flow, array $operation): void
    {
        $resource = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        $connection = $resource->getConnection('sales');
        self::assertSame(0, $connection->getTransactionLevel());
        self::assertSame(0, (int) $connection->fetchOne(
            $connection->select()->from($resource->getTableName($this->table($flow)), 'COUNT(*)')
                ->where('order_id = ?', $operation['orderId'])
        ));
        $operation['orderRepository']->removeFromRegistry($operation['orderId']);
        $order = $operation['orderRepository']->get($operation['orderId']);
        self::assertSame(0.0, (float) $order->getData($flow === 'invoice' ? 'total_invoiced' : 'total_refunded'));
        $field = match ($flow) {
            'invoice' => 'qty_invoiced',
            'ship' => 'qty_shipped',
            default => 'qty_refunded',
        };
        self::assertSame(0.0, (float) $order->getAllItems()[0]->getData($field));
        if ($flow === 'refund_invoice') {
            $operation['invoiceRepository']->removeFromRegistry($operation['invoiceId']);
            self::assertSame(0.0, (float) $operation['invoiceRepository']->get($operation['invoiceId'])
                ->getBaseTotalRefunded());
        }
    }

    /**
     * @param string $flow
     * @return string
     */
    private function table(string $flow): string
    {
        return match ($flow) {
            'invoice' => 'sales_invoice',
            'ship' => 'sales_shipment',
            default => 'sales_creditmemo',
        };
    }

    /**
     * @param string $flow
     * @return string
     */
    private function errorClass(string $flow): string
    {
        return match ($flow) {
            'invoice' => CouldNotInvoiceException::class,
            'ship' => CouldNotShipException::class,
            default => CouldNotRefundException::class,
        };
    }
}
