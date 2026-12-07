<?php
/**
 * Copyright 2013 Adobe
 * All Rights Reserved.
 */
namespace Magento\Review\Controller;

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

    /**
     * @magentoDataFixture Magento/Catalog/_files/product_simple.php
     */
    public function testListActionShowsProductNameAsTitleAndHeading()
    {
        $objectManager = \Magento\TestFramework\Helper\Bootstrap::getObjectManager();
        $product = $objectManager->get(\Magento\Catalog\Api\ProductRepositoryInterface::class)->get('simple');
        $this->getRequest()->setParam('id', $product->getId());
        $this->dispatch('review/product/list');
        $result = $this->getResponse()->getBody();
        $name = preg_quote($product->getName(), '#');
        $this->assertMatchesRegularExpression('#<title>' . $name . '</title>#', $result);
        $this->assertSame(1, substr_count($result, '<h1 class="page-title"'));
        $this->assertMatchesRegularExpression('#data-ui-id="page-title-wrapper"[^>]*>' . $name . '</span>#', $result);
    }
}
