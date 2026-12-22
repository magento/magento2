<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\AdvancedPricingImportExport\Test\Unit\Model\Export;

use Magento\AdvancedPricingImportExport\Model\Export\AdvancedPricing;
use Magento\Catalog\Model\Product\LinkTypeProvider;
use Magento\Catalog\Model\ResourceModel\Category\CollectionFactory as CategoryCollectionFactory;
use Magento\Catalog\Model\ResourceModel\Product\CollectionFactory;
use Magento\Catalog\Model\ResourceModel\ProductFactory;
use Magento\CatalogImportExport\Model\Export\Product;
use Magento\CatalogImportExport\Model\Export\ProductFilterInterface;
use Magento\CatalogImportExport\Model\Export\Product\Type\Factory;
use Magento\Catalog\Model\ResourceModel\Product\Attribute\CollectionFactory as AttributeCollectionFactory;
use Magento\Catalog\Model\ResourceModel\Product\Option\CollectionFactory as OptionCollectionFactory;
use Magento\CatalogImportExport\Model\Export\RowCustomizer\Composite;
use Magento\CatalogImportExport\Model\Import\Product\StoreResolver;
use Magento\CatalogInventory\Model\ResourceModel\Stock\ItemFactory;
use Magento\CatalogInventory\Api\StockConfigurationInterface;
use Magento\Customer\Api\GroupRepositoryInterface;
use Magento\Eav\Model\Config;
use Magento\ImportExport\Model\Export\Config as ExportConfig;
use Magento\Eav\Model\Entity\Collection\AbstractCollection;
use Magento\Eav\Model\Entity\Type;
use Magento\Eav\Model\ResourceModel\Entity\Attribute\Set\CollectionFactory as AttributeSetCollectionFactory;
use Magento\Framework\App\DeploymentConfig;
use Magento\Framework\App\ObjectManager;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Logger\Monolog;
use Magento\Framework\ObjectManagerInterface;
use Magento\Framework\Stdlib\DateTime\Timezone;
use Magento\Framework\TestFramework\Unit\Helper\MockCreationTrait;
use Magento\ImportExport\Model\Export\Adapter\AbstractAdapter;
use Magento\ImportExport\Model\Export\ConfigInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManager;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @SuppressWarnings(PHPMD)
 */
class AdvancedPricingTest extends TestCase
{
    use MockCreationTrait;

    /**
     * @var Timezone|MockObject
     */
    protected $localeDate;

    /**
     * @var Config|MockObject
     */
    protected $config;

    /**
     * @var ResourceConnection|MockObject
     */
    protected $resource;

    /**
     * @var StoreManagerInterface|MockObject
     */
    protected $storeManager;

    /**
     * @var LoggerInterface|MockObject
     */
    protected $logger;

    /**
     * @var CollectionFactory|MockObject
     */
    protected $collection;

    /**
     * @var AbstractCollection|MockObject
     */
    protected $abstractCollection;

    /**
     * @var ConfigInterface|MockObject
     */
    protected $exportConfig;

    /**
     * @var ProductFactory|MockObject
     */
    protected $productFactory;

    /**
     * @var MockObject
     */
    protected $attrSetColFactory;

    /**
     * @var CategoryCollectionFactory|MockObject
     */
    protected $categoryColFactory;

    /**
     * @var ItemFactory|MockObject
     */
    protected $itemFactory;

    /**
     * @var MockObject
     */
    protected $optionColFactory;

    /**
     * @var MockObject
     */
    protected $attributeColFactory;

    /**
     * @var Factory|MockObject
     */
    protected $typeFactory;

    /**
     * @var LinkTypeProvider|MockObject
     */
    protected $linkTypeProvider;

    /**
     * @var Composite|MockObject
     */
    protected $rowCustomizer;

    /**
     * @var StoreResolver|MockObject
     */
    protected $storeResolver;

    /**
     * @var GroupRepositoryInterface|MockObject
     */
    protected $groupRepository;

    /**
     * @var AbstractAdapter|MockObject
     */
    protected $writer;

    /**
     * @var AdvancedPricing|MockObject
     */
    protected $advancedPricing;

    /**
     * @var StubProduct|Product
     */
    protected $object;

