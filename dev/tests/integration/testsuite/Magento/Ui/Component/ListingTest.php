<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Ui\Component;

use Laminas\Http\Headers;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\View\Element\UiComponent\ContextInterface;
use Magento\Framework\View\Element\UiComponentFactory;
use Magento\TestFramework\Fixture\AppArea;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Test for lazy load of the listing data
 */
#[AppArea('adminhtml')]
class ListingTest extends TestCase
{
    private const LISTING = 'cms_page_listing';

    /**
     * @return void
     */
    #[Config('dev/grid/lazy_load', 1, 'store')]
    public function testDataIsNotEmbeddedInPage(): void
    {
        $this->assertEmpty($this->getItems('text/html'));
    }

    /**
     * @return void
     */
    #[Config('dev/grid/lazy_load', 0, 'store')]
    public function testDataIsEmbeddedInPageWhenLazyLoadIsDisabled(): void
    {
        $this->assertNotEmpty($this->getItems('text/html'));
    }

    /**
     * @return void
     */
    #[Config('dev/grid/lazy_load', 1, 'store')]
    public function testDataIsReturnedForAjaxRequest(): void
    {
        $this->assertNotEmpty($this->getItems('application/json'));
    }

    /**
     * Get listing items for the request with given accept type
     *
     * @param string $acceptType
     * @return array
     */
    private function getItems(string $acceptType): array
    {
        $objectManager = Bootstrap::getObjectManager();
        $request = $objectManager->create(RequestInterface::class);
        $request->setHeaders(Headers::fromString('Accept: ' . $acceptType));
        $context = $objectManager->create(
            ContextInterface::class,
            ['request' => $request, 'namespace' => self::LISTING]
        );
        $listing = $objectManager->get(UiComponentFactory::class)
            ->create(self::LISTING, null, ['context' => $context]);

        return $listing->getDataSourceData()['data']['items'];
    }
}
