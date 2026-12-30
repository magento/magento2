<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Mview;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Ddl\Table;
use Magento\Framework\DB\Ddl\Trigger;
use Magento\Framework\DB\Ddl\TriggerFactory;
use Magento\Framework\Mview\View\StateInterface;
use Magento\Indexer\Test\Fixture\ScheduleMode;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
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
     *
     * @param string $insert
     */
    #[DataProvider('changelogInsertProvider')]
    public function testRemovesMviewTriggersOfTableWithoutSubscription(string $insert): void
    {
        foreach ($this->getMviewTriggerNames('newsletter_subscriber') as $event => $triggerName) {
            $this->createTrigger(
                $triggerName,
                'newsletter_subscriber',
                $event,
                $insert . ' `removed_view_cl` (`entity_id`) VALUES (1);'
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
     * @return array
     */
    public static function changelogInsertProvider(): array
    {
        return [
            'current' => ['INSERT INTO'],
            'before Magento 2.4.9' => ['INSERT IGNORE INTO'],
            'after comments and strings' => ["SET @a = 'it''s', @b = \"\\\"\"; /* ' */ -- '\n# \"\nINSERT INTO"],
            'after a name with a quote' => ["SET @`it's` = 1; INSERT INTO"],
        ];
    }

    /**
     * A trigger that mview did not create is kept, even if it is named like one and its table has leftover ones.
     *
     * @param string $statement
     */
    #[DataProvider('customStatementProvider')]
    public function testKeepsCustomTriggerNamedLikeMviewTrigger(string $statement): void
    {
        $triggerNames = $this->getMviewTriggerNames('newsletter_subscriber');
        foreach ($triggerNames as $event => $triggerName) {
            $this->createTrigger(
                $triggerName,
                'newsletter_subscriber',
                $event,
                $event === Trigger::EVENT_UPDATE
                    ? $statement
                    : 'INSERT INTO `removed_view_cl` (`entity_id`) VALUES (1);'
            );
        }

        $this->triggerCleaner->removeTriggers();

        $this->assertSame(
            [$triggerNames[Trigger::EVENT_UPDATE]],
            $this->getDbTriggerNames('newsletter_subscriber')
        );
    }

    /**
     * @return array
     */
    public static function customStatementProvider(): array
    {
        $insert = 'INSERT INTO `removed_view_cl` (`entity_id`) VALUES (1);';

        return [
            'no changelog' => ['SET @mview_trigger_test = 1;'],
            'column named like a changelog' => ['INSERT INTO `custom` (`status_cl`) VALUES (1);'],
            'reads a changelog' => ['INSERT INTO `custom` (`entity_id`) SELECT `entity_id` FROM `removed_view_cl`;'],
            'own table named like a changelog' => ['INSERT INTO `custom_cl` (`value`) VALUES (1);'],
            'changelog insert in a block comment' => ["/* {$insert} */ SET @mview_trigger_test = 1;"],
            'changelog insert in a line comment' => ["-- {$insert}\n# {$insert}\nSET @mview_trigger_test = 1;"],
            'changelog insert in a string' => ["SET @mview_trigger_test = 'it\\'s ''{$insert}';"],
            'changelog insert in a string in double quotes' => ["SET @mview_trigger_test = \"it's {$insert}\";"],
        ];
    }

    /**
     * Removing leftover triggers does not touch the state and changelog of a view, whatever its id is.
     */
    public function testKeepsStateAndChangelogOfOtherView(): void
    {
        $connection = $this->resource->getConnection();
        $stateTable = $this->resource->getTableName('mview_state');
        $changelogTable = $this->resource->getTableName('old_view_cl');
        $this->createTrigger(
            $this->getMviewTriggerNames('newsletter_subscriber')[Trigger::EVENT_INSERT],
            'newsletter_subscriber',
            Trigger::EVENT_INSERT,
            'INSERT INTO `removed_view_cl` (`entity_id`) VALUES (1);'
        );

        try {
            $connection->insert($stateTable, ['view_id' => 'old_view', 'mode' => StateInterface::MODE_ENABLED]);
            $connection->createTable(
                $connection->newTable($changelogTable)->addColumn('entity_id', Table::TYPE_INTEGER)
            );

            $this->triggerCleaner->removeTriggers();

            $this->assertEmpty($this->getDbTriggerNames('newsletter_subscriber'));
            $this->assertTrue($connection->isTableExists($changelogTable));
            $this->assertSame(
                StateInterface::MODE_ENABLED,
                $connection->fetchOne(
                    $connection->select()->from($stateTable, 'mode')->where('view_id = ?', 'old_view')
                )
            );
        } finally {
            $connection->dropTable($changelogTable);
            $connection->delete($stateTable, ['view_id = ?' => 'old_view']);
        }
    }

    /**
     * The mview triggers of another installation in the same database are kept.
     */
    public function testKeepsMviewTriggersOfOtherInstallation(): void
    {
        $connection = $this->resource->getConnection();
        $prefix = $this->resource->getTablePrefix() . 'shop2_';
        $tables = [$prefix . 'mview_state', $prefix . 'newsletter_subscriber'];
        $statement = "INSERT INTO `{$prefix}removed_view_cl` (`entity_id`) VALUES (1);";
        $this->createTrigger(
            $this->getMviewTriggerNames('newsletter_subscriber')[Trigger::EVENT_INSERT],
            'newsletter_subscriber',
            Trigger::EVENT_INSERT,
            'INSERT INTO `removed_view_cl` (`entity_id`) VALUES (1);'
        );

        try {
            foreach ($tables as $table) {
                $connection->createTable($connection->newTable($table)->addColumn('id', Table::TYPE_INTEGER));
            }
            $triggerName = $this->getMviewTriggerNames($tables[1])[Trigger::EVENT_INSERT];
            $this->createTrigger($triggerName, $tables[1], Trigger::EVENT_INSERT, $statement);

            $this->triggerCleaner->removeTriggers();

            $this->assertSame([$triggerName], $this->getDbTriggerNames($tables[1]));
            $this->assertEmpty($this->getDbTriggerNames('newsletter_subscriber'));
        } finally {
            array_map([$connection, 'dropTable'], $tables);
        }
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
