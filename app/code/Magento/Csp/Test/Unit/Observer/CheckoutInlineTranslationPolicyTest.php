<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Csp\Test\Unit\Observer;

use Magento\Csp\Model\Collector\DynamicCollector;
use Magento\Csp\Model\Policy\FetchPolicy;
use Magento\Csp\Observer\CheckoutInlineTranslationPolicy;
use Magento\Framework\Event\Observer;
use Magento\Framework\Translate\InlineInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class CheckoutInlineTranslationPolicyTest extends TestCase
{
    /**
     * @var InlineInterface|MockObject
     */
    private $inlineTranslate;

    /**
     * @var DynamicCollector|MockObject
     */
    private $dynamicCollector;

    /**
     * @var CheckoutInlineTranslationPolicy
     */
    private $observer;

    protected function setUp(): void
    {
        $this->inlineTranslate = $this->createMock(InlineInterface::class);
        $this->dynamicCollector = $this->createMock(DynamicCollector::class);
        $this->observer = new CheckoutInlineTranslationPolicy($this->inlineTranslate, $this->dynamicCollector);
    }

    public function testAddsUnsafeInlineScriptPolicyWhenInlineTranslationIsAllowed(): void
    {
        $this->inlineTranslate->method('isAllowed')->willReturn(true);
        $this->dynamicCollector->expects($this->once())
            ->method('add')
            ->with($this->callback(static function (FetchPolicy $policy): bool {
                return $policy->getId() === 'script-src'
                    && $policy->isSelfAllowed()
                    && $policy->isInlineAllowed()
                    && !$policy->isEvalAllowed()
                    && !$policy->isNoneAllowed();
            }));

        $this->observer->execute($this->createMock(Observer::class));
    }

    public function testDoesNothingWhenInlineTranslationIsNotAllowed(): void
    {
        $this->inlineTranslate->method('isAllowed')->willReturn(false);
        $this->dynamicCollector->expects($this->never())->method('add');

        $this->observer->execute($this->createMock(Observer::class));
    }
}
