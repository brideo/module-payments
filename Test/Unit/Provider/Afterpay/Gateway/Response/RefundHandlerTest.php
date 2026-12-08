<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Test\Unit\Provider\Afterpay\Gateway\Response;

use Magento\Payment\Gateway\Data\OrderAdapterInterface;
use Magento\Payment\Gateway\Data\PaymentDataObject;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Creditmemo;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Order\Payment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UpturnStudio\Payments\Provider\Afterpay\Gateway\Response\RefundHandler;

#[CoversClass(RefundHandler::class)]
class RefundHandlerTest extends TestCase
{
    public function testClosesTheCaptureWhenTheCreditMemoRefundsTheWholeInvoice(): void
    {
        $payment = $this->handle(100.0, []);

        $this->assertSame('r-1', $payment->getTransactionId());
        $this->assertTrue($payment->getIsTransactionClosed());
        $this->assertTrue($payment->getShouldCloseParentTransaction());
    }

    public function testKeepsTheCaptureOpenAfterAPartialRefund(): void
    {
        $payment = $this->handle(40.0, []);

        $this->assertFalse($payment->getShouldCloseParentTransaction());
    }

    public function testCountsEarlierCreditMemosOfTheSameInvoiceOnly(): void
    {
        $earlier = $this->createConfiguredStub(
            Creditmemo::class,
            ['getId' => '3', 'getInvoiceId' => '7', 'getBaseGrandTotal' => 60.0]
        );
        $otherInvoice = $this->createConfiguredStub(
            Creditmemo::class,
            ['getId' => '4', 'getInvoiceId' => '8', 'getBaseGrandTotal' => 500.0]
        );

        $this->assertTrue($this->handle(40.0, [$earlier, $otherInvoice])->getShouldCloseParentTransaction());
        $this->assertFalse($this->handle(39.0, [$earlier, $otherInvoice])->getShouldCloseParentTransaction());
    }

    /**
     * Run the handler for a credit memo of $amount against a 100.00 invoice.
     *
     * @param float $amount
     * @param Creditmemo[] $earlierCreditmemos
     * @return Payment
     */
    private function handle(float $amount, array $earlierCreditmemos): Payment
    {
        $invoice = $this->createConfiguredStub(Invoice::class, ['getId' => '7', 'getBaseGrandTotal' => 100.0]);
        $order = $this->createConfiguredStub(Order::class, ['getCreditmemosCollection' => $earlierCreditmemos]);
        $creditmemo = $this->createConfiguredStub(Creditmemo::class, [
            'getId' => null,
            'getInvoice' => $invoice,
            'getOrder' => $order,
            'getBaseGrandTotal' => $amount,
        ]);
        $payment = (new \ReflectionClass(Payment::class))->newInstanceWithoutConstructor();
        $payment->setCreditmemo($creditmemo);
        $subject = ['payment' => new PaymentDataObject($this->createStub(OrderAdapterInterface::class), $payment)];

        (new RefundHandler())->handle($subject, ['refundId' => 'r-1']);

        return $payment;
    }
}
