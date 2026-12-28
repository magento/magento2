<?php
/**
 * Copyright 2014 Adobe
 * All Rights Reserved.
 */

namespace Magento\CatalogRule\Model\Indexer;

use Exception;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\ProductFactory;
use Magento\Catalog\Model\ResourceModel\Indexer\ActiveTableSwitcher;
use Magento\Catalog\Model\Indexer\Product\Price\Processor as PriceIndexProcessor;
use Magento\CatalogRule\Model\Indexer\Rule\RuleProductProcessor;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory as ProductCollectionFactory;
use Magento\CatalogRule\Model\Indexer\IndexBuilder\ProductLoader;
use Magento\CatalogRule\Model\Indexer\IndexerTableSwapperInterface as TableSwapper;
use Magento\CatalogRule\Model\ResourceModel\Rule\Collection as RuleCollection;
use Magento\CatalogRule\Model\ResourceModel\Rule\CollectionFactory as RuleCollectionFactory;
use Magento\CatalogRule\Model\ResourceModel\Rule\RuleIdProvider;
use Magento\CatalogRule\Model\Rule;
use Magento\CatalogRule\Model\RuleFactory;
use Magento\Customer\Api\GroupExcludedWebsiteRepositoryInterface;
use Magento\Eav\Model\Config;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Sql\Expression;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Indexer\IndexerRegistry;
use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Framework\Stdlib\DateTime;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;
use Zend_Db_Statement_Exception;

/**
 * Catalog rule index builder
 *
 * @api
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.TooManyFields)
 * @since 100.0.2
 */
class IndexBuilder
{
    public const SECONDS_IN_DAY = 86400;

    /**
     * Share of the table rows to delete above which the table is copied and swapped
     */
    private const COPY_AND_SWAP_RATIO = 0.25;

    /**
     * @var \Magento\Framework\EntityManager\MetadataPool
     * @deprecated 101.0.0
     * @see MAGETWO-64518
     * @since 100.1.0
     */
    protected $metadataPool;

    /**
     * CatalogRuleGroupWebsite columns list
     *
     * This array contain list of CatalogRuleGroupWebsite table columns
     *
     * @var array
     * @deprecated 101.0.0
     * @see MAGETWO-38167
     */
    protected $_catalogRuleGroupWebsiteColumnsList = ['rule_id', 'customer_group_id', 'website_id'];

    /**
     * @var ResourceConnection
     */
    protected $resource;

    /**
     * @var StoreManagerInterface
     */
    protected $storeManager;

    /**
     * @var RuleCollectionFactory
     */
    protected $ruleCollectionFactory;

    /**
     * @var LoggerInterface
     */
    protected $logger;

    /**
     * @var PriceCurrencyInterface
     */
    protected $priceCurrency;

    /**
     * @var Config
     */
    protected $eavConfig;

    /**
     * @var DateTime
     */
    protected $dateFormat;

    /**
     * @var DateTime\DateTime
     */
    protected $dateTime;

    /**
     * @var ProductFactory
     */
    protected $productFactory;

    /**
     * @var Product[]
     */
    protected $loadedProducts;

    /**
     * @var int
     */
    protected $batchCount;

    /**
     * @var \Magento\Framework\DB\Adapter\AdapterInterface
     */
    protected $connection;

    /**
     * @var ProductPriceCalculator
     */
    private $productPriceCalculator;

    /**
     * @var ReindexRuleProduct
     */
    private $reindexRuleProduct;

    /**
     * @var ReindexRuleGroupWebsite
     */
    private $reindexRuleGroupWebsite;

    /**
     * @var RuleProductsSelectBuilder
     */
    private $ruleProductsSelectBuilder;

    /**
     * @var ReindexRuleProductPrice
     */
    private $reindexRuleProductPrice;

    /**
     * @var RuleProductPricesPersistor
     */
    private $pricesPersistor;

    /**
     * @var TimezoneInterface|mixed
     */
    private $localeDate;

