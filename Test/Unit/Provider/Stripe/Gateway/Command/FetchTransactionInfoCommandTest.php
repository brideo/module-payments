<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Test\Unit\Provider\Stripe\Gateway\Command;

use Magento\Payment\Gateway\Data\OrderAdapterInterface;
use Magento\Payment\Gateway\Data\PaymentDataObject;
use Magento\Sales\Model\Order\Payment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UpturnStudio\Payments\Api\Data\PaymentStateInterface;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Command\FetchTransactionInfoCommand;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Command\PaymentIntentReader;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Helper\PaymentIntentRecorder;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Response\VaultDetailsHandler;

#[CoversClass(FetchTransactionInfoCommand::class)]
class FetchTransactionInfoCommandTest extends TestCase
{
    /**
     * @var PaymentIntentReader
     */
    private PaymentIntentReader $reader;

    /**
     * @var VaultDetailsHandler
     */
    private VaultDetailsHandler $vaultDetailsHandler;

    /**
     * @var Payment
     */
    private Payment $payment;

    protected function setUp(): void
    {
        $this->reader = $this->createStub(PaymentIntentReader::class);
        $this->vaultDetailsHandler = $this->createStub(VaultDetailsHandler::class);
        $this->payment = (new \ReflectionClass(Payment::class))->newInstanceWithoutConstructor();
    }

    public function testApprovesAPaymentTakenForTheOrderTotalAndVaultsTheCard(): void
    {
        $this->reader->method('retrieve')->willReturn(['id' => 'pi_1', 'status' => 'succeeded']);
        $this->reader->method('matchesOrder')->willReturn(true);
        $this->vaultDetailsHandler = $this->createMock(VaultDetailsHandler::class);
        $this->vaultDetailsHandler->expects($this->once())->method('handle');

        $this->command()->execute($this->subject());

        $this->assertTrue($this->payment->getIsTransactionApproved());
        $this->assertNull($this->payment->getIsTransactionDenied());
    }

    public function testFlagsFraudInsteadOfApprovingAPaymentForTheWrongAmount(): void
    {
        $this->reader->method('retrieve')->willReturn(['id' => 'pi_1', 'status' => 'requires_capture']);
        $this->reader->method('matchesOrder')->willReturn(false);
        $this->vaultDetailsHandler = $this->createMock(VaultDetailsHandler::class);
        $this->vaultDetailsHandler->expects($this->never())->method('handle');

        $this->command()->execute($this->subject());

        $this->assertNull($this->payment->getIsTransactionApproved());
        $this->assertTrue($this->payment->getIsFraudDetected());
    }

    public function testCancelsAndDeniesAPaymentWhoseAuthenticationFailed(): void
    {
        $paymentIntent = ['id' => 'pi_1', 'status' => 'requires_payment_method'];
        $this->reader = $this->createMock(PaymentIntentReader::class);
        $this->reader->method('retrieve')->willReturn($paymentIntent);
        $this->reader->expects($this->once())->method('cancel')->with($this->anything(), $paymentIntent)->willReturn(true);

        $this->command()->execute($this->subject());

        $this->assertTrue($this->payment->getIsTransactionDenied());
        $this->assertSame(
            PaymentStateInterface::STATUS_FAILED,
            $this->payment->getAdditionalInformation(PaymentStateInterface::INFO_STATUS)
        );
    }

    public function testLeavesAPaymentStillWaitingForTheCustomerInReview(): void
    {
        $this->reader = $this->createMock(PaymentIntentReader::class);
        $this->reader->method('retrieve')->willReturn(['id' => 'pi_1', 'status' => 'requires_action']);
        $this->reader->expects($this->never())->method('cancel');

        $result = $this->command()->execute($this->subject());

        $this->assertSame(['status' => 'requires_action'], $result);
        $this->assertNull($this->payment->getIsTransactionApproved());
        $this->assertNull($this->payment->getIsTransactionDenied());
    }

    private function command(): FetchTransactionInfoCommand
    {
        return new FetchTransactionInfoCommand($this->reader, new PaymentIntentRecorder(), $this->vaultDetailsHandler);
    }

    /**
     * @return array{payment: PaymentDataObject}
     */
    private function subject(): array
    {
        return ['payment' => new PaymentDataObject($this->createStub(OrderAdapterInterface::class), $this->payment)];
    }
}
