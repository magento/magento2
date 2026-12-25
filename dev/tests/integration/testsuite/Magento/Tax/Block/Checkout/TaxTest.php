<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Tax\Block\Checkout;

use Magento\Framework\DataObject;
use Magento\Framework\Locale\ResolverInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Test for the tax total with the full tax summary.
 *
 * @magentoAppArea frontend
 */
class TaxTest extends TestCase
{
    /**
     * @var ResolverInterface
     */
    private $localeResolver;

    /**
     * @var string
     */
    private $originalLocale;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->localeResolver = Bootstrap::getObjectManager()->get(ResolverInterface::class);
        $this->originalLocale = $this->localeResolver->getLocale();
    }

    /**
     * @inheritdoc
     */
    protected function tearDown(): void
    {
        $this->localeResolver->setLocale($this->originalLocale);
    }

    /**
     * The tax rate percent is shown in the number format of the current locale.
     *
     * @magentoConfigFixture current_store tax/cart_display/full_summary 1
     * @return void
     */
    public function testPercentIsShownInTheNumberFormatOfTheLocale(): void
    {
        $this->localeResolver->setLocale('de_DE');

        /** @var Tax $block */
        $block = Bootstrap::getObjectManager()->get(LayoutInterface::class)->createBlock(Tax::class);
        $block->setTotal(
            new DataObject(
                [
                    'code' => 'tax',
                    'title' => 'Tax',
                    'value' => 5.01,
                    'full_info' => [
                        [
                            'percent' => 50.1,
                            'amount' => 5.01,
                            'rates' => [['title' => 'Test Rate', 'percent' => '50.1000']],
                        ],
                    ],
                ]
            )
        );
        $html = $block->toHtml();

        $this->assertStringContainsString('(50,1%)', $html);
        $this->assertStringNotContainsString('(50.1%)', $html);
    }
}
