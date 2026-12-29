<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Sales\Test\Fixture;

use Magento\Framework\DataObject;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\TestFramework\Fixture\RevertibleDataFixtureInterface;

/**
 * Order with tax-free item totals for document recovery tests.
 */
class OrderDocumentRecovery implements RevertibleDataFixtureInterface
{
    /**
     * @param PlaceOrderWithCustomerOrGuest $orderFixture
     * @param OrderRepositoryInterface $orderRepository
     */
    public function __construct(
        private readonly PlaceOrderWithCustomerOrGuest $orderFixture,
        private readonly OrderRepositoryInterface $orderRepository
    ) {
    }

    /**
     * @inheritdoc
     */
    public function apply(array $data = []): ?DataObject
    {
        $order = $this->orderFixture->apply($data);
        $quantity = 0;
        foreach ($order->getAllItems() as $item) {
            $quantity += $item->getQtyOrdered();
            $item->setPriceInclTax($item->getPrice())
                ->setBasePriceInclTax($item->getBasePrice())
                ->setRowTotalInclTax($item->getRowTotal())
                ->setBaseRowTotalInclTax($item->getBaseRowTotal())
                ->setTaxAmount(0)
                ->setBaseTaxAmount(0)
                ->setDiscountAmount(0)
                ->setBaseDiscountAmount(0);
        }
        $order->setSubtotalInclTax($order->getSubtotal())
            ->setBaseSubtotalInclTax($order->getBaseSubtotal())
            ->setTotalQtyOrdered($quantity)
            ->setShippingAmount(0)
            ->setBaseShippingAmount(0)
            ->setTaxAmount(0)
            ->setBaseTaxAmount(0)
            ->setDiscountAmount(0)
            ->setBaseDiscountAmount(0);
        $this->orderRepository->save($order);

        return $order;
    }

    /**
     * @inheritdoc
     */
    public function revert(DataObject $data): void
    {
        $this->orderFixture->revert($data);
    }
}