    /**
     * @var ActiveTableSwitcher|mixed
     */
    private $activeTableSwitcher;

    /**
     * @var TableSwapper
     */
    private $tableSwapper;

    /**
     * @var ProductLoader|mixed
     */
    private $productLoader;

    /**
     * @var IndexerRegistry
     */
    private $indexerRegistry;

    /**
     * @var ProductCollectionFactory
     */
    private $productCollectionFactory;

    /**
     * @var ReindexRuleProductsPrice
     */
    private $reindexRuleProductsPrice;

    /**
     * @var int
     */
    private $productBatchSize;
    /**
     * @var DynamicBatchSizeCalculator
     */
    private $batchSizeCalculator;

    /**
     * @var CatalogRuleInsertBatchSizeCalculator
     */
    private $insertBatchSizeCalculator;

    /**
     * @var RuleIdProvider
     */
    private $ruleIdProvider;

    /**
     * @var RuleFactory
     */
    private $ruleFactory;

    /**
     * @var GroupExcludedWebsiteRepositoryInterface
     */
    private $groupExcludedWebsiteRepository;

    /**
     * @param RuleCollectionFactory $ruleCollectionFactory
     * @param PriceCurrencyInterface $priceCurrency
     * @param ResourceConnection $resource
     * @param StoreManagerInterface $storeManager
     * @param LoggerInterface $logger
     * @param Config $eavConfig
     * @param DateTime $dateFormat
     * @param DateTime\DateTime $dateTime
     * @param ProductFactory $productFactory
     * @param int $batchCount
     * @param ProductPriceCalculator|null $productPriceCalculator
     * @param ReindexRuleProduct|null $reindexRuleProduct
     * @param ReindexRuleGroupWebsite|null $reindexRuleGroupWebsite
     * @param RuleProductsSelectBuilder|null $ruleProductsSelectBuilder
     * @param ReindexRuleProductPrice|null $reindexRuleProductPrice
     * @param RuleProductPricesPersistor|null $pricesPersistor
     * @param ActiveTableSwitcher|null $activeTableSwitcher
     * @param ProductLoader|null $productLoader
     * @param TableSwapper|null $tableSwapper
     * @param TimezoneInterface|null $localeDate
     * @param ProductCollectionFactory|null $productCollectionFactory
     * @param IndexerRegistry|null $indexerRegistry
     * @param ReindexRuleProductsPrice|null $reindexRuleProductsPrice
     * @param int $productBatchSize
     * @param DynamicBatchSizeCalculator|null $batchSizeCalculator
     * @param CatalogRuleInsertBatchSizeCalculator|null $insertBatchSizeCalculator
     * @param RuleIdProvider|null $ruleIdProvider
     * @param RuleFactory|null $ruleFactory
     * @param GroupExcludedWebsiteRepositoryInterface|null $groupExcludedWebsiteRepository
     * @SuppressWarnings(PHPMD.ExcessiveParameterList)
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function __construct(
        RuleCollectionFactory $ruleCollectionFactory,
        PriceCurrencyInterface $priceCurrency,
        ResourceConnection $resource,
        StoreManagerInterface $storeManager,
        LoggerInterface $logger,
        Config $eavConfig,
        DateTime $dateFormat,
        DateTime\DateTime $dateTime,
        ProductFactory $productFactory,
        $batchCount = 2000,
        ?ProductPriceCalculator $productPriceCalculator = null,
        ?ReindexRuleProduct $reindexRuleProduct = null,
        ?ReindexRuleGroupWebsite $reindexRuleGroupWebsite = null,
        ?RuleProductsSelectBuilder $ruleProductsSelectBuilder = null,
        ?ReindexRuleProductPrice $reindexRuleProductPrice = null,
        ?RuleProductPricesPersistor $pricesPersistor = null,
        ?ActiveTableSwitcher $activeTableSwitcher = null,
        ?ProductLoader $productLoader = null,
        ?TableSwapper $tableSwapper = null,
        ?TimezoneInterface $localeDate = null,
        ?ProductCollectionFactory $productCollectionFactory = null,
        ?IndexerRegistry $indexerRegistry = null,
        ?ReindexRuleProductsPrice $reindexRuleProductsPrice = null,
        int $productBatchSize = 2000,
        ?DynamicBatchSizeCalculator $batchSizeCalculator = null,
        ?CatalogRuleInsertBatchSizeCalculator $insertBatchSizeCalculator = null,
        ?RuleIdProvider $ruleIdProvider = null,
        ?RuleFactory $ruleFactory = null,
        ?GroupExcludedWebsiteRepositoryInterface $groupExcludedWebsiteRepository = null
    ) {
        $this->resource = $resource;
        $this->connection = $resource->getConnection();
        $this->storeManager = $storeManager;
        $this->ruleCollectionFactory = $ruleCollectionFactory;
        $this->logger = $logger;
        $this->priceCurrency = $priceCurrency;
        $this->eavConfig = $eavConfig;
        $this->dateFormat = $dateFormat;
        $this->dateTime = $dateTime;
        $this->productFactory = $productFactory;
        $this->batchCount = $batchCount;
        $this->productBatchSize = $productBatchSize;

        $this->productPriceCalculator = $productPriceCalculator ?? ObjectManager::getInstance()->get(
            ProductPriceCalculator::class
        );
        $this->reindexRuleProduct = $reindexRuleProduct ?? ObjectManager::getInstance()->get(
            ReindexRuleProduct::class
        );
        $this->reindexRuleGroupWebsite = $reindexRuleGroupWebsite ?? ObjectManager::getInstance()->get(
            ReindexRuleGroupWebsite::class
        );
        $this->ruleProductsSelectBuilder = $ruleProductsSelectBuilder ?? ObjectManager::getInstance()->get(
            RuleProductsSelectBuilder::class
        );
        $this->reindexRuleProductPrice = $reindexRuleProductPrice ?? ObjectManager::getInstance()->get(
            ReindexRuleProductPrice::class
        );
        $this->pricesPersistor = $pricesPersistor ?? ObjectManager::getInstance()->get(
            RuleProductPricesPersistor::class
        );
        $this->activeTableSwitcher = $activeTableSwitcher ?? ObjectManager::getInstance()->get(
            ActiveTableSwitcher::class
        );
        $this->productLoader = $productLoader ?? ObjectManager::getInstance()->get(
            ProductLoader::class
        );
        $this->tableSwapper = $tableSwapper ??
            ObjectManager::getInstance()->get(TableSwapper::class);
        $this->localeDate = $localeDate ??
            ObjectManager::getInstance()->get(TimezoneInterface::class);
        $this->indexerRegistry = $indexerRegistry ??
            ObjectManager::getInstance()->get(IndexerRegistry::class);
        $this->productCollectionFactory = $productCollectionFactory ??
            ObjectManager::getInstance()->get(ProductCollectionFactory::class);
        $this->reindexRuleProductsPrice = $reindexRuleProductsPrice ??
            ObjectManager::getInstance()->get(ReindexRuleProductsPrice::class);
        $this->batchSizeCalculator = $batchSizeCalculator ??
            ObjectManager::getInstance()->get(DynamicBatchSizeCalculator::class);
        $this->insertBatchSizeCalculator = $insertBatchSizeCalculator ??
            ObjectManager::getInstance()->get(CatalogRuleInsertBatchSizeCalculator::class);
        $this->ruleIdProvider = $ruleIdProvider ??
            ObjectManager::getInstance()->get(RuleIdProvider::class);
        $this->ruleFactory = $ruleFactory ??
            ObjectManager::getInstance()->get(RuleFactory::class);
        $this->groupExcludedWebsiteRepository = $groupExcludedWebsiteRepository ??
            ObjectManager::getInstance()->get(GroupExcludedWebsiteRepositoryInterface::class);
    }

    /**
     * Reindex by id
     *
     * @param int $id
     * @return void
     * @throws LocalizedException
     */
    public function reindexById($id)
    {
        try {
            $this->cleanProductIndex([$id]);

            $products = $this->productLoader->getProducts([$id]);
            $activeRules = $this->getActiveRules();
            foreach ($products as $product) {
                $this->applyRules($activeRules, $product);
            }

            $this->reindexRuleGroupWebsite->execute();
        } catch (Exception $e) {
            $this->critical($e);
            throw new LocalizedException(
                __('Catalog rule indexing failed. See details in exception log.')
            );
        }
    }

