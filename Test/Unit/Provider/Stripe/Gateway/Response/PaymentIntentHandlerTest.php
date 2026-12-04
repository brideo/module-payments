<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Test\Unit\Provider\Stripe\Gateway\Response;

use Magento\Payment\Gateway\Data\OrderAdapterInterface;
use Magento\Payment\Gateway\Data\PaymentDataObject;
use Magento\Sales\Model\Order\Payment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UpturnStudio\Payments\Api\Data\PaymentStateInterface;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Helper\PaymentInfo;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Helper\PaymentIntentRecorder;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Response\PaymentIntentHandler;

#[CoversClass(PaymentIntentHandler::class)]
#[CoversClass(PaymentIntentRecorder::class)]
class PaymentIntentHandlerTest extends TestCase
{
    public function testRecordsAnApprovedPaymentAsAnOpenTransaction(): void
    {
        $payment = $this->payment();

        (new PaymentIntentHandler(new PaymentIntentRecorder()))->handle($this->subject($payment), [
            'id' => 'pi_123',
            'status' => 'succeeded',
            'payment_method' => ['type' => 'card', 'card' => ['brand' => 'visa', 'last4' => '4242', 'exp_month' => 12, 'exp_year' => 2030]],
            'latest_charge' => ['outcome' => ['risk_level' => 'normal']],
        ]);

        $this->assertSame('pi_123', $payment->getTransactionId());
        $this->assertFalse($payment->getIsTransactionClosed());
        $this->assertFalse($payment->getIsTransactionPending());
        $this->assertSame('pi_123', $payment->getAdditionalInformation(PaymentInfo::PAYMENT_INTENT));
        $this->assertSame(PaymentStateInterface::STATUS_SUCCEEDED, $payment->getAdditionalInformation(PaymentStateInterface::INFO_STATUS));
        $this->assertSame('4242', $payment->getCcLast4());
        $this->assertSame('VI', $payment->getCcType());
        $this->assertSame('normal', $payment->getAdditionalInformation(PaymentInfo::RISK_LEVEL));
    }

    public function testMarksThePaymentPendingWhenTheCustomerMustAuthenticate(): void
    {
        $payment = $this->payment();

        (new PaymentIntentHandler(new PaymentIntentRecorder()))->handle($this->subject($payment), [
            'id' => 'pi_456',
            'status' => 'requires_action',
            'payment_method' => 'pm_unexpanded',
        ]);

        $this->assertTrue($payment->getIsTransactionPending());
        $this->assertSame(
            PaymentStateInterface::STATUS_REQUIRES_ACTION,
            $payment->getAdditionalInformation(PaymentStateInterface::INFO_STATUS)
        );
    }

    public function testMarksAnAuthorisationApprovedButUncaptured(): void
    {
        $payment = $this->payment();

        (new PaymentIntentHandler(new PaymentIntentRecorder()))->handle(
            $this->subject($payment),
            ['id' => 'pi_789', 'status' => 'requires_capture']
        );

        $this->assertFalse($payment->getIsTransactionPending());
        $this->assertSame(
            PaymentStateInterface::STATUS_AUTHORIZED,
            $payment->getAdditionalInformation(PaymentStateInterface::INFO_STATUS)
        );
    }

    private function payment(): Payment
    {
        return (new \ReflectionClass(Payment::class))->newInstanceWithoutConstructor();
    }

    /**
     * @return array{payment: PaymentDataObject}
     */
    private function subject(Payment $payment): array
    {
        return ['payment' => new PaymentDataObject($this->createStub(OrderAdapterInterface::class), $payment)];
    }
}
