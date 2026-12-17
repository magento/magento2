<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */

declare(strict_types=1);

namespace Magento\SalesRule\Model;

use Magento\Framework\Exception\InputException;
use Magento\SalesRule\Api\Data\RuleInterface;
use Magento\SalesRule\Api\Data\RuleInterfaceFactory;
use Magento\SalesRule\Api\RuleRepositoryInterface;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[DbIsolation(true)]
class RuleRepositoryTest extends TestCase
{
    /**
     * @var RuleRepositoryInterface
     */
    private RuleRepositoryInterface $ruleRepository;

    /**
     * @var RuleInterfaceFactory
     */
    private RuleInterfaceFactory $ruleDataFactory;

    /**
     * @var RuleFactory
     */
    private RuleFactory $ruleFactory;

    protected function setUp(): void
    {
        $objectManager = Bootstrap::getObjectManager();
        $this->ruleRepository = $objectManager->get(RuleRepositoryInterface::class);
        $this->ruleDataFactory = $objectManager->get(RuleInterfaceFactory::class);
        $this->ruleFactory = $objectManager->get(RuleFactory::class);
    }

    #[DataProvider('simpleFreeShippingProvider')]
    public function testSaveStoresSimpleFreeShipping(string $value, int $expected): void
    {
        $ruleId = $this->ruleRepository->save($this->createRule($value))->getRuleId();

        $rule = $this->ruleFactory->create()->load($ruleId);
        $this->assertEquals($expected, $rule->getSimpleFreeShipping());
    }

    /**
     * @return array
     */
    public static function simpleFreeShippingProvider(): array
    {
        return [
            'none' => [RuleInterface::FREE_SHIPPING_NONE, 0],
            'matching items only' => [RuleInterface::FREE_SHIPPING_MATCHING_ITEMS_ONLY, 1],
            'free with matching items' => [RuleInterface::FREE_SHIPPING_WITH_MATCHING_ITEMS, 2],
            'number' => ['2', 2],
        ];
    }

    public function testSaveRejectsUnknownSimpleFreeShipping(): void
    {
        $this->expectException(InputException::class);
        $this->expectExceptionMessage('Invalid value of "BOGUS" provided for the simple_free_shipping field.');

        $this->ruleRepository->save($this->createRule('BOGUS'));
    }

    /**
     * Create a cart price rule without a discount that grants the given free shipping
     *
     * @param string $simpleFreeShipping
     * @return RuleInterface
     */
    private function createRule(string $simpleFreeShipping): RuleInterface
    {
        return $this->ruleDataFactory->create()
            ->setName('Free shipping ' . $simpleFreeShipping)
            ->setWebsiteIds([1])
            ->setCustomerGroupIds([0, 1])
            ->setIsActive(true)
            ->setCouponType(RuleInterface::COUPON_TYPE_NO_COUPON)
            ->setSimpleAction(RuleInterface::DISCOUNT_ACTION_BY_PERCENT)
            ->setDiscountAmount(0)
            ->setSimpleFreeShipping($simpleFreeShipping);
    }
}
