<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Catalog\Model\ResourceModel\Product;

use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Tests which images are resized
 */
class ImageTest extends TestCase
{
    private const IMAGES = ['/m/a/magento_image.jpg', '/m/a/magento_thumbnail.jpg'];

    /**
     * @magentoDataFixture Magento/Catalog/_files/product_with_multiple_images.php
     */
    public function testAllImagesOfAProductAreUsed(): void
    {
        /** @var Image $image */
        $image = Bootstrap::getObjectManager()->create(Image::class, ['batchSize' => 1]);

        $rows = iterator_to_array($image->getUsedProductImages(), false);

        $this->assertSame(self::IMAGES, array_column($rows, 'filepath'));
        $this->assertSame(['1', '1'], array_column($rows, 'website_ids'));
        $this->assertSame(2, $image->getCountUsedProductImages());
    }

    /**
     * @magentoDataFixture Magento/Catalog/_files/product_with_multiple_images.php
     */
    public function testRelatedWebsitesOfEveryImage(): void
    {
        /** @var Image $image */
        $image = Bootstrap::getObjectManager()->create(Image::class);

        foreach (self::IMAGES as $path) {
            $this->assertSame([1], $image->getRelatedWebsiteIds($path));
        }
    }
}