    /**
     * Reindex by ids
     *
     * @param array $ids
     * @throws LocalizedException
     * @return void
     */
    public function reindexByIds(array $ids)
    {
        try {
            $this->doReindexByIds($ids);
        } catch (Exception $e) {
            $this->critical($e);
            throw new LocalizedException(
                __("Catalog rule indexing failed. See details in exception log.")
            );
        }
    }

    /**
     * Reindex by ids. Template method
     *
     * @param array $ids
     * @return void
     * @throws LocalizedException
     * @throws Zend_Db_Statement_Exception
     */
    protected function doReindexByIds($ids)
    {
        $this->cleanProductIndex($ids);

        /** @var Rule[] $activeRules */
        $activeRules = $this->getActiveRules()->getItems();
        foreach ($activeRules as $rule) {
            $rule->setProductsFilter($ids);
            $this->reindexRuleProduct->execute($rule, $this->batchCount);
            // reset products filter to avoid accumulation of product ids in the rule object to free memory
            $rule->setProductsFilter([]);
        }

        // batch products together, using configurable batch size parameter
        foreach (array_chunk($ids, $this->productBatchSize) as $productIds) {
            $this->cleanProductPriceIndex($productIds);
            $this->reindexRuleProductsPrice->execute($this->batchCount, $productIds);
        }

        //the case was not handled via indexer dependency decorator or via mview configuration
        $ruleIndexer = $this->indexerRegistry->get(RuleProductProcessor::INDEXER_ID);
        if ($ruleIndexer->isScheduled()) {
            $priceIndexer = $this->indexerRegistry->get(PriceIndexProcessor::INDEXER_ID);
            if (!$priceIndexer->isScheduled()) {
                $priceIndexer->reindexList($ids);
            }
        }

        $this->reindexRuleGroupWebsite->execute();
    }

