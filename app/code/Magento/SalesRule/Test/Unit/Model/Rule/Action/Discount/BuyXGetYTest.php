<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\SalesRule\Test\Unit\Model\Rule\Action\Discount;

use Magento\Framework\Pricing\PriceCurrencyInterface;
use Magento\Quote\Model\Quote\Item;
use Magento\SalesRule\Model\Rule;
use Magento\SalesRule\Model\Rule\Action\Discount\BuyXGetY;
use Magento\SalesRule\Model\Rule\Action\Discount\Data;
use Magento\SalesRule\Model\Rule\Action\Discount\DataFactory;
use Magento\SalesRule\Model\Validator;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\TestCase;

#[AllowMockObjectsWithoutExpectations]
class BuyXGetYTest extends TestCase
{
    /**
     * A bundle child's previous discount is spread over its quantity in the cart not per bundle.
     *
     * @return void
     */
    public function testCalculateUsesBundleChildTotalQtyForPreviousDiscount(): void
    {
        $validator = $this->createStub(Validator::class);
        $validator->method('getItemPrice')->willReturn(30.0);
        $validator->method('getItemBasePrice')->willReturn(30.0);
        $validator->method('getItemOriginalPrice')->willReturn(30.0);
        $validator->method('getItemBaseOriginalPrice')->willReturn(30.0);
        $dataFactory = $this->createStub(DataFactory::class);
        $dataFactory->method('create')->willReturn(new Data());
        $model = new BuyXGetY($validator, $dataFactory, $this->createStub(PriceCurrencyInterface::class));

        $bundleParent = $this->createPartialMock(Item::class, ['getQty']);
        $bundleParent->method('getQty')->willReturn(2.0);
        $bundleChild = $this->createPartialMock(Item::class, ['getQty', 'getParentItem']);
        $bundleChild->method('getQty')->willReturn(3.0);
        $bundleChild->method('getParentItem')->willReturn($bundleParent);
        $bundleChild->setDiscountAmount(18.0)->setBaseDiscountAmount(18.0);

        $rule = $this->createPartialMock(Rule::class, []);
        $rule->setDiscountStep(1)->setDiscountAmount(1);

        // 6 units in the cart with 18 already discounted: 1 free unit at 30 - 18 / 6 = 27.
        $discount = $model->calculate($rule, $bundleChild, 2);

        $this->assertEqualsWithDelta(27.0, $discount->getAmount(), 0.0001);
        $this->assertEqualsWithDelta(27.0, $discount->getBaseAmount(), 0.0001);
        $this->assertEqualsWithDelta(27.0, $discount->getOriginalAmount(), 0.0001);
        $this->assertEqualsWithDelta(27.0, $discount->getBaseOriginalAmount(), 0.0001);
    }
}