    /**
     * Set Up
     */
    protected function setUp(): void
    {
        $this->localeDate = $this->createMock(Timezone::class);
        $this->config = $this->createPartialMock(Config::class, ['getEntityType']);
        $type = $this->createMock(Type::class);
        $this->config->method('getEntityType')->willReturn($type);
        $this->resource = $this->createMock(ResourceConnection::class);
        $this->storeManager = $this->createMock(StoreManager::class);
        $this->logger = $this->createMock(Monolog::class);
        $this->collection = $this->createMock(CollectionFactory::class);
        $this->abstractCollection = $this->createPartialMockWithReflection(
            AbstractCollection::class,
            [
                'setOrder',
                'setStoreId',
                'getAllIds',
                'clear',
            ]
        );
        $this->exportConfig = $this->createMock(ExportConfig::class);
        $this->productFactory = $this->createPartialMockWithReflection(
            ProductFactory::class,
            ['getTypeId', 'create']
        );
        $this->attrSetColFactory = $this->createPartialMockWithReflection(
            AttributeSetCollectionFactory::class,
            ['setEntityTypeFilter', 'create']
        );
        $this->categoryColFactory = $this->createPartialMockWithReflection(
            CategoryCollectionFactory::class,
            ['addNameToResult', 'create']
        );
        $this->itemFactory = $this->createMock(ItemFactory::class);
        $this->optionColFactory = $this->createMock(OptionCollectionFactory::class);
        $this->attributeColFactory = $this->createMock(AttributeCollectionFactory::class);
        $this->typeFactory = $this->createMock(Factory::class);
        $this->linkTypeProvider = $this->createMock(LinkTypeProvider::class);
        $this->rowCustomizer = $this->createMock(
            Composite::class
        );
        $this->storeResolver = $this->createMock(
            StoreResolver::class
        );
        $this->groupRepository = $this->createMock(GroupRepositoryInterface::class);
        $this->writer = $this->createPartialMock(
            AbstractAdapter::class,
            [
                'setHeaderCols',
                'writeRow',
                'getContents',
            ]
        );
        $constructorMethods = [
            'initTypeModels',
            'initAttributes',
            '_initStores',
            'initAttributeSets',
            'initWebsites',
            'initCategories'
        ];
        $mockAddMethods = [
            '_headerColumns'
        ];
        $mockMethods = array_merge($constructorMethods, [
            '_customHeadersMapping',
            '_prepareEntityCollection',
            '_getEntityCollection',
            'getWriter',
            'getExportData',
            '_customFieldsMapping',
            'getItemsPerPage',
            'paginateCollection',
            '_getHeaderColumns',
            '_getWebsiteCode',
            '_getCustomerGroupById',
            'correctExportData'
        ]);
        $this->advancedPricing = $this->createPartialMockWithReflection(
            AdvancedPricing::class,
            array_merge($mockAddMethods, $mockMethods)
        );

        // Configure constructor methods to return self
        foreach ($constructorMethods as $method) {
            $this->advancedPricing->method($method)->willReturnSelf();
        }

        // Set properties directly using reflection instead of calling constructor
        // to avoid parent constructor that needs ObjectManager
        $reflection = new \ReflectionClass($this->advancedPricing);

        $storeResolverProperty = $reflection->getProperty('_storeResolver');
        $storeResolverProperty->setValue($this->advancedPricing, $this->storeResolver);

        $groupRepositoryProperty = $reflection->getProperty('_groupRepository');
        $groupRepositoryProperty->setValue($this->advancedPricing, $this->groupRepository);

        $resourceProperty = $reflection->getProperty('_resource');
        $resourceProperty->setValue($this->advancedPricing, $this->resource);

        $loggerProperty = $reflection->getProperty('_logger');
        $loggerProperty->setValue($this->advancedPricing, $this->logger);
    }

