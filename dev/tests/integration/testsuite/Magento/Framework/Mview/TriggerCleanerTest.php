<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Mview;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Ddl\Trigger;
use Magento\Framework\DB\Ddl\TriggerFactory;
use Magento\Indexer\Test\Fixture\ScheduleMode;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Test removing database triggers that no mview view subscribes to any more.
 */
#[DbIsolation(false)]
class TriggerCleanerTest extends TestCase
{
    private const CUSTOM_TRIGGER = 'trg_test_mview';

    /**
     * @var ResourceConnection
     */
    private $resource;

    /**
     * @var TriggerCleaner
     */
    private $triggerCleaner;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $this->resource = $objectManager->get(ResourceConnection::class);
        $this->triggerCleaner = $objectManager->create(TriggerCleaner::class);
    }

    /**
     * @inheritdoc
     */
    protected function tearDown(): void
    {
        $connection = $this->resource->getConnection();
        foreach ($this->getMviewTriggerNames('newsletter_subscriber') as $triggerName) {
            $connection->dropTrigger($triggerName);
        }
        $connection->dropTrigger(self::CUSTOM_TRIGGER);
    }

    /**
     * Mview triggers of a table that no enabled view subscribes to are removed.
     */
    public function testRemovesMviewTriggersOfTableWithoutSubscription(): void
    {
        foreach ($this->getMviewTriggerNames('newsletter_subscriber') as $event => $triggerName) {
            $this->createTrigger(
                $triggerName,
                'newsletter_subscriber',
                $event,
                'INSERT INTO `removed_view_cl` (`entity_id`) VALUES (1);'
            );
        }

        $this->triggerCleaner->removeTriggers();

        $this->assertEmpty(
            array_intersect(
                $this->getMviewTriggerNames('newsletter_subscriber'),
                $this->getDbTriggerNames('newsletter_subscriber')
            )
        );
    }

    /**
     * A trigger that does not write to a changelog table is kept, even if it is named like an mview trigger.
     */
    public function testKeepsCustomTriggerNamedLikeMviewTrigger(): void
    {
        $triggerName = $this->getMviewTriggerNames('newsletter_subscriber')[Trigger::EVENT_INSERT];
        $this->createTrigger($triggerName, 'newsletter_subscriber', Trigger::EVENT_INSERT);

        $this->triggerCleaner->removeTriggers();

        $this->assertContains($triggerName, $this->getDbTriggerNames('newsletter_subscriber'));
    }

    /**
     * A trigger that mview did not create is kept, also on a table an enabled view subscribes to.
     */
    #[DataFixture(ScheduleMode::class, ['indexer' => 'catalogrule_rule'])]
    public function testKeepsCustomTriggerOfSubscribedTable(): void
    {
        $this->createTrigger(self::CUSTOM_TRIGGER, 'catalogrule', Trigger::EVENT_INSERT);

        $this->triggerCleaner->removeTriggers();

        $this->assertEmpty(
            array_diff(
                [...array_values($this->getMviewTriggerNames('catalogrule')), self::CUSTOM_TRIGGER],
                $this->getDbTriggerNames('catalogrule')
            )
        );
    }

    /**
     * Create a trigger after the given event on the table.
     *
     * @param string $triggerName
     * @param string $table
     * @param string $event
     * @param string $statement
     * @return void
     */
    private function createTrigger(
        string $triggerName,
        string $table,
        string $event,
        string $statement = 'SET @mview_trigger_test = 1;'
    ): void {
        $trigger = Bootstrap::getObjectManager()->create(TriggerFactory::class)->create()
            ->setName($triggerName)
            ->setTime(Trigger::TIME_AFTER)
            ->setEvent($event)
            ->setTable($this->resource->getTableName($table))
            ->addStatement($statement);
        $this->resource->getConnection()->createTrigger($trigger);
    }

    /**
     * Get the names mview gives to the triggers of a table, keyed by event.
     *
     * @param string $table
     * @return string[]
     */
    private function getMviewTriggerNames(string $table): array
    {
        $names = [];
        foreach (Trigger::getListOfEvents() as $event) {
            $names[$event] = strtolower(
                $this->resource->getTriggerName($this->resource->getTableName($table), Trigger::TIME_AFTER, $event)
            );
        }

        return $names;
    }

    /**
     * Get the names of the triggers that exist in the database for a table.
     *
     * @param string $table
     * @return string[]
     */
    private function getDbTriggerNames(string $table): array
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from('information_schema.TRIGGERS', ['TRIGGER_NAME'])
            ->where('TRIGGER_SCHEMA = ?', $this->resource->getSchemaName(ResourceConnection::DEFAULT_CONNECTION))
            ->where('EVENT_OBJECT_TABLE = ?', $this->resource->getTableName($table));

        return $connection->fetchCol($select);
    }
}
