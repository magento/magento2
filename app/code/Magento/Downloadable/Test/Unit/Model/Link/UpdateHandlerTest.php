<?php
/**
 * Copyright 2016 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Downloadable\Test\Unit\Model\Link;

use Magento\Catalog\Api\Data\ProductExtensionInterface;
use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\Product;
use Magento\Downloadable\Api\Data\LinkInterface;
use Magento\Downloadable\Api\LinkRepositoryInterface;
use Magento\Downloadable\Model\Link\UpdateHandler;
use Magento\Downloadable\Model\Product\Type;
use Magento\Framework\TestFramework\Unit\Helper\MockCreationTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\RuntimeException;
use PHPUnit\Framework\TestCase;

/**
 * Test for \Magento\Downloadable\Model\Link\UpdateHandler.
 */
class UpdateHandlerTest extends TestCase
{
    use MockCreationTrait;

    /**
     * @var UpdateHandler
     */
    private $model;

    /**
     * @var LinkRepositoryInterface|MockObject
     */
    private $linkRepositoryMock;

    /**
     * @var LinkInterface|MockObject
     */
    private $linkMock;

    /**
     * @var ProductExtensionInterface|MockObject
     */
    private $productExtensionMock;

    /**
     * @var ProductInterface|MockObject
     */
    private $entityMock;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->linkRepositoryMock = $this->createMock(LinkRepositoryInterface::class);
        $this->linkMock = $this->createMock(LinkInterface::class);
        $this->productExtensionMock = $this->getProductExtensionMock();
        $this->productExtensionMock
            ->method('getDownloadableProductLinks')
            ->willReturn([$this->linkMock]);
        $this->entityMock = $this->createPartialMockWithReflection(
            Product::class,
            ['getStoreId', 'getTypeId', 'getExtensionAttributes', 'getSku']
        );

        $this->model = new UpdateHandler(
            $this->linkRepositoryMock
        );
    }

    /**
     * Update links for downloadable product
     *
     * @return void
     */
    public function testExecute(): void
    {
        $entitySku = 'sku';
        $entityStoreId = 0;
        $linkToDeleteId = 22;

        $this->linkMock->expects($this->exactly(3))
            ->method('getId')
            ->willReturn(1);

        /** @var LinkInterface|MockObject $linkToDeleteMock */
        $linkToDeleteMock = $this->createMock(LinkInterface::class);
        $linkToDeleteMock->expects($this->exactly(2))
            ->method('getId')
            ->willReturn($linkToDeleteId);

        $this->entityMock->expects($this->once())
            ->method('getTypeId')
            ->willReturn(Type::TYPE_DOWNLOADABLE);
        $this->entityMock->expects($this->once())
            ->method('getExtensionAttributes')
            ->willReturn($this->productExtensionMock);
        $this->entityMock->expects($this->exactly(2))
            ->method('getSku')
            ->willReturn($entitySku);
        $this->entityMock->expects($this->once())
            ->method('getStoreId')
            ->willReturn($entityStoreId);

        $this->linkRepositoryMock->expects($this->once())
            ->method('getList')
            ->with($entitySku)
            ->willReturn([$this->linkMock, $linkToDeleteMock]);
        $this->linkRepositoryMock->expects($this->once())
            ->method('save')
            ->with($entitySku, $this->linkMock, !$entityStoreId);
        $this->linkRepositoryMock->expects($this->once())
            ->method('delete')
            ->with($linkToDeleteId);

        $this->assertEquals($this->entityMock, $this->model->execute($this->entityMock));
    }

    /**
     * Update links for non downloadable product.
     *
     * @return void
     */
    public function testExecuteNonDownloadable(): void
    {
        $this->entityMock->expects($this->once())
            ->method('getTypeId')
            ->willReturn(Type::TYPE_DOWNLOADABLE . 'some');
        $this->entityMock->expects($this->never())
            ->method('getExtensionAttributes');
        $this->entityMock->expects($this->never())
            ->method('getSku');
        $this->entityMock->expects($this->never())
            ->method('getStoreId');

        $this->linkRepositoryMock->expects($this->never())
            ->method('getList');
        $this->linkRepositoryMock->expects($this->never())
            ->method('save');
        $this->linkRepositoryMock->expects($this->never())
            ->method('delete');

        $this->assertEquals($this->entityMock, $this->model->execute($this->entityMock));
    }

    /**
     * Explicitly supplied empty link list removes all existing links.
     *
     * @return void
     */
    public function testExecuteWithEmptyLinksDeletesAllExistingLinks(): void
    {
        $entitySku = 'sku';
        $productExtensionMock = $this->getProductExtensionMock();
        $productExtensionMock->method('getDownloadableProductLinks')->willReturn([]);

        $firstLinkMock = $this->createMock(LinkInterface::class);
        $firstLinkMock->method('getId')->willReturn(11);
        $secondLinkMock = $this->createMock(LinkInterface::class);
        $secondLinkMock->method('getId')->willReturn(22);

        $this->entityMock->method('getTypeId')->willReturn(Type::TYPE_DOWNLOADABLE);
        $this->entityMock->method('getExtensionAttributes')->willReturn($productExtensionMock);
        $this->entityMock->method('getSku')->willReturn($entitySku);
        $this->entityMock->method('getStoreId')->willReturn(0);

        $this->linkRepositoryMock->expects($this->once())
            ->method('getList')
            ->with($entitySku)
            ->willReturn([$firstLinkMock, $secondLinkMock]);
        $this->linkRepositoryMock->expects($this->never())
            ->method('save');
        $deletedIds = [];
        $this->linkRepositoryMock->expects($this->exactly(2))
            ->method('delete')
            ->willReturnCallback(
                function (int $id) use (&$deletedIds): bool {
                    $deletedIds[] = $id;
                    return true;
                }
            );

        $this->assertEquals($this->entityMock, $this->model->execute($this->entityMock));
        $this->assertSame([11, 22], $deletedIds);
    }

    /**
     * Omitted links or missing extension attributes leave existing links untouched.
     *
     * @param bool $hasExtensionAttributes
     * @return void
     */
    #[DataProvider('omittedLinksDataProvider')]
    public function testExecuteWithOmittedLinksKeepsExistingLinks(bool $hasExtensionAttributes): void
    {
        $productExtensionMock = null;
        if ($hasExtensionAttributes) {
            $productExtensionMock = $this->getProductExtensionMock();
            $productExtensionMock->method('getDownloadableProductLinks')->willReturn(null);
        }

        $this->entityMock->method('getTypeId')->willReturn(Type::TYPE_DOWNLOADABLE);
        $this->entityMock->expects($this->once())
            ->method('getExtensionAttributes')
            ->willReturn($productExtensionMock);

        $this->linkRepositoryMock->expects($this->never())
            ->method('getList');
        $this->linkRepositoryMock->expects($this->never())
            ->method('save');
        $this->linkRepositoryMock->expects($this->never())
            ->method('delete');

        $this->assertEquals($this->entityMock, $this->model->execute($this->entityMock));
    }

    /**
     * @return array
     */
    public static function omittedLinksDataProvider(): array
    {
        return [
            'links not set' => [true],
            'no extension attributes' => [false],
        ];
    }

    /**
     * Build product extension mock.
     *
     * @return MockObject
     */
    private function getProductExtensionMock(): MockObject
    {
        return $this->createPartialMockWithReflection(
            ProductExtensionInterface::class,
            ['getDownloadableProductLinks', 'setDownloadableProductLinks']
        );
    }
}