    /**
     * Test export with zero condition
     */
    public function testExportZeroConditionCalls()
    {
        $itemsPerPage = 10;

        $this->advancedPricing->expects($this->once())->method('getWriter')->willReturn($this->writer);
        $this->advancedPricing
            ->expects($this->once())
            ->method('_getEntityCollection')
            ->willReturn($this->abstractCollection);
        $this->advancedPricing
            ->expects($this->once())
            ->method('_prepareEntityCollection')
            ->with($this->abstractCollection);
        $this->advancedPricing->expects($this->once())->method('getItemsPerPage')->willReturn($itemsPerPage);
        $this->abstractCollection->expects($this->once())->method('setOrder')->with('entity_id', 'asc');
        $this->abstractCollection->expects($this->once())->method('setStoreId')->with(Store::DEFAULT_STORE_ID);
        $this->abstractCollection->expects($this->once())->method('getAllIds')->with($itemsPerPage, 0)->willReturn([]);
        $this->advancedPricing->expects($this->never())->method('_getHeaderColumns');
        $this->writer->expects($this->never())->method('setHeaderCols');
        $this->writer->expects($this->never())->method('writeRow');
        $this->advancedPricing->expects($this->never())->method('getExportData');
        $this->advancedPricing->expects($this->never())->method('_customFieldsMapping');
        $this->writer->expects($this->once())->method('getContents');
        $this->advancedPricing->export();
    }

    /**
     * Test export for current page
     */
    public function testExportCurrentPageCalls()
    {
        $itemsPerPage = 10;
        $this->advancedPricing->expects($this->once())->method('getWriter')->willReturn($this->writer);
        $this->advancedPricing
            ->expects($this->exactly(2))
            ->method('_getEntityCollection')
            ->willReturn($this->abstractCollection);
        $this->advancedPricing
            ->expects($this->exactly(2))
            ->method('_prepareEntityCollection')
            ->with($this->abstractCollection);
        $this->advancedPricing->expects($this->exactly(2))->method('getItemsPerPage')->willReturn($itemsPerPage);
        $this->abstractCollection->expects($this->exactly(2))->method('setOrder')->with('entity_id', 'asc');
        $this->abstractCollection->expects($this->exactly(2))->method('setStoreId')->with(Store::DEFAULT_STORE_ID);
        $this->abstractCollection
            ->expects($this->exactly(2))
            ->method('getAllIds')
            ->willReturnCallback(function (int $limit, int $offset) use ($itemsPerPage) {
                static $calls = 0;
                ++$calls;
                if ($calls === 1) {
                    $this->assertSame($itemsPerPage, $limit);
                    $this->assertSame(0, $offset);
                    return [1];
                }

                $this->assertSame($itemsPerPage, $limit);
                $this->assertSame($itemsPerPage, $offset);
                return [];
            });
        $headers = [
            \Magento\AdvancedPricingImportExport\Model\Import\AdvancedPricing::COL_SKU,
            \Magento\AdvancedPricingImportExport\Model\Import\AdvancedPricing::COL_TIER_PRICE_WEBSITE,
            \Magento\AdvancedPricingImportExport\Model\Import\AdvancedPricing::COL_TIER_PRICE_CUSTOMER_GROUP,
            \Magento\AdvancedPricingImportExport\Model\Import\AdvancedPricing::COL_TIER_PRICE_QTY,
            \Magento\AdvancedPricingImportExport\Model\Import\AdvancedPricing::COL_TIER_PRICE,
            \Magento\AdvancedPricingImportExport\Model\Import\AdvancedPricing::COL_TIER_PRICE_TYPE,
        ];
        $this->writer->expects($this->once())->method('setHeaderCols')->with($headers);
        $webSite = 'All Websites [USD]';
        $userGroup = 'General';
        $this->advancedPricing->method('_getWebsiteCode')->willReturn($webSite);
        $this->advancedPricing->method('_getCustomerGroupById')->willReturn($userGroup);
        $data = [
            [
                'sku' => 'simpletest',
                'tier_price_website' => $webSite,
                'tier_price_customer_group' => $userGroup,
                'tier_price_qty' => '2',
                'tier_price' => '23',
            ]
        ];
        $this->advancedPricing->expects($this->once())->method('getExportData')->willReturn($data);
        $exportData = [
            'sku' => 'simpletest',
            'tier_price_website' => $webSite,
            'tier_price_customer_group' => $userGroup,
            'tier_price_qty' => '2',
            'tier_price' => '23',
        ];
        $this->advancedPricing
            ->method('correctExportData')
            ->willReturn($exportData);
        $this->writer->expects($this->once())->method('writeRow')->with($exportData);
        $this->writer->expects($this->once())->method('getContents');
        $this->advancedPricing->export();
    }

