<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\UrlRewrite\Test\Unit\Controller\Url\Rewrite;

use Magento\Catalog\Model\Category;
use Magento\Catalog\Model\Product;
use Magento\Framework\Exception\LocalizedException;
use Magento\UrlRewrite\Controller\Adminhtml\Url\Rewrite\Save;
use Magento\UrlRewrite\Model\UrlRewrite;
use PHPUnit\Framework\TestCase;

/**
 * @SuppressWarnings(PHPMD.UnusedLocalVariable)
 */
class SaveTest extends TestCase
{
    private const CATEGORY_ID = 7;
    private const ADMIN_STORE_ID = 0;

    public function testProductInCategoryIsCheckedInRewriteStore(): void
    {
        $product = $this->createProduct('5');

        $this->checkProductCorrelation($product, 1);

        $this->assertSame([[1, self::CATEGORY_ID]], $product::$lookups);
        $this->assertSame(self::ADMIN_STORE_ID, $product->getStoreId());
    }

    public function testProductNotInCategoryInRewriteStoreThrows(): void
    {
        $product = $this->createProduct(false);

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage("The selected product isn't associated with the selected store or category.");

        $this->checkProductCorrelation($product, 1);
    }

    public function testStoreWithoutProductSkipsCategoryLookup(): void
    {
        $product = $this->createProduct(false);

        $this->checkProductCorrelation($product, 3);

        $this->assertSame([], $product::$lookups);
    }

    private function createProduct($lookupResult): Product
    {
        $product = new class ($lookupResult) extends Product {
            /**
             * @var array<int, array{int, int}>
             */
            public static array $lookups = [];

            public function __construct(private $lookupResult)
            {
                self::$lookups = [];
                $this->setData('store_id', 0);
            }

            public function getStoreIds()
            {
                return ['1', '2'];
            }

            public function canBeShowInCategory($categoryId)
            {
                array_push(self::$lookups, [$this->getStoreId(), $categoryId]);

                return $this->lookupResult;
            }
        };

        return $product;
    }

    private function checkProductCorrelation(Product $product, int $storeId): void
    {
        $category = $this->createStub(Category::class);
        $category->method('getId')->willReturn(self::CATEGORY_ID);

        $controller = new class ($product, $category) extends Save {
            public function __construct(private Product $product, private Category $category)
            {
            }

            protected function _getProduct()
            {
                return $this->product;
            }

            protected function _getCategory()
            {
                return $this->category;
            }
        };

        $rewrite = (new \ReflectionClass(UrlRewrite::class))->newInstanceWithoutConstructor();
        $rewrite->setData('store_id', (string)$storeId);

        (new \ReflectionMethod(Save::class, 'checkProductCorrelation'))->invoke($controller, $rewrite);
    }
}
