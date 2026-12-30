<?php
/**
 * Copyright 2020 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Mview;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Ddl\Trigger;
use Magento\Framework\Mview\View\Changelog;
use Magento\Framework\Mview\View\CollectionFactory;
use Magento\Framework\Mview\View\StateInterface;
use Magento\Framework\Mview\View\Subscription;

/**
 * Class for removing old triggers that were created by mview
 */
class TriggerCleaner
{
    private const STATE_TABLE = 'mview_state';

    /**
     * @var CollectionFactory
     */
    private $viewCollectionFactory;

    /**
     * @var ResourceConnection
     */
    private $resource;

    /**
     * @var array
     */
    private $processedTriggers = [];

    /**
     * @var array
     */
    private $DbTriggers = [];

    /**
     * @param CollectionFactory $viewCollectionFactory
     * @param ResourceConnection $resource
     * @param ViewFactory $viewFactory
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function __construct(
        CollectionFactory $viewCollectionFactory,
        ResourceConnection $resource,
        ViewFactory $viewFactory
    ) {
        $this->viewCollectionFactory = $viewCollectionFactory;
        $this->resource = $resource;
    }

    /**
     * Remove the outdated trigger from the system
     *
     * @return bool
     * @throws \Exception
     */
    public function removeTriggers(): bool
    {
        $this->getDbTriggers();

        // Get list of views that are enabled
        $viewCollection = $this->viewCollectionFactory->create();
        $viewList = $viewCollection->getViewsByStateMode(StateInterface::MODE_ENABLED);

        // Check triggers declaration for the enabled views and update them if any changes
        foreach ($viewList as $view) {
            $subscriptions = $view->getSubscriptions();
            foreach ($subscriptions as $subscriptionConfig) {
                /* @var $subscription Subscription */
                $subscription = $view->initSubscriptionInstance($subscriptionConfig);
                $viewTriggers = $subscription->create(false)->getTriggers();
                $this->processViewTriggers($viewTriggers, $subscription);
            }
        }

        // Remove any remaining triggers from db that are not linked to a view
        $remainingTriggers = array_filter(
            array_diff_key($this->DbTriggers, $this->processedTriggers),
            fn (array $trigger) => $this->isMviewTrigger($trigger)
        );
        $tablePrefixes = $remainingTriggers ? $this->getTablePrefixes() : [];
        foreach ($remainingTriggers as $trigger) {
            if ($this->isOwnTable($trigger['EVENT_OBJECT_TABLE'], $tablePrefixes)) {
                $this->resource->getConnection()->dropTrigger($trigger['TRIGGER_NAME']);
            }
        }

        return true;
    }

    /**
     * Process and update View Triggers if changes were made
     *
     * @param array $viewTriggers
     * @param Subscription $subscription
     * @return void
     */
    private function processViewTriggers(array $viewTriggers, Subscription $subscription): void
    {
        foreach ($viewTriggers as $viewTrigger) {
            if ($this->shouldUpdateTrigger($viewTrigger)) {
                $subscription->saveTrigger($viewTrigger);
            }
            $this->processedTriggers[$viewTrigger->getName()] = true;
        }
    }

    /**
     * Determine whether an existing DB trigger needs to be recreated.
     *
     * @param Trigger $viewTrigger
     * @return bool
     */
    private function shouldUpdateTrigger(Trigger $viewTrigger): bool
    {
        if (!array_key_exists($viewTrigger->getName(), $this->DbTriggers)) {
            return true;
        }

        $expectedStatement = $this->normalizeTriggerStatement(
            implode(PHP_EOL, $this->getStatementsFromViewTrigger($viewTrigger))
        );
        $dbStatement = $this->normalizeTriggerStatement(
            $this->DbTriggers[$viewTrigger->getName()]['ACTION_STATEMENT']
        );

        return $expectedStatement !== $dbStatement;
    }

    /**
     * Retrieve list of all triggers from DB
     *
     * @return void
     */
    private function getDbTriggers(): void
    {
        $connection = $this->resource->getConnection();
        $dbName = $this->resource->getSchemaName(ResourceConnection::DEFAULT_CONNECTION);
        $sql = $connection->select()
            ->from(
                ['information_schema.TRIGGERS'],
                ['TRIGGER_NAME', 'ACTION_STATEMENT', 'EVENT_OBJECT_TABLE']
            )
            ->where('TRIGGER_SCHEMA = ?', $dbName);
        $this->DbTriggers = $connection->fetchAssoc($sql);
    }