    public function testConstructorForwardsUnlimitedMemoryBudget(): void
    {
        $budget = 134217728;
        $deploymentConfig = $this->createMock(DeploymentConfig::class);
        $deploymentConfig->expects($this->once())
            ->method('get')
            ->with('catalog_export/unlimited_memory_budget', $budget)
            ->willReturnArgument(1);
        $objectManager = $this->createStub(ObjectManagerInterface::class);
        $objectManager->method('get')->willReturnMap([
            [ProductFilterInterface::class, $this->createStub(ProductFilterInterface::class)],
            [StockConfigurationInterface::class, $this->createStub(StockConfigurationInterface::class)],
            [DeploymentConfig::class, $deploymentConfig],
        ]);
        $instanceProperty = new \ReflectionProperty(ObjectManager::class, '_instance');
        $previousInstance = $instanceProperty->getValue();
        try {
            ObjectManager::setInstance($objectManager);
            $this->advancedPricing->__construct(
                $this->localeDate,
                $this->config,
                $this->resource,
                $this->storeManager,
                $this->logger,
                $this->collection,
                $this->exportConfig,
                $this->productFactory,
                $this->attrSetColFactory,
                $this->categoryColFactory,
                $this->itemFactory,
                $this->optionColFactory,
                $this->attributeColFactory,
                $this->typeFactory,
                $this->linkTypeProvider,
                $this->rowCustomizer,
                $this->storeResolver,
                $this->groupRepository,
                $budget
            );

            $this->assertSame(
                $budget,
                (new \ReflectionMethod(Product::class, 'getUnlimitedMemoryBudget'))->invoke($this->advancedPricing)
            );
        } finally {
            $instanceProperty->setValue(null, $previousInstance);
        }
    }

    #[DataProvider('unlimitedMemoryBudgetProvider')]
    public function testPaginationUsesSharedUnlimitedMemoryBudget(int|string $budget): void
    {
        $pricing = (new \ReflectionClass(AdvancedPricing::class))->newInstanceWithoutConstructor();
        $deploymentConfig = $this->createMock(DeploymentConfig::class);
        $deploymentConfig->expects($this->once())
            ->method('get')
            ->with('catalog_export/unlimited_memory_budget', 8589934592)
            ->willReturn($budget);
        $productReflection = new \ReflectionClass(Product::class);
        $productReflection->getProperty('deploymentConfig')->setValue($pricing, $deploymentConfig);
        $productReflection->getProperty('estimatedMemoryPerProduct')->setValue($pricing, 3000000.0);

        $previousMemoryLimit = ini_get('memory_limit');
        ini_set('memory_limit', '-1');
        try {
            if ((int)$budget === 1) {
                $this->expectException(LocalizedException::class);
                $this->expectExceptionMessage('The export memory budget is too small for the current workload.');
            }

            $itemsPerPage = (new \ReflectionMethod(AdvancedPricing::class, 'getItemsPerPage'))->invoke($pricing);
            $memoryUsage = $productReflection->getProperty('currentMemoryUsage')->getValue($pricing);
            $expectedPageSize = (int)floor(((int)((int)$budget * 0.8) - $memoryUsage) / 3000000);
            $this->assertSame(min(5000, $expectedPageSize), $itemsPerPage);
        } finally {
            ini_set('memory_limit', $previousMemoryLimit);
        }
    }

    public static function unlimitedMemoryBudgetProvider(): array
    {
        return [
            'deployment override' => ['4294967296'],
            'insufficient deployment override' => [1],
        ];
    }

    /**
     * tearDown
     */
    protected function tearDown(): void
    {
        unset($this->object);
    }

    /**
     * Get any object property value.
     *
     * @param $object
     * @param $property
     * @return mixed
     * @throws \ReflectionException
     */
    protected function getPropertyValue($object, $property)
    {
        $reflection = new \ReflectionClass(get_class($object));
        $reflectionProperty = $reflection->getProperty($property);
        return $reflectionProperty->getValue($object);
    }

    /**
     * Set object property value.
     *
     * @param $object
     * @param $property
     * @param $value
     * @return mixed
     * @throws \ReflectionException
     */
    protected function setPropertyValue(&$object, $property, $value)
    {
        $reflection = new \ReflectionClass(get_class($object));
        $reflectionProperty = $reflection->getProperty($property);
        $reflectionProperty->setValue($object, $value);
        return $object;
    }
}
