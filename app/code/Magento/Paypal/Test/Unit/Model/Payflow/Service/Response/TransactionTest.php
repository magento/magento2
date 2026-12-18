<?php
/**
 * Copyright 2015 Adobe
 * All Rights Reserved.
 */
declare(strict_types=1);

namespace Magento\Paypal\Test\Unit\Model\Payflow\Service\Response;

use Magento\Framework\DataObject;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Intl\DateTimeFactory;
use Magento\Framework\TestFramework\Unit\Helper\ObjectManager;
use Magento\Payment\Model\Method\Logger;
use Magento\Paypal\Model\Payflow\Service\Response\Handler\HandlerInterface;
use Magento\Paypal\Model\Payflow\Service\Response\Transaction;
use Magento\Paypal\Model\Payflow\Transparent;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\Data\CartInterface;
use Magento\Quote\Api\PaymentMethodManagementInterface;
use Magento\Quote\Model\Quote\Payment;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * @see Transaction
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class TransactionTest extends TestCase
{
    /**
     * @covers \Magento\Paypal\Model\Payflow\Service\Response\Transaction::getResponseObject
     *
     * @param mixed $gatewayTransactionResponse
     */
    #[DataProvider('gatewayResponseInvariants')]
    public function testGetResponseObject($gatewayTransactionResponse)
    {
        /** @var Transaction $transactionService */
        $transactionService = (new ObjectManager($this))->getObject(
            Transaction::class,
            [
                'transparent' => $this->getTransparentObject(),
                'logger' => $this->getLoggerMock()
            ]
        );

        $output = $transactionService->getResponseObject($gatewayTransactionResponse);

        $this->assertGetResponseObject($output);
    }

    /**
     * @covers \Magento\Paypal\Model\Payflow\Service\Response\Transaction::savePaymentInQuote
     */
    public function testSavePaymentInQuote()
    {
        $this->expectException('InvalidArgumentException');
        $cartId = 12;
        /** @var Transaction $transactionService */
        $transactionService = (new ObjectManager($this))->getObject(
            Transaction::class,
            [
                'quoteRepository' => $this->getCartRepositoryMock()
            ]
        );

        $transactionService->savePaymentInQuote(new DataObject(), $cartId);
    }

    #[DataProvider('missingExpDateProvider')]
    public function testSavePaymentInQuoteWithoutExpDateThrowsBeforeChangingPayment(?string $expDate): void
    {
        $quoteId = 12;
        $payment = $this->getMockBuilder(Payment::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['setData', 'setAdditionalInformation'])
            ->getMock();
        $payment->expects($this->never())->method('setData');
        $payment->expects($this->never())->method('setAdditionalInformation');
        $paymentManagement = $this->createMock(PaymentMethodManagementInterface::class);
        $paymentManagement->method('get')->willReturn($payment);
        $paymentManagement->expects($this->never())->method('set');
        $errorHandler = $this->createMock(HandlerInterface::class);
        $errorHandler->expects($this->never())->method('handle');

        $this->expectException(LocalizedException::class);
        $this->expectExceptionMessage('The payment response does not contain the card expiration date.');

        $this->createTransaction($quoteId, $paymentManagement, $errorHandler)->savePaymentInQuote(
            new DataObject(['result' => '0', 'pnref' => 'A10A0B1C2D3E', 'expdate' => $expDate]),
            $quoteId
        );
    }

    public static function missingExpDateProvider(): array
    {
        return [
            'expdate is null' => [null],
            'expdate is empty' => [''],
        ];
    }

    public function testSavePaymentInQuoteSetsCcExpirationFromExpDate(): void
    {
        $quoteId = 12;
        $response = new DataObject(['result' => '0', 'pnref' => 'A10A0B1C2D3E', 'expdate' => '1229']);
        $payment = $this->getMockBuilder(Payment::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['setAdditionalInformation'])
            ->getMock();
        $payment->expects($this->exactly(2))->method('setAdditionalInformation');
        $paymentManagement = $this->createMock(PaymentMethodManagementInterface::class);
        $paymentManagement->method('get')->with($quoteId)->willReturn($payment);
        $paymentManagement->expects($this->once())->method('set')->with($quoteId, $payment);
        $errorHandler = $this->createMock(HandlerInterface::class);
        $errorHandler->expects($this->once())->method('handle')->with($payment, $response);

        $this->createTransaction($quoteId, $paymentManagement, $errorHandler)->savePaymentInQuote($response, $quoteId);

        $this->assertSame(12, $payment->getData('cc_exp_month'));
        $this->assertSame(2029, $payment->getData('cc_exp_year'));
    }

    private function createTransaction(
        int $quoteId,
        PaymentMethodManagementInterface $paymentManagement,
        HandlerInterface $errorHandler
    ): Transaction {
        $cart = $this->createStub(CartInterface::class);
        $cart->method('getId')->willReturn($quoteId);
        $cartRepository = $this->createStub(CartRepositoryInterface::class);
        $cartRepository->method('get')->willReturn($cart);
        $dateTimeFactory = $this->createStub(DateTimeFactory::class);
        $dateTimeFactory->method('create')->willReturn(new \DateTime('2026-12-18', new \DateTimeZone('UTC')));

        return new Transaction(
            $cartRepository,
            $this->createStub(Transparent::class),
            $paymentManagement,
            $errorHandler,
            $this->createStub(Logger::class),
            $dateTimeFactory
        );
    }

    /**
     * @return array
     */
    public static function gatewayResponseInvariants()
    {
        return [
            "Input data is a string" => ['testInput'],
            "Input data is an object" => [new \stdClass()],
            "Input data is an array" => [['test' => 'input']]
        ];
    }

    /**
     * @param mixed $output
     */
    private function assertGetResponseObject($output)
    {
        $this->assertInstanceOf(
            DataObject::class,
            $output,
            "Method must return instance of \\Magento\\Framework\\DataObject."
        );
    }

    /**
     * @return Transparent|Object
     */
    private function getTransparentObject()
    {
        $objectManager = new ObjectManager($this);
        $objectManager->prepareObjectManager();
        return $objectManager->getObject(Transparent::class);
    }

    /**
     * @return Logger|MockObject
     */
    private function getLoggerMock()
    {
        return $this->createMock(Logger::class);
    }

    /**
     * @return CartRepositoryInterface|MockObject
     */
    private function getCartRepositoryMock()
    {
        $cartRepository = $this->createMock(CartRepositoryInterface::class);
        $cart = $this->createMock(CartInterface::class);
        $cartRepository->method('get')->willReturn($cart);

        return $cartRepository;
    }
}
