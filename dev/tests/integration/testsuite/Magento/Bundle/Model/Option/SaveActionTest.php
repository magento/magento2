<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Bundle\Model\Option;

use Magento\Bundle\Api\Data\LinkInterface;
use Magento\Bundle\Test\Fixture\Option as BundleOptionFixture;
use Magento\Bundle\Test\Fixture\Product as BundleProductFixture;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Catalog\Test\Fixture\Virtual as VirtualProductFixture;
use Magento\Framework\App\Config\MutableScopeConfigInterface;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Store\Test\Fixture\Group as StoreGroupFixture;
use Magento\Store\Test\Fixture\Store as StoreFixture;
use Magento\Store\Test\Fixture\Website as WebsiteFixture;
use Magento\TestFramework\Fixture\DataFixture;
use Magento\TestFramework\Fixture\DataFixtureStorageManager;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Test saving bundle option selections through the product repository.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class SaveActionTest extends TestCase
{
    /**
     * @var ProductRepositoryInterface
     */
    private $productRepository;

    /**
     * @var StoreManagerInterface
     */
    private $storeManager;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->productRepository = Bootstrap::getObjectManager()->get(ProductRepositoryInterface::class);
        $this->storeManager = Bootstrap::getObjectManager()->get(StoreManagerInterface::class);
    }

    /**
     * @inheritdoc
     */
    protected function tearDown(): void
    {
        $this->storeManager->setCurrentStore('default');
        parent::tearDown();
    }

    /**
     * A link sent without its id keeps the selection and the prices of the other websites.
     *
     * This is what a REST client does when it updates a bundle in a store view:
     * PUT /rest/<store_code>/V1/products/<sku> with bundle_product_options whose product_links carry no id.
     *
     * @param bool $upperCaseSku send the link SKU in another letter case, SKUs are case-insensitive
     * @return void
     */
    #[
        DataProvider('skuCaseDataProvider'),
        DbIsolation(false),
        DataFixture(WebsiteFixture::class, as: 'website2'),
        DataFixture(StoreGroupFixture::class, ['website_id' => '$website2.id$'], 'group2'),
        DataFixture(StoreFixture::class, ['store_group_id' => '$group2.id$'], 'store2'),
        DataFixture(VirtualProductFixture::class, ['website_ids' => [1, '$website2.id$']], 'child'),
        DataFixture(
            BundleOptionFixture::class,
            ['product_links' => [['sku' => '$child.sku$', 'price' => 450, 'price_type' => 0]]],
            'option'
        ),
        DataFixture(
            BundleProductFixture::class,
            ['price_type' => 1, 'price' => 0, '_options' => ['$option$'], 'website_ids' => [1, '$website2.id$']],
            'bundle'
        ),
    ]
    public function testLinkWithoutIdKeepsSelectionPriceOfOtherWebsites(bool $upperCaseSku): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $sku = $fixtures->get('bundle')->getSku();
        $store2 = $fixtures->get('store2');
        // Catalog Price Scope = Website. The option is configured at default scope only, but Config fixtures
        // do not reach a store view created by a data fixture, and the price scope is read at store scope.
        Bootstrap::getObjectManager()->get(MutableScopeConfigInterface::class)
            ->setValue('catalog/price/scope', 1, 'store', $store2->getCode());
        $selectionId = $this->getLink($sku, 'default')->getId();

        $this->storeManager->setCurrentStore($store2->getId());
        $product = $this->productRepository->get($sku, true, (int)$store2->getId(), true);
        $options = $product->getExtensionAttributes()->getBundleProductOptions();
        $link = Bootstrap::getObjectManager()->create(LinkInterface::class);
        $childSku = $fixtures->get('child')->getSku();
        $link->setSku($upperCaseSku ? mb_strtoupper($childSku) : $childSku)
            ->setQty(1)
            ->setPrice(999)
            ->setPriceType(0)
            ->setIsDefault(false)
            ->setCanChangeQuantity(0);
        $options[0]->setProductLinks([$link]);
        $product->getExtensionAttributes()->setBundleProductOptions($options);
        $this->productRepository->save($product);

        $this->assertEquals(450, $this->getLink($sku, 'default')->getPrice());
        $secondWebsiteLink = $this->getLink($sku, $store2->getCode());
        $this->assertEquals(999, $secondWebsiteLink->getPrice());
        $this->assertEquals($selectionId, $secondWebsiteLink->getId());
    }

    /**
     * The same product sent twice in one option is still rejected, also when one of the links carries the id.
     *
     * @param bool $firstWithId
     * @return void
     */
    #[
        DataProvider('duplicateLinkDataProvider'),
        DataFixture(VirtualProductFixture::class, as: 'child'),
        DataFixture(BundleOptionFixture::class, ['product_links' => ['$child$']], 'option'),
        DataFixture(
            BundleProductFixture::class,
            ['price_type' => 1, 'price' => 0, '_options' => ['$option$']],
            'bundle'
        ),
    ]
    public function testSameProductTwiceInOptionIsRejected(bool $firstWithId): void
    {
        $fixtures = DataFixtureStorageManager::getStorage();
        $product = $this->productRepository->get($fixtures->get('bundle')->getSku(), true, null, true);
        $options = $product->getExtensionAttributes()->getBundleProductOptions();
        $links = [];
        foreach ([$firstWithId, false] as $withId) {
            $link = Bootstrap::getObjectManager()->create(LinkInterface::class);
            $link->setSku($fixtures->get('child')->getSku())->setQty(1)->setPrice(10)->setPriceType(0);
            if ($withId) {
                $link->setId($options[0]->getProductLinks()[0]->getId());
            }
            $links[] = $link;
        }
        $options[0]->setProductLinks($links);
        $product->getExtensionAttributes()->setBundleProductOptions($options);

        $this->expectException(CouldNotSaveException::class);
        $this->productRepository->save($product);
    }

    /**
     * @return array
     */
    public static function duplicateLinkDataProvider(): array
    {
        return [
            'both links without id' => [false],
            'first link with id' => [true],
        ];
    }

    /**
     * @return array
     */
    public static function skuCaseDataProvider(): array
    {
        return [
            'same SKU' => [false],
            'SKU in upper case' => [true],
        ];
    }

    /**
     * Get the only link of the bundle product as the given store view sees it.
     *
     * @param string $sku
     * @param string $storeCode
     * @return LinkInterface
     */
    private function getLink(string $sku, string $storeCode): LinkInterface
    {
        $this->storeManager->setCurrentStore($storeCode);
        $product = $this->productRepository->get(
            $sku,
            false,
            (int)$this->storeManager->getStore($storeCode)->getId(),
            true
        );
        $options = $product->getExtensionAttributes()->getBundleProductOptions();
        $this->assertCount(1, $options);
        $this->assertCount(1, $options[0]->getProductLinks());

        return $options[0]->getProductLinks()[0];
    }
}