    /**
     * Full reindex
     *
     * @throws LocalizedException
     * @return void
     */
    public function reindexFull()
    {
        try {
            $this->doReindexFull();
        } catch (Exception $e) {
            $this->critical($e);
            throw new LocalizedException(
                __("Catalog rule indexing failed. See details in exception log.")
            );
        }
    }

    /**
     * Full reindex Template method
     *
     * @return void
     */
    protected function doReindexFull()
    {
        $dynamicBatchCount = $this->insertBatchSizeCalculator->getInsertBatchSize($this->connection);
        $ruleIds = $this->getActiveRuleIds();

        $allExcludedWebsites = $this->groupExcludedWebsiteRepository->getAllExcludedWebsites();

        foreach ($ruleIds as $ruleId) {

            $rule = $this->loadRuleById($ruleId);
            if (!$rule) {
                $this->logger->warning("Rule ID {$ruleId} not found, skipping");
                continue;
            }

            $ruleExcludedWebsites = $this->filterExcludedWebsitesForRule($rule, $allExcludedWebsites);
            $rule->setData('excluded_website_ids', $ruleExcludedWebsites);

            $this->reindexRuleProduct->execute($rule, $dynamicBatchCount, true);

            $rule->clearInstance();
            unset($rule);
        }

        $priceBatchSize = $this->insertBatchSizeCalculator->getInsertBatchSize($this->connection);

        $this->reindexRuleProductPrice->execute($priceBatchSize, null, true);

        $this->reindexRuleGroupWebsite->execute(true);

        $this->tableSwapper->swapIndexTables(
            [
                $this->getTable('catalogrule_product'),
                $this->getTable('catalogrule_product_price'),
                $this->getTable('catalogrule_group_website')
            ]
        );
    }

