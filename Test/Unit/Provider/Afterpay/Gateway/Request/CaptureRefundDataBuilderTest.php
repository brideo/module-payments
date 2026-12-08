<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Test\Unit\Provider\Afterpay\Gateway\Request;

use Magento\Payment\Gateway\Data\OrderAdapterInterface;
use Magento\Payment\Gateway\Data\PaymentDataObject;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Creditmemo;
use Magento\Sales\Model\Order\Invoice;
use Magento\Sales\Model\Order\Payment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UpturnStudio\Payments\Provider\Afterpay\Gateway\Helper\PaymentInfo;
use UpturnStudio\Payments\Provider\Afterpay\Gateway\Http\TransferFactory;
use UpturnStudio\Payments\Provider\Afterpay\Gateway\Request\CaptureDataBuilder;
use UpturnStudio\Payments\Provider\Afterpay\Gateway\Request\RefundDataBuilder;
use UpturnStudio\Payments\Provider\Afterpay\Gateway\Request\VoidDataBuilder;
use UpturnStudio\Payments\Provider\Afterpay\Model\AmountFormatter;

#[CoversClass(CaptureDataBuilder::class)]
#[CoversClass(RefundDataBuilder::class)]
#[CoversClass(VoidDataBuilder::class)]
class CaptureRefundDataBuilderTest extends TestCase
{
    public function testCapturesTheInvoiceAmountNotTheOrderTotal(): void
    {
        $payment = $this->payment();
        $payment->setAdditionalInformation(PaymentInfo::ORDER_ID, '100101');

        $request = (new CaptureDataBuilder(new AmountFormatter()))->build($this->subject($payment, 40.5));

        $this->assertSame('POST', $request[TransferFactory::METHOD]);
        $this->assertSame('v2/payments/100101/capture', $request[TransferFactory::PATH]);
        $this->assertSame(2, $request[TransferFactory::STORE_ID]);
        $this->assertSame(['amount' => '40.50', 'currency' => 'AUD'], $request['amount']);
        $this->assertSame('000000042', $request['merchantReference']);
        $this->assertSame('000000042-c1', $request['paymentEventMerchantReference']);
    }

    public function testGivesEachPartialCaptureItsOwnEventReference(): void
    {
        $payment = $this->payment();
        $payment->setAdditionalInformation(PaymentInfo::ORDER_ID, '100101');
        $invoices = [
            $this->createConfiguredStub(Invoice::class, ['getId' => '1']),
            $this->createConfiguredStub(Invoice::class, ['getId' => '2']),
        ];
        $payment->setOrder($this->createConfiguredStub(Order::class, ['getInvoiceCollection' => $invoices]));

        $request = (new CaptureDataBuilder(new AmountFormatter()))->build($this->subject($payment, 10.0));

        $this->assertSame('000000042', $request['merchantReference']);
        $this->assertSame('000000042-c3', $request['paymentEventMerchantReference']);
    }

    public function testPrefersTheInvoiceIncrementIdAsTheEventReference(): void
    {
        $payment = $this->payment();
        $payment->setAdditionalInformation(PaymentInfo::ORDER_ID, '100101');
        $payment->setData('invoice', $this->createConfiguredStub(Invoice::class, ['getIncrementId' => 'INV-9']));

        $request = (new CaptureDataBuilder(new AmountFormatter()))->build($this->subject($payment, 10.0));

        $this->assertSame('INV-9', $request['paymentEventMerchantReference']);
    }

    public function testFallsBackToTheAuthorisationTransactionId(): void
    {
        $payment = $this->payment();
        $payment->setParentTransactionId('100777');

        $request = (new CaptureDataBuilder(new AmountFormatter()))->build($this->subject($payment, 10.0));

        $this->assertSame('v2/payments/100777/capture', $request[TransferFactory::PATH]);
    }

    public function testRefundsTheCreditMemoAmountWithAStableReference(): void
    {
        $payment = $this->payment();
        $payment->setAdditionalInformation(PaymentInfo::ORDER_ID, '100101');
        $payment->setLastTransId('100101-capture-c1');
        $creditmemo = $this->createConfiguredStub(Creditmemo::class, ['getIncrementId' => '100000009']);
        $payment->setCreditmemo($creditmemo);

        $request = (new RefundDataBuilder(new AmountFormatter()))->build($this->subject($payment, 12.345));

        $this->assertSame('v2/payments/100101/refund', $request[TransferFactory::PATH]);
        $this->assertSame(['amount' => '12.35', 'currency' => 'AUD'], $request['amount']);
        $this->assertSame('100000009', $request['merchantReference']);
        $this->assertSame('100000009', $request['refundMerchantReference']);
    }

    public function testNumbersARefundWithoutACreditMemoIncrementId(): void
    {
        $payment = $this->payment();
        $payment->setAdditionalInformation(PaymentInfo::ORDER_ID, '100101');
        $payment->setCreditmemo($this->createConfiguredStub(Creditmemo::class, ['getIncrementId' => null]));
        $earlier = [$this->createConfiguredStub(Creditmemo::class, ['getId' => '5'])];
        $payment->setOrder($this->createConfiguredStub(Order::class, ['getCreditmemosCollection' => $earlier]));

        $request = (new RefundDataBuilder(new AmountFormatter()))->build($this->subject($payment, 5.0));

        $this->assertSame('000000042-r2', $request['refundMerchantReference']);
    }

    public function testVoidsTheRemainderWithoutAnAmount(): void
    {
        $payment = $this->payment();
        $payment->setAdditionalInformation(PaymentInfo::ORDER_ID, '100101');

        $request = (new VoidDataBuilder())->build($this->subject($payment, 0.0));

        $this->assertSame('v2/payments/100101/void', $request[TransferFactory::PATH]);
        $this->assertArrayNotHasKey('amount', $request);
    }

    private function payment(): Payment
    {
        return (new \ReflectionClass(Payment::class))->newInstanceWithoutConstructor();
    }

    /**
     * @return array{payment: PaymentDataObject, amount: float}
     */
    private function subject(Payment $payment, float $amount): array
    {
        $order = $this->createConfiguredStub(OrderAdapterInterface::class, [
            'getStoreId' => 2,
            'getCurrencyCode' => 'AUD',
            'getOrderIncrementId' => '000000042',
            'getGrandTotalAmount' => 99.0,
        ]);

        return ['payment' => new PaymentDataObject($order, $payment), 'amount' => $amount];
    }
}
