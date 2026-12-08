<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Test\Unit\Provider\Afterpay\Gateway\Command;

use Magento\Payment\Gateway\CommandInterface;
use Magento\Payment\Gateway\Data\OrderAdapterInterface;
use Magento\Payment\Gateway\Data\PaymentDataObject;
use Magento\Sales\Model\Order\Payment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UpturnStudio\Payments\Api\Data\PaymentStateInterface;
use UpturnStudio\Payments\Provider\Afterpay\Gateway\Command\PaymentReader;
use UpturnStudio\Payments\Provider\Afterpay\Gateway\Command\VoidCommand;
use UpturnStudio\Payments\Provider\Afterpay\Gateway\Helper\PaymentInfo;
use UpturnStudio\Payments\Provider\Afterpay\Gateway\Helper\PaymentRecorder;

#[CoversClass(VoidCommand::class)]
class VoidCommandTest extends TestCase
{
    /**
     * @var Payment
     */
    private Payment $payment;

    protected function setUp(): void
    {
        $this->payment = (new \ReflectionClass(Payment::class))->newInstanceWithoutConstructor();
        $this->payment->setAdditionalInformation(PaymentInfo::ORDER_ID, '500');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function releasedStates(): array
    {
        return ['expired' => ['EXPIRED'], 'voided' => ['VOIDED'], 'reversed' => ['REVERSED']];
    }

    #[DataProvider('releasedStates')]
    public function testClosesAnAlreadyReleasedAuthorisationWithoutCallingAfterpay(string $state): void
    {
        $reader = $this->createMock(PaymentReader::class);
        $reader->expects($this->once())->method('retrieve')->with('500', 1)
            ->willReturn(['id' => '500', 'status' => 'APPROVED', 'paymentState' => $state]);
        $gatewayVoid = $this->createMock(CommandInterface::class);
        $gatewayVoid->expects($this->never())->method('execute');

        $result = (new VoidCommand($gatewayVoid, $reader, new PaymentRecorder()))->execute($this->subject());

        $this->assertNull($result);
        $this->assertSame($state, $this->payment->getAdditionalInformation(PaymentInfo::PAYMENT_STATE));
        $this->assertSame(
            PaymentStateInterface::STATUS_CANCELED,
            $this->payment->getAdditionalInformation(PaymentStateInterface::INFO_STATUS)
        );
        $this->assertSame('500-void', $this->payment->getTransactionId());
        $this->assertTrue($this->payment->getIsTransactionClosed());
        $this->assertTrue($this->payment->getShouldCloseParentTransaction());
    }

    public function testVoidsAnOpenAuthorisationThroughTheGateway(): void
    {
        $reader = $this->createStub(PaymentReader::class);
        $reader->method('retrieve')
            ->willReturn(['id' => '500', 'status' => 'APPROVED', 'paymentState' => 'AUTH_APPROVED']);
        $subject = $this->subject();
        $gatewayVoid = $this->createMock(CommandInterface::class);
        $gatewayVoid->expects($this->once())->method('execute')->with($subject);

        (new VoidCommand($gatewayVoid, $reader, new PaymentRecorder()))->execute($subject);

        $this->assertNull($this->payment->getAdditionalInformation(PaymentInfo::PAYMENT_STATE));
    }

    /**
     * @return array{payment: PaymentDataObject}
     */
    private function subject(): array
    {
        $order = $this->createConfiguredStub(OrderAdapterInterface::class, ['getStoreId' => 1]);

        return ['payment' => new PaymentDataObject($order, $this->payment)];
    }
}
