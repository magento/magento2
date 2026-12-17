<?php
/**
 * Copyright 2022 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Sales\Test\Unit\Model\Order\Webapi;

use Magento\Sales\Api\Data\OrderItemInterface;
use Magento\Sales\Block\Adminhtml\Items\Column\DefaultColumn;
use Magento\Sales\Block\Order\Item\Renderer\DefaultRenderer;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Magento\Sales\Model\Order\Webapi\ChangeOutputArray;

/**
 * Test for \Magento\Sales\Model\Order\Webapi\ChangeOutputArray class
 */
class ChangeOutputArrayTest extends TestCase
{

    /**
     * @var ChangeOutputArray
     */
    private $changeOutputArray;

    /**
     * @var DefaultColumn|MockObject
     */
    private $priceRendererMock;

    /**
     * @var DefaultRenderer|MockObject
     */
    private $defaultRendererMock;

    protected function setUp(): void
    {
        $this->priceRendererMock = $this->createMock(DefaultColumn::class);
        $this->defaultRendererMock = $this->createMock(DefaultRenderer::class);
        $this->changeOutputArray = new ChangeOutputArray($this->priceRendererMock, $this->defaultRendererMock);
    }

    #[DataProvider('totalsDataProvider')]
    public function testExecute(array $totals, array $expected): void
    {
        $this->priceRendererMock->expects($this->once())
            ->method('getTotalAmount')
            ->willReturn($totals['totalAmount']);
        $this->priceRendererMock->expects($this->once())
            ->method('getBaseTotalAmount')
            ->willReturn($totals['baseTotalAmount']);
        $this->defaultRendererMock->expects($this->once())
            ->method('getTotalAmount')
            ->willReturn($totals['totalAmountIncTax']);
        $dataObjectMock = $this->createMock(OrderItemInterface::class);
        $dataObjectMock->expects($this->once())
            ->method('getBaseRowTotal')
            ->willReturn($totals['baseRowTotal']);
        $dataObjectMock->expects($this->once())
            ->method('getBaseTaxAmount')
            ->willReturn($totals['baseTaxAmount']);
        $dataObjectMock->expects($this->once())
            ->method('getBaseDiscountTaxCompensationAmount')
            ->willReturn($totals['baseDiscountTaxCompensationAmount']);
        $dataObjectMock->expects($this->once())
            ->method('getBaseWeeeTaxAppliedAmount')
            ->willReturn($totals['baseWeeeTaxAppliedAmount']);
        $dataObjectMock->expects($this->once())
            ->method('getBaseDiscountAmount')
            ->willReturn($totals['baseDiscountAmount']);
        $this->assertEquals($expected, $this->changeOutputArray->execute($dataObjectMock, []));
    }

    /**
     * Data provider for testExecute
     * @return array
     */
    public static function totalsDataProvider(): array
    {
        return [
            [
                'totals' => [
                    'totalAmount' => -1.14,
                    'baseTotalAmount' => -1.14,
                    'totalAmountIncTax' => -8.8817841970013E-16,
                    'baseRowTotal' => 4.7600,
                    'baseTaxAmount' => 0.0000,
                    'baseDiscountTaxCompensationAmount' => 1.1400,
                    'baseWeeeTaxAppliedAmount' => null,
                    'baseDiscountAmount' => 5.9000
                ],
                'expected' => [
                    OrderItemInterface::ROW_TOTAL => 0,
                    OrderItemInterface::BASE_ROW_TOTAL => 0,
                    OrderItemInterface::ROW_TOTAL_INCL_TAX => 0,
                    OrderItemInterface::BASE_ROW_TOTAL_INCL_TAX => 0
                ]
            ],
            [
                'totals' => [
                    'totalAmount' => -2.83,
                    'baseTotalAmount' => -2.83,
                    'totalAmountIncTax' => 3.5527136788005E-15,
                    'baseRowTotal' => 14.1600,
                    'baseTaxAmount' => 0.0000,
                    'baseDiscountTaxCompensationAmount' => 2.83,
                    'baseWeeeTaxAppliedAmount' => null,
                    'baseDiscountAmount' => 16.99
                ],
                'expected' => [
                    OrderItemInterface::ROW_TOTAL => 0,
                    OrderItemInterface::BASE_ROW_TOTAL => 0,
                    OrderItemInterface::ROW_TOTAL_INCL_TAX => 0,
                    OrderItemInterface::BASE_ROW_TOTAL_INCL_TAX => 0
                ]
            ],
            'four-decimal total for multiple units' => [
                'totals' => [
                    'totalAmount' => 6217.0204,
                    'baseTotalAmount' => 6217.0204,
                    'totalAmountIncTax' => 6720.6204,
                    'baseRowTotal' => 6217.0204,
                    'baseTaxAmount' => 503.6000,
                    'baseDiscountTaxCompensationAmount' => 0.0000,
                    'baseWeeeTaxAppliedAmount' => null,
                    'baseDiscountAmount' => 0.0000
                ],
                'expected' => [
                    OrderItemInterface::ROW_TOTAL => 6217.0204,
                    OrderItemInterface::BASE_ROW_TOTAL => 6217.0204,
                    OrderItemInterface::ROW_TOTAL_INCL_TAX => 6720.6204,
                    OrderItemInterface::BASE_ROW_TOTAL_INCL_TAX => 6720.6204
                ]
            ],
            'four-decimal total for a single unit' => [
                'totals' => [
                    'totalAmount' => 1214.3848,
                    'baseTotalAmount' => 1214.3848,
                    'totalAmountIncTax' => 1312.7448,
                    'baseRowTotal' => 1214.3848,
                    'baseTaxAmount' => 98.3600,
                    'baseDiscountTaxCompensationAmount' => 0.0000,
                    'baseWeeeTaxAppliedAmount' => null,
                    'baseDiscountAmount' => 0.0000
                ],
                'expected' => [
                    OrderItemInterface::ROW_TOTAL => 1214.3848,
                    OrderItemInterface::BASE_ROW_TOTAL => 1214.3848,
                    OrderItemInterface::ROW_TOTAL_INCL_TAX => 1312.7448,
                    OrderItemInterface::BASE_ROW_TOTAL_INCL_TAX => 1312.7448
                ]
            ],
            'small totals with tax and discount adjustments' => [
                'totals' => [
                    'totalAmount' => 0.0001,
                    'baseTotalAmount' => 0.0002,
                    'totalAmountIncTax' => 0.0003,
                    'baseRowTotal' => 0.0001,
                    'baseTaxAmount' => 0.0001,
                    'baseDiscountTaxCompensationAmount' => 0.0001,
                    'baseWeeeTaxAppliedAmount' => 0.0002,
                    'baseDiscountAmount' => 0.0001
                ],
                'expected' => [
                    OrderItemInterface::ROW_TOTAL => 0.0001,
                    OrderItemInterface::BASE_ROW_TOTAL => 0.0002,
                    OrderItemInterface::ROW_TOTAL_INCL_TAX => 0.0003,
                    OrderItemInterface::BASE_ROW_TOTAL_INCL_TAX => 0.0004
                ]
            ]
        ];
    }
}
