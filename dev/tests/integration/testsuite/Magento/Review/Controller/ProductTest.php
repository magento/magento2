<?php
/**
 * Copyright 2013 Adobe
 * All Rights Reserved.
 */
namespace Magento\Review\Controller;

use Magento\Catalog\Test\Fixture\Product as ProductFixture;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;

class ProductTest extends \Magento\TestFramework\TestCase\AbstractController
{
    /**
     * @magentoDataFixture Magento/Catalog/_files/products.php
     */
    public function testListActionDesign()
    {
        $objectManager = \Magento\TestFramework\Helper\Bootstrap::getObjectManager();
        $product = $objectManager->get(\Magento\Catalog\Api\ProductRepositoryInterface::class)
            ->get('custom-design-simple-product');
        $this->getRequest()->setParam('id', $product->getId());
        $this->dispatch('review/product/listAction');
        $result = $this->getResponse()->getBody();
        $this->assertStringNotContainsString("/frontend/Magento/luma/en_US/", $result);
    }

    #[DataFixture(ProductFixture::class, as: 'product')]
    public function testListActionShowsProductNameAsTitleAndHeading()
    {
        $product = DataFixtureStorageManager::getStorage()->get('product');
        $this->getRequest()->setParam('id', $product->getId());
        $this->dispatch('review/product/list');
        $result = $this->getResponse()->getBody();
        $this->assertStringContainsString('<title>' . $product->getName() . '</title>', $result);
        $this->assertSame(1, preg_match_all('#<h1 class="page-title".*?</h1>#s', $result, $headings));
        $this->assertStringContainsString('>' . $product->getName() . '</span>', $headings[0][0]);
    }
}
