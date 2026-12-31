<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Cms\Test\Unit\Ui\Component\Listing\Column;

use Magento\Cms\Ui\Component\Listing\Column\PageActions;
use Magento\Cms\ViewModel\Page\Grid\UrlBuilder;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Escaper;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponent\Processor;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Test for Magento\Cms\Ui\Component\Listing\Column\PageActions class.
 *
 */
class PageActionsTest extends TestCase
{

    /**
     * @var UrlInterface|MockObject
     */
    private $urlBuilderMock;

    /**
     * @var UrlBuilder|MockObject
     */
    private $scopeUrlBuilderMock;

    /**
     * @var ContextInterface|MockObject
     */
    private $contextMock;

    /**
     * @var Processor|MockObject
     */
    private $processorMock;

    /**
     * @var Escaper|MockObject
     */
    private $escaperMock;

    /**
     * @var AuthorizationInterface|MockObject
     */
    private $authorizationMock;

    /**
     * @var PageActions
     */
    private $model;

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        $this->urlBuilderMock = $this->createMock(UrlInterface::class);
        $this->scopeUrlBuilderMock = $this->createMock(UrlBuilder::class);
        $this->processorMock = $this->createMock(Processor::class);
        $this->contextMock = $this->createMock(ContextInterface::class);
        $this->escaperMock = $this->getMockBuilder(Escaper::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['escapeHtml'])
            ->getMock();

        $this->authorizationMock = $this->createMock(AuthorizationInterface::class);

        $objectManager = new ObjectManager($this);

        $this->model = $objectManager->getObject(
            PageActions::class,
            [
                'urlBuilder' => $this->urlBuilderMock,
                'context' => $this->contextMock,
                'scopeUrlBuilder' => $this->scopeUrlBuilderMock,
                'authorization' => $this->authorizationMock
            ]
        );

        $objectManager->setBackwardCompatibleProperty($this->model, 'escaper', $this->escaperMock);
    }

    /**
     * Verify Prepare Items by page Id.
     *
     * @param int $pageId
     * @param string $title
     * @param string $name
     * @param array $items
     * @param array $expectedItems
     * @return void
     */
    #[DataProvider('configDataProvider')]
    public function testPrepareItemsByPageId(
        int $pageId,
        string $title,
        string $name,
        array $items,
        array $expectedItems
    ):void {
        $this->contextMock->expects($this->never())
            ->method('getProcessor')
            ->willReturn($this->processorMock);
        $this->authorizationMock->method('isAllowed')->willReturn(true);
        $this->escaperMock->expects(static::once())
            ->method('escapeHtml')
            ->with($title)
            ->willReturn($title);
        // Configure mocks and object data
        $this->urlBuilderMock->expects($this->any())
            ->method('getUrl')
            ->willReturnMap(
                [
                    [
                        PageActions::CMS_URL_PATH_EDIT,
                        [
                            'page_id' => $pageId
                        ],
                        'test/url/edit',
                    ],
                    [
                        PageActions::CMS_URL_PATH_DELETE,
                        [
                            'page_id' => $pageId
                        ],
                        'test/url/delete',
                    ],
                ]
            );

        $this->scopeUrlBuilderMock->expects($this->any())
            ->method('getUrl')
            ->willReturn('test/url/view');

        $this->model->setName($name);
        $items = $this->model->prepareDataSource($items);
        // Run test
        $this->assertEquals($expectedItems, $items['data']['items']);
    }

    /**
     * Verify that edit and delete actions are displayed according to the granted permissions.
     *
     * @param bool $isSaveAllowed
     * @param bool $isDeleteAllowed
     * @param array $expectedActions
     * @return void
     */
    #[DataProvider('permissionsDataProvider')]
    public function testActionsDependOnPermissions(
        bool $isSaveAllowed,
        bool $isDeleteAllowed,
        array $expectedActions
    ): void {
        $this->authorizationMock->expects($this->exactly(2))
            ->method('isAllowed')
            ->willReturnMap(
                [
                    ['Magento_Cms::save', null, $isSaveAllowed],
                    ['Magento_Cms::page_delete', null, $isDeleteAllowed],
                ]
            );
        $this->model->setName('item_name');

        $dataSource = $this->model->prepareDataSource(
            [
                'data' => [
                    'items' => [
                        ['page_id' => 1, 'title' => 'First page', 'identifier' => 'first'],
                        ['page_id' => 2, 'title' => 'Second page', 'identifier' => 'second'],
                    ]
                ]
            ]
        );

        foreach ($dataSource['data']['items'] as $item) {
            $this->assertSame($expectedActions, array_keys($item['item_name']));
        }
    }

    /**
     * Data provider for testActionsDependOnPermissions
     *
     * @return array
     */
    public static function permissionsDataProvider(): array
    {
        return [
            'save and delete are allowed' => [true, true, ['edit', 'delete', 'preview']],
            'only save is allowed' => [true, false, ['edit', 'preview']],
            'only delete is allowed' => [false, true, ['delete', 'preview']],
            'nothing is allowed' => [false, false, ['preview']],
        ];
    }

    /**
     * Data provider for testPrepareItemsByPageId
     *
     * @return array
     */
    public static function configDataProvider():array
    {
        $pageId = 1;
        $title = 'page title';
        $identifier = 'page_identifier';
        $name = 'item_name';

        return [
            [
                'pageId' => $pageId,
                'title' => $title,
                'name' => $name,
                'items' => [
                    'data' => [
                        'items' => [
                            [
                                'page_id' => $pageId,
                                'title' => $title,
                                'identifier' => $identifier
                            ]
                        ]
                    ]
                ],
                'expectedItems' => [
                    [
                        'page_id' => $pageId,
                        'title' => $title,
                        'identifier' => $identifier,
                        $name => [
                            'edit' => [
                                'href' => 'test/url/edit',
                                'label' => __('Edit'),
                            ],
                            'delete' => [
                                'href' => 'test/url/delete',
                                'label' => __('Delete'),
                                'confirm' => [
                                    'title' => __('Delete %1', $title),
                                    'message' => __('Are you sure you want to delete a %1 record?', $title),
                                ],
                                'post' => true,
                            ],
                            'preview' => [
                                'href' => 'test/url/view',
                                'label' => __('View'),
                                'target' => '_blank'
                            ]
                        ],
                    ],
                ]
            ]
        ];
    }
}
