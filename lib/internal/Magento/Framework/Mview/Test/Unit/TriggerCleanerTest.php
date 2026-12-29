<?php

/**
 * Copyright 2022 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Mview\Test\Unit;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Ddl\Trigger;
use Magento\Framework\DB\Select;
use Magento\Framework\Mview\TriggerCleaner;
use Magento\Framework\Mview\View;
use Magento\Framework\Mview\View\CollectionFactory;
use Magento\Framework\Mview\View\CollectionInterface;
use Magento\Framework\Mview\View\Subscription;
use Magento\Framework\Mview\ViewFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * test Mview TriggerCleaner functionality
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class TriggerCleanerTest extends TestCase
{
    /**
     * @var View
     */
    private $model;

    /**
     * @var MockObject|CollectionFactory
     */
    private $viewCollectionFactory;

    /**
     * @var MockObject|ResourceConnection
     */
    private $resource;

    /**
     * @var MockObject|ViewFactory
     */
    private $viewFactory;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->resource = $this->createMock(ResourceConnection::class);
        $this->viewCollectionFactory = $this->getMockBuilder(CollectionFactory::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['create'])
            ->getMock();
        $this->viewFactory = $this->createMock(ViewFactory::class);
        $this->model = new TriggerCleaner(
            $this->viewCollectionFactory,
            $this->resource,
            $this->viewFactory
        );
    }

    /**
     * Test triggers aren't recreated if their action statements are unchanged
     *
     * @return void
     */
    public function testRemoveTriggersNoChanges(): void
    {
        $DBTriggers = [
            'trg_catalog_category_entity_int_after_insert' => [
                'TRIGGER_NAME' => 'trg_catalog_category_entity_int_after_insert',
                'ACTION_STATEMENT' => 'BEGIN statement; END',
                'EVENT_OBJECT_TABLE' => 'catalog_category_entity_int'
            ]
        ];

        $connectionMock = $this->getConnectionMock();
        $connectionMock->expects($this->once())
            ->method('fetchAssoc')
            ->willReturn($DBTriggers);

        $this->resource->expects($this->once())->method('getConnection')->willReturn($connectionMock);

        $triggerMock = $this->getMockBuilder(Trigger::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getName', 'getStatements'])
            ->getMock();
        $triggerMock->expects($this->atLeastOnce())
            ->method('getName')
            ->willReturn('trg_catalog_category_entity_int_after_insert');
        $triggerMock->expects($this->once())->method('getStatements')->willReturn(['statement;']);

        $subscriptionMock = $this->createMock(Subscription::class);
        $subscriptionMock->expects($this->once())->method('getTriggers')->willReturn([$triggerMock]);
        $subscriptionMock->expects($this->once())->method('create')->willReturn($subscriptionMock);

        $viewMock = $this->createMock(View::class);
        $viewMock->expects($this->once())
            ->method('getSubscriptions')
            ->willReturn(['subscriptionConfig' => []]);
        $viewMock->expects($this->once())->method('initSubscriptionInstance')->willReturn($subscriptionMock);

        $viewCollectionMock = $this->createMock(CollectionInterface::class);
        $viewCollectionMock->expects($this->once())->method('getViewsByStateMode')->willReturn([$viewMock]);

        $this->viewCollectionFactory->expects($this->once())->method('create')->willReturn($viewCollectionMock);

        $subscriptionMock->expects($this->never())->method('saveTrigger');
        $viewMock->expects($this->never())->method('unsubscribe');
        $this->model->removeTriggers();
    }

    public function testRemoveTriggersWithStaleStatements(): void
    {
        $DBTriggers = [
            'trg_catalog_category_entity_int_after_insert' => [
                'TRIGGER_NAME' => 'trg_catalog_category_entity_int_after_insert',
                'ACTION_STATEMENT' => 'BEGIN statement; stale_statement; END',
                'EVENT_OBJECT_TABLE' => 'catalog_category_entity_int'
            ]
        ];

        $connectionMock = $this->getConnectionMock();
        $connectionMock->expects($this->once())
            ->method('fetchAssoc')
            ->willReturn($DBTriggers);

        $this->resource->expects($this->once())->method('getConnection')->willReturn($connectionMock);

        $triggerMock = $this->getMockBuilder(Trigger::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getName', 'getStatements'])
            ->getMock();
        $triggerMock->expects($this->atLeastOnce())
            ->method('getName')
            ->willReturn('trg_catalog_category_entity_int_after_insert');
        $triggerMock->expects($this->once())->method('getStatements')->willReturn(['statement;']);

        $subscriptionMock = $this->createMock(Subscription::class);
        $subscriptionMock->expects($this->once())->method('getTriggers')->willReturn([$triggerMock]);
        $subscriptionMock->expects($this->once())->method('create')->willReturn($subscriptionMock);
        $subscriptionMock->expects($this->once())->method('saveTrigger')->with($triggerMock);

        $viewMock = $this->createMock(View::class);
        $viewMock->expects($this->once())
            ->method('getSubscriptions')
            ->willReturn(['subscriptionConfig' => []]);
        $viewMock->expects($this->once())->method('initSubscriptionInstance')->willReturn($subscriptionMock);
        $viewMock->expects($this->never())->method('unsubscribe');

        $viewCollectionMock = $this->createMock(CollectionInterface::class);
        $viewCollectionMock->expects($this->once())->method('getViewsByStateMode')->willReturn([$viewMock]);

        $this->viewCollectionFactory->expects($this->once())->method('create')->willReturn($viewCollectionMock);

        $this->model->removeTriggers();
    }

    public function testRemoveTriggersNotLinked(): void
    {
        $DBTriggers = [
            'trg_catalog_category_entity_int_after_insert' => [
                'TRIGGER_NAME' => 'trg_catalog_category_entity_int_after_insert',
                'ACTION_STATEMENT' => 'BEGIN statement; END',
                'EVENT_OBJECT_TABLE' => 'catalog_category_entity_int'
            ],
            'not_linked_trg_catalog_category_entity_int_after_insert' => [
                'TRIGGER_NAME' => 'trg_catalog_category_entity_int_after_insert',
                'ACTION_STATEMENT' => 'BEGIN INSERT INTO `old_view_cl` (`entity_id`) VALUES (NEW.`entity_id`); END',
                'EVENT_OBJECT_TABLE' => 'catalog_category_entity_int'
            ],
            'custom name, writes to a changelog table' => [
                'TRIGGER_NAME' => 'trg_custom',
                'ACTION_STATEMENT' => 'BEGIN INSERT INTO `old_view_cl` (`entity_id`) VALUES (NEW.`entity_id`); END',
                'EVENT_OBJECT_TABLE' => 'catalog_category_entity_int'
            ],
            'mview name, does not write to a changelog table' => [
                'TRIGGER_NAME' => 'trg_custom_table_after_insert',
                'ACTION_STATEMENT' => 'BEGIN statement; END',
                'EVENT_OBJECT_TABLE' => 'custom_table'
            ]
        ];

        $connectionMock = $this->getConnectionMock();
        $connectionMock->expects($this->once())
            ->method('fetchAssoc')
            ->willReturn($DBTriggers);

        $connectionMock->expects($this->once())
            ->method('dropTrigger')
            ->with('trg_catalog_category_entity_int_after_insert');

        $this->resource->method('getConnection')->willReturn($connectionMock);
        $this->resource->method('getTriggerName')
            ->willReturnCallback(fn ($table, $time, $event) => 'trg_' . $table . '_' . $time . '_' . $event);
        $this->resource->method('getTableName')->willReturnArgument(0);
        $connectionMock->method('getTables')->willReturn(['mview_state']);

        $triggerMock = $this->getMockBuilder(Trigger::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['getName', 'getStatements'])
            ->getMock();
        $triggerMock->expects($this->atLeastOnce())
            ->method('getName')
            ->willReturn('trg_catalog_category_entity_int_after_insert');
        $triggerMock->expects($this->once())->method('getStatements')->willReturn(['statement;']);

        $subscriptionMock = $this->createMock(Subscription::class);
        $subscriptionMock->expects($this->once())->method('getTriggers')->willReturn([$triggerMock]);
        $subscriptionMock->expects($this->once())->method('create')->willReturn($subscriptionMock);

        $viewMock = $this->createMock(View::class);
        $viewMock->expects($this->once())
            ->method('getSubscriptions')
            ->willReturn(['subscriptionConfig' => []]);
        $viewMock->expects($this->once())->method('initSubscriptionInstance')->willReturn($subscriptionMock);

        $viewCollectionMock = $this->createMock(CollectionInterface::class);
        $viewCollectionMock->expects($this->once())->method('getViewsByStateMode')->willReturn([$viewMock]);

        $this->viewCollectionFactory->expects($this->once())->method('create')->willReturn($viewCollectionMock);

        $subscriptionMock->expects($this->never())->method('saveTrigger');
        $viewMock->expects($this->never())->method('unsubscribe');
        $this->model->removeTriggers();
    }

    /**
     * Triggers of other installations in the same database are kept, whichever of them has a table prefix.
     *
     * @param string $ownPrefix
     * @param string $removedTrigger
     */
    #[DataProvider('ownPrefixProvider')]
    public function testKeepsTriggersOfOtherInstallations(string $ownPrefix, string $removedTrigger): void
    {
        $dbTriggers = [];
        foreach (['cms_page', 'b_cms_page', 'b_c_cms_page'] as $table) {
            $dbTriggers["trg_{$table}_after_insert"] = [
                'TRIGGER_NAME' => "trg_{$table}_after_insert",
                'ACTION_STATEMENT' => 'BEGIN INSERT INTO `old_view_cl` (`entity_id`) VALUES (NEW.`page_id`); END',
                'EVENT_OBJECT_TABLE' => $table
            ];
        }
        $connectionMock = $this->getConnectionMock();
        $connectionMock->method('fetchAssoc')->willReturn($dbTriggers);
        $connectionMock->expects($this->once())
            ->method('getTables')
            ->with('%mview\_state')
            ->willReturn(['b_c_mview_state', 'b_mview_state', 'mview_state']);
        $connectionMock->expects($this->once())->method('dropTrigger')->with($removedTrigger);

        $this->resource->method('getConnection')->willReturn($connectionMock);
        $this->resource->method('getTriggerName')
            ->willReturnCallback(fn ($table, $time, $event) => 'trg_' . $table . '_' . $time . '_' . $event);
        $this->resource->method('getTableName')->willReturnCallback(fn ($table) => $ownPrefix . $table);

        $viewCollectionMock = $this->createMock(CollectionInterface::class);
        $viewCollectionMock->method('getViewsByStateMode')->willReturn([]);
        $this->viewCollectionFactory->method('create')->willReturn($viewCollectionMock);

        $this->model->removeTriggers();
    }

    /**
     * @return array
     */
    public static function ownPrefixProvider(): array
    {
        return [
            'no prefix' => ['', 'trg_cms_page_after_insert'],
            'prefix' => ['b_', 'trg_b_cms_page_after_insert'],
            'prefix that starts with the prefix of another installation' => ['b_c_', 'trg_b_c_cms_page_after_insert'],
        ];
    }

    /**
     * Prepare connection mock
     *
     * @return AdapterInterface|MockObject
     */
    private function getConnectionMock()
    {
        $selectMock = $this->createMock(Select::class);

        $selectMock->expects($this->once())
            ->method('from')
            ->willReturn($selectMock);

        $selectMock->expects($this->once())
            ->method('where');

        $connectionMock = $this->createMock(AdapterInterface::class);

        $connectionMock->expects($this->once())
            ->method('select')
            ->willReturn($selectMock);

        return $connectionMock;
    }
}