    /**
     * Cleanup product index.
     *
     * Two different strategies in use depending on how much data to be deleted.
     * 1. If more than 25% of the table rows consider to be deleted, copy-and-swap strategy is in use.
     *    This strategy helps to minimize time while table is locked, also skipping InnoDB index from recalculation.
     * 2. If less than 25% of the table rows consider to be deleted, batch deletion strategy is in use.
     *    For not a significant chunk of data to be deleted, to avoid heavy operation just splitting query to batches.
     *
     * @param array $productIds
     * @return void
     * @throws Zend_Db_Statement_Exception
     * @throws \Zend_Db_Exception
     */
    private function cleanProductIndex(array $productIds): void
    {
        if (empty($productIds)) {
            return;
        }

        $tableName = $this->getTable('catalogrule_product');

        $this->deleteRatio($tableName, $productIds) > self::COPY_AND_SWAP_RATIO
            ? $this->copyAndSwapTable($tableName, $productIds)
            : $this->batchRowsDelete($tableName, $productIds);
    }

    /**
     * Calculate deletion ratio for the table, exact only above COPY_AND_SWAP_RATIO.
     *
     * Alternatively, information_schema can be used:
     * ```
     * $sql = $this->connection->select();
     * $sql->from(
     *     ['information_schema.TABLES'],
     *     ['TABLE_ROWS']
     * );
     * $sql->where('TABLE_SCHEMA = ?', $this->resource->getSchemaName(ResourceConnection::DEFAULT_CONNECTION));
     * $sql->where('TABLE_NAME = ?', $table);
     * $this->connection->fetchOne($sql);
     * ```
     *
     * @param string $tableName
     * @param array $productIds
     * @return float
     */
    private function deleteRatio(string $tableName, array $productIds): float
    {
        if (empty($productIds)) {
            return 0.0;
        }

        $rowsToDelete = (int)$this->connection->fetchOne(
            $this->connection->select()
                ->from($tableName, new Expression('COUNT(*)'))
                ->where('product_id IN (?)', $productIds, \Zend_Db::INT_TYPE)
        );
        if ($rowsToDelete === 0) {
            return 0.0;
        }

        $rows = $this->connection->select()
            ->from($tableName, ['product_id'])
            ->limit((int)ceil($rowsToDelete / self::COPY_AND_SWAP_RATIO));
        $rowsCount = (int)$this->connection->fetchOne(
            $this->connection->select()->from(['rows_sample' => $rows], new Expression('COUNT(*)'))
        );

        return $rowsCount === 0 ? 0.0 : $rowsToDelete / $rowsCount;
    }

    /**
     * Copy-and-swap table strategy for large deletion chunks.
     *
     * Optimized for Galera clusters: avoids massive DELETE operations that would:
     * - Exceed Galera transaction size limit (2GB writeset)
     * - Cause row-by-row replication to secondary nodes
     * - Degrade cluster performance severely
     *
     * Instead, creates new table with only data to keep, then atomic RENAME.
     *
     * WARNING: Uses DDL operations (RENAME TABLE) which cause implicit commit in MySQL/MariaDB.
     * The INSERT operations are transactional, but the final RENAME always commits.
     * This is expected DDL behavior and works correctly across MySQL 8.x, MariaDB 10/11, and Galera.
     *
     * @link https://dev.mysql.com/doc/refman/8.4/en/delete.html#id246642
     * @param string $tableName
     * @param array $productIds
     * @return void
     * @throws \Exception
     */
    private function copyAndSwapTable(string $tableName, array $productIds): void
    {
        //#0. Create backup and temporary table names with random suffixes
        $backupTable = $this->connection->getTableName($tableName . '_bak' . $this->getRandomSuffix());
        $temporaryTable = $this->connection->getTableName($tableName . '_tmp' . $this->getRandomSuffix());

        //#1. Create clone of the original table
        $this->connection->createTable(
            $this->connection->createTableByDdl($tableName, $temporaryTable)
        );

        //#2. Fill the temporary table with rows NOT to be deleted
        $this->connection->beginTransaction();
        try {
            $select = $this->connection->select();
            $select->from($tableName);
            $select->where('product_id NOT IN (?)', $productIds);
            $this->connection->query(
                $this->connection->insertFromSelect($select, $temporaryTable)
            );
            $this->connection->commit();
        } catch (\Exception $exception) {
            $this->connection->rollBack();
            $this->connection->dropTable($temporaryTable);
            throw $exception;
        }

        //#3. Rename tables, original moves away as backup, temporary becomes the original.
        $renameTables = [
            [
                'oldName' => $tableName,
                'newName' => $backupTable
            ],
            [
                'oldName' => $temporaryTable,
                'newName' => $tableName
            ]
        ];
        $this->connection->renameTablesBatch($renameTables);

        //#4. Drop the backup table
        $this->connection->dropTable($backupTable);
    }

