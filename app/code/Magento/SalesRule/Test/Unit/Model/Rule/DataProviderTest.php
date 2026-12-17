<?php
/**
 * Copyright 2016 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\SalesRule\Test\Unit\Model\Rule;

use Magento\Framework\App\ErrorHandler;
use Magento\Framework\App\Request\DataPersistorInterface;
use Magento\Framework\Registry;
use Magento\Framework\TestFramework\Unit\Helper\MockCreationTrait;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\SalesRule\Model\ResourceModel\Rule\Collection;
use Magento\SalesRule\Model\ResourceModel\Rule\CollectionFactory;
use Magento\SalesRule\Model\Rule;
use Magento\SalesRule\Model\Rule\DataProvider;
use Magento\SalesRule\Model\Rule\Metadata\ValueProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class DataProviderTest extends TestCase
{
    use MockCreationTrait;
    /**
     * @var DataProvider
     */
    protected $model;

    /**
     * @var MockObject
     */
    protected $collectionFactoryMock;

    /**
     * @var MockObject
     */
    protected $storeMock;

    /**
     * @var MockObject
     */
    protected $groupRepositoryMock;

    /**
     * @var MockObject
     */
    protected $searchCriteriaBuilderMock;

    /**
     * @var MockObject
     */
    protected $dataObjectMock;

    /**
     * @var MockObject
     */
    protected $collectionMock;

    private DataPersistorInterface&MockObject $dataPersistorMock;

    protected function setUp(): void
    {
        $this->collectionFactoryMock = $this->createPartialMock(
            CollectionFactory::class,
            ['create']
        );

        $this->collectionMock = $this->createMock(Collection::class);
        $this->collectionFactoryMock->expects($this->once())->method('create')->willReturn($this->collectionMock);
        $ruleStub = $this->createStub(Rule::class);
        $metaDataValueProviderMock = $this->getMockBuilder(ValueProvider::class)
            ->disableOriginalConstructor()
            ->getMock();
        $registryMock = $this->createMock(Registry::class);
        $registryMock->expects($this->once())
            ->method('registry')
            ->willReturn($ruleStub);
        $metaDataValueProviderMock->expects($this->once())->method('getMetadataValues')->willReturn(['data']);
        $this->dataPersistorMock = $this->createMock(DataPersistorInterface::class);
        $this->model = (new ObjectManager($this))->getObject(
            DataProvider::class,
            [
                'name' => 'Name',
                'primaryFieldName' => 'Primary',
                'requestFieldName' => 'Request',
                'collectionFactory' => $this->collectionFactoryMock,
                'registry' => $registryMock,
                'metadataValueProvider' => $metaDataValueProviderMock,
                'dataPersistor' => $this->dataPersistorMock
            ]
        );
    }

    public function testGetData()
    {
        $ruleId = 42;
        $ruleData = ['name' => 'Sales Price Rule', 'store_labels' => ['1' => 'Store Label']];

        $ruleMock = $this->createPartialMockWithReflection(
            Rule::class,
            [
                'getDiscountAmount',
                'setDiscountAmount',
                'getDiscountQty',
                'setDiscountQty',
                'load',
                'getId',
                'getData',
                'getStoreLabels'
            ]
        );
        $this->collectionMock->expects($this->once())->method('getItems')->willReturn([$ruleMock]);

        $ruleMock->expects($this->atLeastOnce())->method('getId')->willReturn($ruleId);
        $ruleMock->expects($this->once())->method('load')->willReturnSelf();
        $ruleMock->expects($this->once())->method('getData')->willReturn($ruleData);
        $ruleMock->expects($this->once())->method('getDiscountAmount')->willReturn(50.000);
        $ruleMock->expects($this->once())->method('setDiscountAmount')->with(50)->willReturn($ruleMock);
        $ruleMock->expects($this->once())->method('getDiscountQty')->willReturn(20.010);
        $ruleMock->expects($this->once())->method('setDiscountQty')->with(20.01)->willReturn($ruleMock);
        $ruleMock->expects($this->once())->method('getStoreLabels')->willReturn(["1" => "Store Label"]);
        $this->dataPersistorMock->expects($this->once())->method('get')->with('sale_rule')->willReturn(null);

        $this->assertEquals([$ruleId => $ruleData], $this->model->getData());
        // Load from object-cache the second time
        $this->assertEquals([$ruleId => $ruleData], $this->model->getData());
    }

    public function testGetDataRestoresPersistedRuleWithoutId(): void
    {
        $ruleData = ['name' => 'Cart Price Rule'];
        $rule = $this->createMock(Rule::class);
        $rule->expects($this->once())->method('setData')->with($ruleData)->willReturnSelf();
        $rule->method('getId')->willReturn(null);
        $rule->method('getData')->willReturn($ruleData);
        $this->collectionMock->method('getItems')->willReturn([]);
        $this->collectionMock->expects($this->once())->method('getNewEmptyItem')->willReturn($rule);
        $this->dataPersistorMock->method('get')->with('sale_rule')->willReturn($ruleData);
        $this->dataPersistorMock->expects($this->once())->method('clear')->with('sale_rule');

        $previousErrorReporting = error_reporting(error_reporting() | E_DEPRECATED);
        set_error_handler([new ErrorHandler(), 'handler'], E_DEPRECATED);
        try {
            $result = $this->model->getData();
        } finally {
            restore_error_handler();
            error_reporting($previousErrorReporting);
        }

        $this->assertSame(['' => $ruleData], $result);
    }
}
