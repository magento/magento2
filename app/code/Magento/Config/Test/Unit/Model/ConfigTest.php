<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Config\Test\Unit\Model;

use Magento\Config\Model\Config;
use Magento\Config\Model\Config\Loader;
use Magento\Config\Model\Config\Reader\Source\Deployed\SettingChecker;
use Magento\Config\Model\Config\Structure;
use Magento\Config\Model\Config\Structure\Element\Field;
use Magento\Config\Model\Config\Structure\Element\Group;
use Magento\Config\Model\Config\Structure\Reader;
use Magento\Framework\App\Config\ReinitableConfigInterface;
use Magento\Framework\App\Config\Value;
use Magento\Framework\App\Config\ValueFactory;
use Magento\Framework\App\ScopeInterface;
use Magento\Framework\App\ScopeResolverInterface;
use Magento\Framework\App\ScopeResolverPool;
use Magento\Framework\DB\Transaction;
use Magento\Framework\DB\TransactionFactory;
use Magento\Framework\Event\ManagerInterface;
use Magento\Framework\MessageQueue\PoisonPill\PoisonPillPutInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Framework\TestFramework\Unit\Helper\MockCreationTrait;
use Magento\Store\Model\ScopeTypeNormalizer;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Model\Website;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class ConfigTest extends TestCase
{
    use MockCreationTrait;

    /**
     * @var Config
     */
    private $model;

    /**
     * @var ManagerInterface|MockObject
     */
    private $eventManagerMock;

    /**
     * @var Reader|MockObject
     */
    private $structureReaderMock;

    /**
     * @var TransactionFactory|MockObject
     */
    private $transFactoryMock;

    /**
     * @var ReinitableConfigInterface|MockObject
     */
    private $appConfigMock;

    /**
     * @var Loader|MockObject
     */
    private $configLoaderMock;

    /**
     * @var ValueFactory|MockObject
     */
    private $dataFactoryMock;

    /**
     * @var StoreManagerInterface|MockObject
     */
    private $storeManager;

    /**
     * @var Structure|MockObject
     */
    private $configStructure;

    /**
     * @var SettingChecker|MockObject
     */
    private $settingsChecker;

    /**
     * @var ScopeResolverPool|MockObject
     */
    private $scopeResolverPool;

    /**
     * @var ScopeResolverInterface|MockObject
     */
    private $scopeResolver;

    /**
     * @var ScopeInterface|MockObject
     */
    private $scope;

    /**
     * @var ScopeTypeNormalizer|MockObject
     */
    private $scopeTypeNormalizer;

    /**
     * @var ObjectManager
     */
    private $objectManager;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->objectManager = new ObjectManager($this);
        $this->eventManagerMock = $this->createMock(ManagerInterface::class);
        $this->structureReaderMock = $this->createPartialMockWithReflection(
            Reader::class,
            ['getConfiguration']
        );
        $this->configStructure = $this->createMock(Structure::class);

        $this->structureReaderMock->expects(
            $this->any()
        )->method(
            'getConfiguration'
        )->willReturn(
            $this->configStructure
        );

        $this->transFactoryMock = $this->createPartialMockWithReflection(
            TransactionFactory::class,
            ['addObject', 'create']
        );
        $this->appConfigMock = $this->createMock(ReinitableConfigInterface::class);
        $this->configLoaderMock = $this->createPartialMock(
            Loader::class,
            ['getConfigByPath']
        );
        $this->dataFactoryMock = $this->createMock(ValueFactory::class);

        $this->storeManager = $this->createMock(StoreManagerInterface::class);

        $this->settingsChecker = $this
            ->createMock(SettingChecker::class);

        $this->scopeResolverPool = $this->createMock(ScopeResolverPool::class);
        $this->scopeResolver = $this->createMock(ScopeResolverInterface::class);
        $this->scopeResolverPool->method('get')
            ->willReturn($this->scopeResolver);
        $this->scope = $this->createMock(ScopeInterface::class);
        $this->scopeResolver->method('getScope')
            ->willReturn($this->scope);

        $this->scopeTypeNormalizer = $this->createMock(ScopeTypeNormalizer::class);

        $stubPillPut = $this->createMock(PoisonPillPutInterface::class);

        $this->model = new Config(
            $this->appConfigMock,
            $this->eventManagerMock,
            $this->configStructure,
            $this->transFactoryMock,
            $this->configLoaderMock,
            $this->dataFactoryMock,
            $this->storeManager,
            $this->settingsChecker,
            [],
            $this->scopeResolverPool,
            $this->scopeTypeNormalizer,
            $stubPillPut
        );
    }

    /**
     * @return void
     */
    public function testSaveDoesNotDoAnythingIfGroupsAreNotPassed(): void
    {
        $this->appConfigMock->expects($this->never())
            ->method('reinit');
        $this->configLoaderMock->expects($this->never())->method('getConfigByPath');
        $this->model->save();
    }

    /**
     * @return void
     */
    public function testSaveEmptiesNonSetArguments(): void
    {
        $this->appConfigMock->expects($this->never())
            ->method('reinit');
        $this->structureReaderMock->expects($this->never())->method('getConfiguration');
        $this->assertNull($this->model->getSection());
        $this->assertNull($this->model->getWebsite());
        $this->assertNull($this->model->getStore());
        $this->model->save();
        $this->assertSame('', $this->model->getSection());
        $this->assertSame('', $this->model->getWebsite());
        $this->assertSame('', $this->model->getStore());
    }

    /**
     * @return void
     */
    public function testSaveToCheckAdminSystemConfigChangedSectionEvent(): void
    {
        $this->appConfigMock->expects($this->exactly(2))
            ->method('reinit');
        $transactionMock = $this->createMock(Transaction::class);

        $this->transFactoryMock->expects($this->any())->method('create')->willReturn($transactionMock);

        $this->configLoaderMock->expects($this->any())->method('getConfigByPath')->willReturn([]);

        $this->eventManagerMock
            ->method('dispatch')
            ->willReturnCallback(function ($arg1, $arg2) {
                if ($arg1== 'admin_system_config_changed_section_' &&
                    (array_key_exists('website', $arg2) || array_key_exists('store', $arg2))) {
                    return null;
                }
            });

        $this->model->setGroups(['1' => ['data']]);
        $this->model->save();
    }

    /**
     * @return void
     */
    public function testDoNotSaveReadOnlyFields(): void
    {
        $this->appConfigMock->expects($this->exactly(2))
            ->method('reinit');
        $transactionMock = $this->createMock(Transaction::class);
        $this->transFactoryMock->expects($this->any())->method('create')->willReturn($transactionMock);

        $this->settingsChecker->expects($this->any())->method('isReadOnly')->willReturn(true);
        $this->configLoaderMock->expects($this->any())->method('getConfigByPath')->willReturn([]);

        $this->model->setGroups(['1' => ['fields' => ['key' => ['data']]]]);
        $this->model->setSection('section');

        $group = $this->createMock(Group::class);
        $group->method('getPath')->willReturn('section/1');

        $field = $this->createMock(Field::class);
        $field->method('getGroupPath')->willReturn('section/1');
        $field->method('getId')->willReturn('key');

        $this->configStructure
            ->method('getElement')
            ->willReturnCallback(fn($param) => match ([$param]) {
                ['section/1'] => $group,
                ['section/1/key'] => $field
            });

        $backendModel = $this->createPartialMock(
            Value::class,
            ['addData']
        );
        $this->dataFactoryMock->expects($this->any())->method('create')->willReturn($backendModel);

        $this->transFactoryMock->expects($this->never())->method('addObject');
        $backendModel->expects($this->never())->method('addData');

        $this->model->save();
    }

    /**
     * @return void
     */
    public function testSaveToCheckScopeDataSet(): void
    {
        $this->appConfigMock->expects($this->exactly(2))
            ->method('reinit');
        $transactionMock = $this->createMock(Transaction::class);
        $this->transFactoryMock->expects($this->any())->method('create')->willReturn($transactionMock);

        $this->configLoaderMock->expects($this->any())->method('getConfigByPath')->willReturn([]);

        $this->eventManagerMock
            ->method('dispatch')
            ->willReturnCallback(function ($arg1, $arg2) {
                if ($arg1== 'admin_system_config_changed_section_' &&
                    (array_key_exists('website', $arg2) || array_key_exists('store', $arg2))) {
                    return null;
                }
            });

        $group = $this->createMock(Group::class);
        $group->method('getPath')->willReturn('section/1');

        $field = $this->createMock(Field::class);
        $field->method('getGroupPath')->willReturn('section/1');
        $field->method('getId')->willReturn('key');

        $this->configStructure
            ->method('getElement')
            ->willReturnCallback(fn($param) => match ([$param]) {
                ['section/1'] => $group,
                ['section/1/key'] => $field
            });

        $this->scopeResolver->expects($this->atLeastOnce())
            ->method('getScope')
            ->with('1')
            ->willReturn($this->scope);
        $this->scope->expects($this->atLeastOnce())
            ->method('getScopeType')
            ->willReturn('website');
        $this->scope->expects($this->atLeastOnce())
            ->method('getId')
            ->willReturn(1);
        $this->scope->expects($this->atLeastOnce())
            ->method('getCode')
            ->willReturn('website_code');
        $this->scopeTypeNormalizer->expects($this->atLeastOnce())
            ->method('normalize')
            ->with('website')
            ->willReturn('websites');
        $website = $this->createMock(Website::class);
        $this->storeManager->expects($this->any())->method('getWebsites')->willReturn([$website]);
        $this->storeManager->expects($this->any())->method('isSingleStoreMode')->willReturn(true);

        $this->model->setWebsite('1');
        $this->model->setSection('section');
        $this->model->setGroups(['1' => ['fields' => ['key' => ['data']]]]);

        $backendModel = $this->createPartialMockWithReflection(
            Value::class,
            ['setPath', 'addData', '__sleep', '__wakeup']
        );
        $backendModel->expects($this->once())
            ->method('addData')
            ->with([
                'field' => 'key',
                'groups' => [1 => ['fields' => ['key' => ['data']]]],
                'group_id' => null,
                'scope' => 'websites',
                'scope_id' => 1,
                'scope_code' => 'website_code',
                'field_config' => null,
                'fieldset_data' => ['key' => null]
            ]);
        $backendModel->expects($this->once())
            ->method('setPath')
            ->with('section/1/key')
            ->willReturn($backendModel);

        $this->dataFactoryMock->expects($this->any())->method('create')->willReturn($backendModel);

        $this->model->save();
    }

    /**
     * A save in single store mode deletes the values of the scopes that the admin does not show,
     * for the fields whose value the save has changed.
     *
     * @param bool $showInDefault
     * @param string $fieldType
     * @param string $valueBeforeSave
     * @param string $valueAfterSave
     * @param int[] $expectedDeletedIds
     * @param string[] $expectedChangedPaths
     * @return void
     * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
     */
    #[DataProvider('saveInSingleStoreModeDataProvider')]
    public function testSaveInSingleStoreModeDeletesHiddenScopeValues(
        bool $showInDefault,
        string $fieldType,
        string $valueBeforeSave,
        string $valueAfterSave,
        array $expectedDeletedIds,
        array $expectedChangedPaths
    ): void {
        $deleteTransaction = $this->createMock(Transaction::class);
        $saveTransaction = $this->createMock(Transaction::class);
        $hiddenDeleteTransaction = $this->createMock(Transaction::class);
        $this->transFactoryMock->method('create')
            ->willReturnOnConsecutiveCalls($deleteTransaction, $saveTransaction, $hiddenDeleteTransaction);
        $this->appConfigMock->method('getValue')
            ->with('section/1/key', $showInDefault ? 'default' : 'websites', $showInDefault ? '' : 'base')
            ->willReturnOnConsecutiveCalls($valueBeforeSave, $valueAfterSave);

        $this->configLoaderMock->method('getConfigByPath')
            ->willReturnCallback(
                fn ($path, $scope, $scopeId) => match ([$path, $scope, $scopeId]) {
                    ['section', 'websites', 1] => [
                        'section/1/key' => ['path' => 'section/1/key', 'value' => 'a', 'config_id' => 10],
                        'section/1/other' => ['path' => 'section/1/other', 'value' => 'b', 'config_id' => 11],
                    ],
                    ['section', 'stores', 2] => [
                        'section/1/key' => ['path' => 'section/1/key', 'value' => 'c', 'config_id' => 20],
                    ],
                    default => [],
                }
            );

        $group = $this->createMock(Group::class);
        $group->method('getPath')->willReturn('section/1');
        $field = $this->createMock(Field::class);
        $field->method('getGroupPath')->willReturn('section/1');
        $field->method('getId')->willReturn('key');
        $field->method('showInDefault')->willReturn($showInDefault);
        $field->method('getType')->willReturn($fieldType);
        $this->configStructure->method('getElement')
            ->willReturnCallback(
                fn ($param) => match ([$param]) {
                    ['section/1'] => $group,
                    ['section/1/key'] => $field
                }
            );

        $this->scope->method('getScopeType')->willReturn('default');
        $this->scope->method('getId')->willReturn(0);
        $this->scope->method('getCode')->willReturn('');
        $this->scopeTypeNormalizer->method('normalize')->willReturn('default');

        $website = $this->createMock(Website::class);
        $website->method('getId')->willReturn(1);
        $website->method('getCode')->willReturn('base');
        $store = $this->createMock(Store::class);
        $store->method('getId')->willReturn(2);
        $this->storeManager->method('getWebsites')->willReturn([$website]);
        $this->storeManager->method('getStores')->willReturn([$store]);
        $this->storeManager->method('isSingleStoreMode')->willReturn(true);

        $this->dataFactoryMock->method('create')
            ->willReturnCallback(
                fn () => $this->createPartialMockWithReflection(Value::class, ['__sleep', '__wakeup'])
            );

        $deletedIds = [];
        $deleteTransaction->expects($this->never())->method('addObject');
        $hiddenDeleteTransaction->method('addObject')
            ->willReturnCallback(
                function ($value) use (&$deletedIds, $hiddenDeleteTransaction) {
                    $deletedIds[] = $value->getConfigId();
                    return $hiddenDeleteTransaction;
                }
            );
        $hiddenDeleteTransaction->expects($expectedDeletedIds ? $this->once() : $this->never())->method('delete');
        $saveTransaction->expects($this->once())->method('addObject');
        $this->eventManagerMock->expects($this->once())
            ->method('dispatch')
            ->with(
                'admin_system_config_changed_section_section',
                $this->callback(
                    fn (array $data) => $data['changed_paths'] === $expectedChangedPaths
                )
            );

        $this->model->setSection('section');
        $this->model->setGroups(['1' => ['fields' => ['key' => ['value' => 'new']]]]);
        $this->model->save();

        $this->assertSame($expectedDeletedIds, $deletedIds);
    }

    /**
     * @return array
     */
    public static function saveInSingleStoreModeDataProvider(): array
    {
        return [
            'field changed in the default scope: website and store view values are deleted' => [
                true,
                'text',
                'old',
                'new',
                [10, 20],
                ['section/1/key']
            ],
            'field changed for the website: only the store view value is deleted' => [
                false,
                'text',
                'old',
                'new',
                [20],
                ['section/1/key']
            ],
            'field sent with the value it already has: nothing is deleted' => [
                true,
                'text',
                'old',
                'old',
                [],
                ['section/1/key']
            ],
            'same options of a multiselect in another order: nothing is deleted' => [
                true,
                'multiselect',
                'US,GB',
                'GB,US',
                [],
                ['section/1/key']
            ],
            'other options of a multiselect: website and store view values are deleted' => [
                true,
                'multiselect',
                'US,GB',
                'GB,PT',
                [10, 20],
                ['section/1/key']
            ],
            'text field with its parts in another order: website and store view values are deleted' => [
                true,
                'text',
                'US,GB',
                'GB,US',
                [10, 20],
                ['section/1/key']
            ],
        ];
    }

    /**
     * @param string $path
     * @param string $value
     * @param string $section
     * @param array $groups
     *
     * @return void
     */
    #[DataProvider('setDataByPathDataProvider')]
    public function testSetDataByPath(string $path, string $value, string $section, array $groups): void
    {
        $this->model->setDataByPath($path, $value);
        $this->assertEquals($section, $this->model->getData('section'));
        $this->assertEquals($groups, $this->model->getData('groups'));
    }

    /**
     * @return array
     */
    public static function setDataByPathDataProvider(): array
    {
        return [
            'depth 3' => [
                'a/b/c',
                'value1',
                'a',
                [
                    'b' => [
                        'fields' => [
                            'c' => ['value' => 'value1']
                        ],
                    ],
                ],
            ],
            'depth 5' => [
                'a/b/c/d/e',
                'value1',
                'a',
                [
                    'b' => [
                        'groups' => [
                            'c' => [
                                'groups' => [
                                    'd' => [
                                        'fields' => [
                                            'e' => ['value' => 'value1']
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }

    /**
     * @return void
     */
    public function testSetDataByPathEmpty(): void
    {
        $this->expectException('UnexpectedValueException');
        $this->expectExceptionMessage('Path must not be empty');
        $this->model->setDataByPath('', 'value');
    }

    /**
     * @param string $path
     *
     * @return void
     */
    #[DataProvider('setDataByPathWrongDepthDataProvider')]
    public function testSetDataByPathWrongDepth(string $path): void
    {
        $currentDepth = count(explode('/', $path));
        $expectedException = 'Minimal depth of configuration is 3. Your configuration depth is ' . $currentDepth;
        $this->expectException(\UnexpectedValueException::class);
        $this->expectExceptionMessage($expectedException);
        $value = 'value';
        $this->model->setDataByPath($path, $value);
    }

    /**
     * @return array
     */
    public static function setDataByPathWrongDepthDataProvider(): array
    {
        return [
            'depth 2' => ['section/group'],
            'depth 1' => ['section']
        ];
    }
}