    /**
     * Create random suffix.
     *
     * @return string
     * @throws \Random\RandomException
     */
    private function getRandomSuffix(): string
    {
        return bin2hex(random_bytes(4));
    }

    /**
     * Batch deletion strategy for row deletion in small chunks.
     *
     * Each batch is deleted separately to avoid:
     * - "WSREP: transaction size limit exceeded" errors
     * - Massive replication lag on Galera secondary nodes
     * - Long-running transactions that lock tables
     *
     * @param string $tableName
     * @param array $productIds
     * @return void
     */
    private function batchRowsDelete(string $tableName, array $productIds): void
    {
        while (!empty($productIds)) {
            $batch = array_splice($productIds, 0, $this->batchCount);

            $where = ['product_id IN (?)' => $batch];
            $this->connection->delete($tableName, $where);
        }
    }

    /**
     * Clean product price index
     *
     * @param array $productIds
     * @return void
     */
    private function cleanProductPriceIndex(array $productIds): void
    {
        $where = ['product_id IN (?)' => $productIds];
        $this->connection->delete($this->getTable('catalogrule_product_price'), $where);
    }

    /**
     * Clean by product ids
     *
     * @param array $productIds
     * @return void
     */
    protected function cleanByIds($productIds)
    {
        $this->cleanProductIndex($productIds);
        $this->cleanProductPriceIndex($productIds);
    }

    /**
     * Assign product to rule
     *
     * @param Rule $rule
     * @param int $productEntityId
     * @param array $websiteIds
     * @return void
     * @throws Exception
     */
    private function assignProductToRule(Rule $rule, int $productEntityId, array $websiteIds): void
    {
        $ruleId = (int) $rule->getId();
        $ruleProductTable = $this->getTable('catalogrule_product');
        $this->connection->delete(
            $ruleProductTable,
            [
                'rule_id = ?' => $ruleId,
                'product_id = ?' => $productEntityId,
            ]
        );

        $customerGroupIds = $rule->getCustomerGroupIds();
        $sortOrder = (int)$rule->getSortOrder();
        $actionOperator = $rule->getSimpleAction();
        $actionAmount = $rule->getDiscountAmount();
        $actionStop = $rule->getStopRulesProcessing();

        $rows = [];
        foreach ($websiteIds as $websiteId) {
            $scopeTz = new \DateTimeZone(
                $this->localeDate->getConfigTimezone(ScopeInterface::SCOPE_WEBSITE, $websiteId)
            );
            $fromTime = $rule->getFromDate()
                ? (new \DateTime($rule->getFromDate(), $scopeTz))->getTimestamp()
                : 0;
            $toTime = $rule->getToDate()
                ? (new \DateTime($rule->getToDate(), $scopeTz))->getTimestamp() + IndexBuilder::SECONDS_IN_DAY - 1
                : 0;
            foreach ($customerGroupIds as $customerGroupId) {
                $rows[] = [
                    'rule_id' => $ruleId,
                    'from_time' => $fromTime,
                    'to_time' => $toTime,
                    'website_id' => $websiteId,
                    'customer_group_id' => $customerGroupId,
                    'product_id' => $productEntityId,
                    'action_operator' => $actionOperator,
                    'action_amount' => $actionAmount,
                    'action_stop' => $actionStop,
                    'sort_order' => $sortOrder,
                ];

                if (count($rows) == $this->batchCount) {
                    $this->connection->insertMultiple($ruleProductTable, $rows);
                    $rows = [];
                }
            }
        }
        if ($rows) {
            $this->connection->insertMultiple($ruleProductTable, $rows);
        }
    }

