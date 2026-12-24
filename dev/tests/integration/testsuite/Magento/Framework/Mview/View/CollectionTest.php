<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\Mview\View;

use Magento\Cms\Test\Fixture\Page as PageFixture;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Indexer\Action\Dummy;
use Magento\Framework\Mview\Config\Data;
use Magento\Framework\Mview\ConfigInterface;
use Magento\Framework\Mview\ProcessorInterface;
use Magento\Framework\Mview\ViewInterface;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\ObjectManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Integration test for \Magento\Framework\Mview\View\Collection
 *
 * @magentoDbIsolation disabled
 */
class CollectionTest extends TestCase
{
    /**
     * View without an indexer, declared before most of the indexer views
     */
    private const EARLY_VIEW = 'cms_page_grid';

    /**
     * View without an indexer, declared after all other views
     */
    private const LATE_VIEW = 'test_cms_page_late';

    /**
     * @var ObjectManager
     */
    private $objectManager;

    /**
     * @var ResourceConnection
     */
    private $resource;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->objectManager = Bootstrap::getObjectManager();
        $this->resource = $this->objectManager->get(ResourceConnection::class);

        $earlyView = $this->objectManager->get(ConfigInterface::class)->getView(self::EARLY_VIEW);
        $earlyView['action_class'] = Dummy::class;
        $this->objectManager->get(Data::class)->merge([
            self::EARLY_VIEW => $earlyView,
            self::LATE_VIEW => ['view_id' => self::LATE_VIEW] + $earlyView,
        ]);
    }

    /**
     * @inheritdoc
     */
    protected function tearDown(): void
    {
        foreach ([self::EARLY_VIEW, self::LATE_VIEW] as $viewId) {
            $view = $this->loadView($viewId);
            $view->unsubscribe();
            $view->getState()->delete();
        }
        $this->objectManager->get(Data::class)->reset();
        $this->objectManager->removeSharedInstance(CollectionInterface::class, true);
    }

    /**
     * Every declared view must be in the collection exactly once
     */
    public function testContainsEveryDeclaredView(): void
    {
        $this->assertEqualsCanonicalizing(
            array_keys($this->objectManager->get(ConfigInterface::class)->getViews()),
            array_map(
                fn (ViewInterface $view) => $view->getId(),
                array_values($this->objectManager->create(CollectionInterface::class)->getItems())
            )
        );
    }

    /**
     * Views without an indexer must share the triggers of a table and have their changes processed
     *
     * @param string[] $viewIds
     */
    #[DataProvider('subscriptionOrderDataProvider')]
    #[DataFixture(PageFixture::class, as: 'page')]
    public function testViewsWithoutIndexerOnSharedTable(array $viewIds): void
    {
        foreach ($viewIds as $viewId) {
            $this->loadView($viewId)->subscribe();
        }

        $connection = $this->resource->getConnection();
        $triggers = $connection->fetchPairs(
            'SELECT TRIGGER_NAME, ACTION_STATEMENT FROM information_schema.TRIGGERS'
            . ' WHERE TRIGGER_SCHEMA = DATABASE() AND EVENT_OBJECT_TABLE = ?',
            [$this->resource->getTableName('cms_page')]
        );
        $this->assertCount(3, $triggers);
        foreach ($triggers as $name => $statement) {
            foreach ($viewIds as $viewId) {
                $this->assertStringContainsString($viewId . '_cl', $statement, $name);
            }
        }

        $page = DataFixtureStorageManager::getStorage()->get('page');
        $connection->update(
            $this->resource->getTableName('cms_page'),
            ['title' => 'Changed title'],
            ['page_id = ?' => $page->getId()]
        );
        $this->objectManager->create(ProcessorInterface::class)->update();
        foreach ($viewIds as $viewId) {
            $view = $this->loadView($viewId);
            $this->assertGreaterThan(0, $view->getChangelog()->getVersion());
            $this->assertEquals($view->getChangelog()->getVersion(), $view->getState()->getVersionId());
        }
    }

    /**
     * @return array
     */
    public static function subscriptionOrderDataProvider(): array
    {
        return [
            'early view first' => [[self::EARLY_VIEW, self::LATE_VIEW]],
            'late view first' => [[self::LATE_VIEW, self::EARLY_VIEW]],
        ];
    }

    /**
     * Load a view with a fresh view collection, as a separate process would
     *
     * @param string $viewId
     * @return ViewInterface
     */
    private function loadView(string $viewId): ViewInterface
    {
        $this->objectManager->removeSharedInstance(CollectionInterface::class, true);

        return $this->objectManager->create(ViewInterface::class)->load($viewId);
    }
}
