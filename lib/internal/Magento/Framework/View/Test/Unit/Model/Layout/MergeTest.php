<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Framework\View\Test\Unit\Model\Layout;

use Magento\Framework\App\State;
use Magento\Framework\Cache\FrontendInterface;
use Magento\Framework\Config\Dom\ValidationSchemaException;
use Magento\Framework\Filesystem\File\ReadFactory;
use Magento\Framework\Filesystem\File\ReadInterface;
use Magento\Framework\Phrase;
use Magento\Framework\Serialize\SerializerInterface;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Framework\Url\ScopeInterface;
use Magento\Framework\View\Design\ThemeInterface;
use Magento\Framework\View\EntitySpecificHandlesList;
use Magento\Framework\View\File;
use Magento\Framework\View\File\CollectorInterface;
use Magento\Framework\View\Layout\LayoutCacheKeyInterface;
use Magento\Framework\View\Model\Layout\Merge;
use Magento\Framework\View\Model\Layout\Update\Validator;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class MergeTest extends TestCase
{
    /**
     * @var Merge
     */
    private $model;

    /**
     * @var ObjectManager
     */
    private $objectManagerHelper;

    /**
     * @var ScopeInterface|MockObject
     */
    private $scope;

    /**
     * @var FrontendInterface|MockObject
     */
    private $cache;

    /**
     * @var Validator|MockObject
     */
    private $layoutValidator;

    /**
     * @var SerializerInterface|MockObject
     */
    private $serializer;

    /**
     * @var LoggerInterface|MockObject
     */
    private $logger;

    /**
     * @var State|MockObject
     */
    private $appState;

    /**
     * @var LayoutCacheKeyInterface|MockObject
     */
    protected $layoutCacheKeyMock;
    /**
     * @var ThemeInterface|MockObject
     */
    private $theme;

    protected function setUp(): void
    {
        $this->objectManagerHelper = new ObjectManager($this);

        $this->scope = $this->createMock(ScopeInterface::class);
        $this->cache = $this->createMock(FrontendInterface::class);
        $this->layoutValidator = $this->getMockBuilder(Validator::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->logger = $this->createMock(LoggerInterface::class);
        $this->serializer = $this->createMock(SerializerInterface::class);
        $this->appState = $this->getMockBuilder(State::class)
            ->disableOriginalConstructor()
            ->getMock();

        $this->layoutCacheKeyMock = $this->createMock(LayoutCacheKeyInterface::class);
        $this->layoutCacheKeyMock->expects($this->any())
            ->method('getCacheKeys')
            ->willReturn([]);

        $this->theme = $this->createMock(ThemeInterface::class);

        $this->model = $this->objectManagerHelper->getObject(
            Merge::class,
            [
                'scope' => $this->scope,
                'cache' => $this->cache,
                'layoutValidator' => $this->layoutValidator,
                'logger' => $this->logger,
                'appState' => $this->appState,
                'layoutCacheKey' => $this->layoutCacheKeyMock,
                'serializer' => $this->serializer,
                'theme' => $this->theme,
            ]
        );
    }

    public function testValidateMergedLayoutThrowsException()
    {
        $this->expectException('Magento\Framework\Config\Dom\ValidationSchemaException');
        $this->expectExceptionMessage('Processed schema file is not valid.');
        $messages = [
            'Please correct the XSD data and try again.',
        ];
        $this->scope->expects($this->once())->method('getId')->willReturn(1);
        $this->layoutValidator->expects($this->once())
            ->method('isValid')
            ->willThrowException(
                new ValidationSchemaException(
                    new Phrase('Processed schema file is not valid.')
                )
            );
        $this->layoutValidator->expects($this->once())
            ->method('getMessages')
            ->willReturn($messages);
        $this->appState->expects($this->once())
            ->method('getMode')
            ->willReturn(State::MODE_DEVELOPER);

        $this->model->load();
    }

    /**
     * Test that merged layout is saved to cache if it wasn't cached before.
     */
    public function testSaveToCache()
    {
        $this->scope->expects($this->once())->method('getId')->willReturn(1);
        $this->theme->method('getArea')->willReturn('frontend');
        $this->theme->method('getId')->willReturn(1);
        $cacheKey = 'LAYOUT_frontend_STORE1_1d41d8cd98f00b204e9800998ecf8427e_page_layout_merged';
        $this->cache->expects($this->once())
            ->method('save')
            ->with(null, $cacheKey, [], 31536000);

        $this->model->load();
    }

    /**
     * Test that merged layout is not re-saved to cache when it was loaded from cache.
     */
    public function testNoSaveToCacheWhenCachePresent()
    {
        $cacheValue = [
            "pageLayout" => "1column",
            "layout"     => "<body></body>"
        ];

        $this->scope->expects($this->once())->method('getId')->willReturn(1);
        $this->cache->expects($this->once())->method('load')->willReturn(json_encode($cacheValue));
        $this->serializer->expects($this->once())->method('unserialize')->willReturn($cacheValue);
        $this->cache->expects($this->never())->method('save');

        $this->model->load();
    }

    /**
     * Entity-specific handles with no DB content must be excluded from the cache key.
     */
    public function testGetCacheIdExcludesEntitySpecificHandlesWithNoDbContent()
    {
        $this->theme->method('getArea')->willReturn('frontend');
        $this->theme->method('getId')->willReturn(1);
        $this->scope->method('getId')->willReturn(1);

        $buildModel = function (array $pageHandles, array $entityHandles): Merge {
            $entitySpecificHandlesList = $this->createMock(EntitySpecificHandlesList::class);
            $entitySpecificHandlesList->method('getHandles')->willReturn($entityHandles);
            $model = $this->objectManagerHelper->getObject(
                Merge::class,
                [
                    'scope' => $this->scope,
                    'cache' => $this->cache,
                    'layoutValidator' => $this->layoutValidator,
                    'logger' => $this->logger,
                    'appState' => $this->appState,
                    'layoutCacheKey' => $this->layoutCacheKeyMock,
                    'serializer' => $this->serializer,
                    'theme' => $this->theme,
                    'entitySpecificHandlesList' => $entitySpecificHandlesList,
                ]
            );
            $model->addHandle($pageHandles);
            return $model;
        };

        $productA = $buildModel(
            ['default', 'catalog_product_view', 'catalog_product_view_id_1', 'catalog_product_view_sku_sku-a'],
            ['catalog_product_view_id_1', 'catalog_product_view_sku_sku-a']
        );
        $productB = $buildModel(
            ['default', 'catalog_product_view', 'catalog_product_view_id_2', 'catalog_product_view_sku_sku-b'],
            ['catalog_product_view_id_2', 'catalog_product_view_sku_sku-b']
        );

        $this->assertSame($productA->getCacheId(), $productB->getCacheId());
    }

    /**
     * When EntitySpecificHandlesList returns no handles, all handles remain in the cache key.
     */
    public function testGetCacheIdWithEmptyEntitySpecificHandlesListPreservesAllHandles()
    {
        $this->theme->method('getArea')->willReturn('frontend');
        $this->theme->method('getId')->willReturn(1);
        $this->scope->method('getId')->willReturn(1);

        $buildModel = function (array $handles): Merge {
            $model = $this->objectManagerHelper->getObject(
                Merge::class,
                [
                    'scope' => $this->scope,
                    'cache' => $this->cache,
                    'layoutValidator' => $this->layoutValidator,
                    'logger' => $this->logger,
                    'appState' => $this->appState,
                    'layoutCacheKey' => $this->layoutCacheKeyMock,
                    'serializer' => $this->serializer,
                    'theme' => $this->theme,
                    'entitySpecificHandlesList' => $this->createMock(EntitySpecificHandlesList::class),
                ]
            );
            $model->addHandle($handles);
            return $model;
        };

        $productA = $buildModel(['default', 'catalog_product_view', 'catalog_product_view_id_1']);
        $productB = $buildModel(['default', 'catalog_product_view', 'catalog_product_view_id_2']);

        $this->assertNotSame($productA->getCacheId(), $productB->getCacheId());
    }

    public function testGetFileLayoutUpdatesXml()
    {
        $layouts = [
            'default.xml' => '<page xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" layout="1column">
                <body>
                    <referenceBlock name="a">
                        <arguments>
                            <argument name="text" xsi:type="string"> a <!-- comment --> b </argument>
                            <argument name="space" xsi:type="string">  </argument>
                            <argument name="html" xsi:type="string"><![CDATA[<b>x</b> <i>y</i>]]></argument>
                        </arguments>
                    </referenceBlock>
                    <move element="a" destination="b"/>
                </body>
            </page>',
            'custom.xml' => '<page xmlns:my="urn:my"><body><block name="c"><my:note/></block></body></page>',
        ];
        $files = [];
        foreach (array_keys($layouts) as $fileName) {
            $file = $this->createMock(File::class);
            $file->method('getFilename')->willReturn($fileName);
            $file->method('isBase')->willReturn(true);
            $files[] = $file;
        }
        $fileSource = $this->createMock(CollectorInterface::class);
        $fileSource->method('getFiles')->willReturn($files);
        $pageLayoutFileSource = $this->createMock(CollectorInterface::class);
        $pageLayoutFileSource->method('getFiles')->willReturn([]);
        $readFactory = $this->createMock(ReadFactory::class);
        $readFactory->method('create')->willReturnCallback(
            function (string $fileName) use ($layouts) {
                $reader = $this->createMock(ReadInterface::class);
                $reader->method('readAll')->willReturn($layouts[$fileName]);
                return $reader;
            }
        );
        $this->scope->method('getBaseUrl')->willReturn('http://localhost/');
        $model = $this->objectManagerHelper->getObject(
            Merge::class,
            [
                'scope' => $this->scope,
                'cache' => $this->cache,
                'theme' => $this->theme,
                'fileSource' => $fileSource,
                'pageLayoutFileSource' => $pageLayoutFileSource,
                'readFactory' => $readFactory,
            ]
        );

        $result = $model->getFileLayoutUpdatesXml();

        $this->assertSame(['default', 'custom'], $model->getAvailableHandles());
        $this->assertSame('1column', (string)$result->handle[0]['layout']);
        $body = $result->handle[0]->body;
        $arguments = $body->referenceBlock->arguments->argument;
        $this->assertSame(' a  b ', (string)$arguments[0]);
        $this->assertSame('string', (string)$arguments[0]->attributes('xsi', true)['type']);
        $this->assertSame('  ', (string)$arguments[1]);
        $this->assertSame('<b>x</b> <i>y</i>', (string)$arguments[2]);
        $this->assertSame('b', (string)$body->move['destination']);
        $this->assertSame('referenceBlock', dom_import_simplexml($body)->firstChild->nodeName);
        $this->assertSame('c', (string)$result->handle[1]->body->block['name']);
    }
}