    /**
     * Apply rule
     *
     * @param Rule $rule
     * @param Product $product
     * @return $this
     * @throws Exception
     * @deprecated 101.1.5
     * @see ReindexRuleProduct::execute
     * @SuppressWarnings(PHPMD.NPathComplexity)
     */
    protected function applyRule(Rule $rule, $product)
    {
        if ($rule->validate($product)) {
            $websiteIds = array_intersect($product->getWebsiteIds(), $rule->getWebsiteIds());
            $this->assignProductToRule($rule, $product->getId(), $websiteIds);
        }
        $this->reindexRuleProductPrice->execute($this->batchCount, $product->getId());
        $this->reindexRuleGroupWebsite->execute();

        return $this;
    }

    /**
     * Apply rules
     *
     * @param RuleCollection $ruleCollection
     * @param Product $product
     * @return void
     * @throws LocalizedException
     */
    private function applyRules(RuleCollection $ruleCollection, Product $product): void
    {
        /** @var \Magento\CatalogRule\Model\Rule $rule */
        foreach ($ruleCollection as $rule) {
            $productCollection = $this->productCollectionFactory->create();
            $productCollection->addIdFilter($product->getId());
            $rule->getConditions()->collectValidatedAttributes($productCollection);
            $validationResult = [];
            $websiteIds = array_intersect($product->getWebsiteIds(), $rule->getWebsiteIds());
            foreach ($websiteIds as $websiteId) {
                $defaultGroupId = $this->storeManager->getWebsite($websiteId)->getDefaultGroupId();
                $defaultStoreId = $this->storeManager->getGroup($defaultGroupId)->getDefaultStoreId();
                $product->setStoreId($defaultStoreId);
                $validationResult[$websiteId] = $rule->validate($product);
            }
            $this->assignProductToRule($rule, $product->getId(), array_keys(array_filter($validationResult)));
        }

        $this->cleanProductPriceIndex([$product->getId()]);
        $this->reindexRuleProductPrice->execute($this->batchCount, $product->getId());
    }

    /**
     * Retrieve table name
     *
     * @param string $tableName
     * @return string
     */
    protected function getTable($tableName)
    {
        return $this->resource->getTableName($tableName);
    }

    /**
     * Update rule product data
     *
     * @param Rule $rule
     * @return $this
     * @deprecated 101.0.0
     * @see ReindexRuleProduct::execute
     */
    protected function updateRuleProductData(Rule $rule)
    {
        $ruleId = $rule->getId();
        if ($rule->getProductsFilter()) {
            $this->connection->delete(
                $this->getTable('catalogrule_product'),
                ['rule_id=?' => $ruleId, 'product_id IN (?)' => $rule->getProductsFilter()]
            );
        } else {
            $this->connection->delete(
                $this->getTable('catalogrule_product'),
                $this->connection->quoteInto('rule_id=?', $ruleId)
            );
        }

        $this->reindexRuleProduct->execute($rule, $this->batchCount);
        return $this;
    }

    /**
     * Apply all rules
     *
     * @param Product|null $product
     * @throws Exception
     * @return $this
     * @deprecated 101.0.0
     * @see ReindexRuleProductPrice::execute
     * @see ReindexRuleGroupWebsite::execute
     */
    protected function applyAllRules(?Product $product = null)
    {
        $this->reindexRuleProductPrice->execute($this->batchCount, $product->getId());
        $this->reindexRuleGroupWebsite->execute();
        return $this;
    }