    /**
     * Check whether the trigger is named as mview names the triggers of its table and inserts into a changelog table
     *
     * Triggers that mview did not create, for example custom ones, are left as they are.
     * Triggers created before Magento 2.4.9 use INSERT IGNORE.
     *
     * @param array $trigger
     * @return bool
     */
    private function isMviewTrigger(array $trigger): bool
    {
        $changelogInsert = '/\bINSERT (?:IGNORE )?INTO `[^`]+_' . Changelog::NAME_SUFFIX
            . '` \(`' . Changelog::COLUMN_NAME . '`/';
        if (!preg_match($changelogInsert, $this->removeCommentsAndStrings($trigger['ACTION_STATEMENT']))) {
            return false;
        }

        foreach (Trigger::getListOfEvents() as $event) {
            $mviewTriggerName = $this->resource->getTriggerName(
                $trigger['EVENT_OBJECT_TABLE'],
                Trigger::TIME_AFTER,
                $event
            );
            if (strtolower($mviewTriggerName) === $trigger['TRIGGER_NAME']) {
                return true;
            }
        }

        return false;
    }

    /**
     * Remove comments and quoted strings from a trigger statement, so that only the SQL that runs is left
     *
     * Names in backticks are kept, they can contain quotes and comment signs.
     *
     * @param string $statement
     * @return string
     */
    private function removeCommentsAndStrings(string $statement): string
    {
        $pattern = <<<'REGEXP'
~`[^`]*+`(*SKIP)(*FAIL)
|/\*.*?\*/
|(?:--(?=\s)|\#)[^\n]*+
|'(?:[^'\\]|\\.)*+'
|"(?:[^"\\]|\\.)*+"~sx
REGEXP;

        return (string)preg_replace($pattern, ' ', $statement);
    }

    /**
     * Get the table prefixes of all installations that share the database, the longest first
     *
     * Every installation has its own mview_state table.
     *
     * @return string[]
     */
    private function getTablePrefixes(): array
    {
        $prefixes = array_map(
            fn (string $stateTable) => substr($stateTable, 0, -strlen(self::STATE_TABLE)),
            $this->resource->getConnection()->getTables('%' . str_replace('_', '\\_', self::STATE_TABLE))
        );
        usort($prefixes, fn (string $first, string $second) => strlen($second) <=> strlen($first));

        return $prefixes;
    }

    /**
     * Check whether the table belongs to this installation and not to another one in the same database
     *
     * The longest matching prefix decides, because every table name starts with an empty prefix.
     *
     * @param string $tableName
     * @param string[] $tablePrefixes
     * @return bool
     */
    private function isOwnTable(string $tableName, array $tablePrefixes): bool
    {
        foreach ($tablePrefixes as $prefix) {
            if (str_starts_with($tableName, $prefix)) {
                return $prefix . self::STATE_TABLE === $this->resource->getTableName(self::STATE_TABLE);
            }
        }

        return false;
    }

    /**
     * Get trigger statements for further analyze
     *
     * @param Trigger $trigger
     * @return string[]
     */
    private function getStatementsFromViewTrigger(Trigger $trigger): array
    {
        $statements = $trigger->getStatements();

        //Check for staged entity attribute subscription
        $statement = array_shift($statements);
        if (str_contains($statement, 'SET')) {
            $splitStatements = explode(PHP_EOL, $statement);
            $statements += $splitStatements;
        } else {
            array_unshift($statements, $statement);
        }

        return $statements;
    }

    /**
     * Normalize trigger statements so equivalent SQL can be compared reliably.
     *
     * @param string $statement
     * @return string
     */
    private function normalizeTriggerStatement(string $statement): string
    {
        $statement = trim($statement);

        if (preg_match('/^BEGIN\s+(.*)\s+END;?$/is', $statement, $matches)) {
            $statement = $matches[1];
        }

        $statement = preg_replace('/\s*;\s*/', ';', $statement);

        return trim((string)preg_replace('/\s+/', ' ', $statement));
    }
}
