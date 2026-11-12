<?php
/**
 * Copyright 2026 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\TestFramework\Helper\Bootstrap;
use Magento\TestFramework\Workaround\Override\Fixture\Resolver;

Resolver::getInstance()->requireDataFixture('Magento/Sales/_files/order.php');

$objectManager = Bootstrap::getObjectManager();
$order = $objectManager->create(Order::class)->loadByIncrementId('100000001');
foreach ($order->getAllItems() as $item) {
    $item->setPrice(50)
        ->setBasePrice(50)
        ->setPriceInclTax(50)
        ->setBasePriceInclTax(50)
        ->setRowTotal(100)
        ->setBaseRowTotal(100)
        ->setRowTotalInclTax(100)
        ->setBaseRowTotalInclTax(100)
        ->setTaxAmount(0)
        ->setBaseTaxAmount(0)
        ->setDiscountAmount(0)
        ->setBaseDiscountAmount(0);
}
$order->setSubtotalInclTax(100)
    ->setBaseSubtotalInclTax(100)
    ->setTotalQtyOrdered(2)
    ->setShippingAmount(0)
    ->setBaseShippingAmount(0)
    ->setTaxAmount(0)
    ->setBaseTaxAmount(0)
    ->setDiscountAmount(0)
    ->setBaseDiscountAmount(0);
$order->getPayment()->setMethod('document_recovery');
$objectManager->get(OrderRepositoryInterface::class)->save($order);