    /**
     * Update CatalogRuleGroupWebsite data
     *
     * @return $this
     * @deprecated 101.0.0
     * @see ReindexRuleGroupWebsite::execute
     */
    protected function updateCatalogRuleGroupWebsiteData()
    {
        $this->reindexRuleGroupWebsite->execute();
        return $this;
    }

    /**
     * Clean rule price index
     *
     * @return $this
     */
    protected function deleteOldData()
    {
        $this->connection->delete($this->getTable('catalogrule_product_price'));
        return $this;
    }

    /**
     * Calculate rule product price
     *
     * @param array $ruleData
     * @param array $productData
     * @return float
     * @deprecated 101.0.0
     * @see ProductPriceCalculator::calculate
     */
    protected function calcRuleProductPrice($ruleData, $productData = null)
    {
        return $this->productPriceCalculator->calculate($ruleData, $productData);
    }

    /**
     * Get rule products statement
     *
     * @param int $websiteId
     * @param Product|null $product
     * @return \Zend_Db_Statement_Interface
     * @throws \Magento\Framework\Exception\LocalizedException
     * @deprecated 101.0.0
     * @see RuleProductsSelectBuilder::build
     */
    protected function getRuleProductsStmt($websiteId, ?Product $product = null)
    {
        return $this->ruleProductsSelectBuilder->build((int) $websiteId, (int) $product->getId());
    }

    /**
     * Save rule product prices
     *
     * @param array $arrData
     * @return $this
     * @throws Exception
     * @deprecated 101.0.0
     * @see RuleProductPricesPersistor::execute
     */
    protected function saveRuleProductPrices($arrData)
    {
        $this->pricesPersistor->execute($arrData);
        return $this;
    }

    /**
     * Get active rules
     *
     * @return RuleCollection
     */
    protected function getActiveRules()
    {
        return $this->ruleCollectionFactory->create()->addFieldToFilter('is_active', 1);
    }

    /**
     * Get active rule IDs only (lightweight)
     *
     * @return array
     */
    protected function getActiveRuleIds()
    {
        return $this->ruleIdProvider->getActiveRuleIds();
    }

    /**
     * Load a single rule by ID
     *
     * @param int $ruleId
     * @return Rule|null
     */
    protected function loadRuleById($ruleId)
    {
        $rule = $this->ruleFactory->create();
        $rule->load($ruleId);

        return $rule->getId() ? $rule : null;
    }

    /**
     * Filter excluded websites for a specific rule based on its customer groups
     *
     * @param Rule $rule
     * @param array $allExcludedWebsites
     * @return array
     */
    private function filterExcludedWebsitesForRule(Rule $rule, array $allExcludedWebsites): array
    {
        $ruleExcludedWebsites = [];
        $customerGroupIds = $rule->getCustomerGroupIds();

        if (empty($customerGroupIds) || empty($allExcludedWebsites)) {
            return $ruleExcludedWebsites;
        }

        foreach ($customerGroupIds as $customerGroupId) {
            if (isset($allExcludedWebsites[$customerGroupId])) {
                $ruleExcludedWebsites[$customerGroupId] = $allExcludedWebsites[$customerGroupId];
            }
        }

        return $ruleExcludedWebsites;
    }

    /**
     * Get active rules
     *
     * @return RuleCollection
     */
    protected function getAllRules()
    {
        return $this->ruleCollectionFactory->create();
    }

    /**
     * Get product
     *
     * @param int $productId
     * @return Product
     */
    protected function getProduct($productId)
    {
        if (!isset($this->loadedProducts[$productId])) {
            $this->loadedProducts[$productId] = $this->productFactory->create()->load($productId);
        }
        return $this->loadedProducts[$productId];
    }

    /**
     * Log critical exception
     *
     * @param Exception $e
     * @return void
     */
    protected function critical($e)
    {
        $this->logger->critical($e);
    }
}
