<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Test\Unit\Provider\Afterpay\Gateway\Command;

use Magento\Framework\Exception\LocalizedException;
use Magento\Payment\Gateway\Command\CommandException;
use Magento\Payment\Gateway\CommandInterface;
use Magento\Payment\Gateway\Data\OrderAdapterInterface;
use Magento\Payment\Gateway\Data\PaymentDataObject;
use Magento\Payment\Gateway\Http\ClientException;
use Magento\Sales\Model\Order\Payment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use UpturnStudio\Payments\Provider\Afterpay\Gateway\Command\PaymentCommand;
use UpturnStudio\Payments\Provider\Afterpay\Gateway\Command\PaymentReader;
use UpturnStudio\Payments\Provider\Afterpay\Gateway\Helper\PaymentInfo;

#[CoversClass(PaymentCommand::class)]
class PaymentCommandTest extends TestCase
{
    /**
     * @var Payment
     */
    private Payment $payment;

    protected function setUp(): void
    {
        $this->payment = (new \ReflectionClass(Payment::class))->newInstanceWithoutConstructor();
        $this->payment->setAdditionalInformation(PaymentInfo::CHECKOUT_TOKEN, 'tok_1');
    }

    public function testReversesAnApprovedPaymentWhenTheCallTimedOut(): void
    {
        $failure = new ClientException(__('Could not reach Afterpay. Please try again.'));
        $reader = $this->createMock(PaymentReader::class);
        $reader->expects($this->once())->method('retrieveByToken')->with('tok_1', 1)
            ->willReturn(['id' => '100101', 'status' => 'APPROVED', 'paymentState' => 'AUTH_APPROVED']);
        $reader->expects($this->once())->method('reverse')->with('tok_1', 1);
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('critical');

        $command = new PaymentCommand($this->failingCommand($failure), $reader, $logger);

        try {
            $command->execute($this->subject());
            $this->fail('Expected the original exception.');
        } catch (ClientException $e) {
            $this->assertSame($failure, $e);
        }
    }

    public function testReversesAnApprovedPaymentTheValidatorRejected(): void
    {
        $reader = $this->createMock(PaymentReader::class);
        $reader->method('retrieveByToken')
            ->willReturn(['id' => '100101', 'status' => 'APPROVED', 'paymentState' => 'CAPTURED']);
        $reader->expects($this->once())->method('reverse')->with('tok_1', 1);

        $command = new PaymentCommand(
            $this->failingCommand(new CommandException(__('Unexpected state'))),
            $reader,
            new NullLogger()
        );

        $this->expectException(CommandException::class);
        $command->execute($this->subject());
    }

    public function testDoesNotReverseADecline(): void
    {
        $reader = $this->createMock(PaymentReader::class);
        $reader->method('retrieveByToken')
            ->willReturn(['id' => '100101', 'status' => 'DECLINED', 'paymentState' => 'AUTH_DECLINED']);
        $reader->expects($this->never())->method('reverse');

        $command = new PaymentCommand(
            $this->failingCommand(new CommandException(__('Declined'))),
            $reader,
            new NullLogger()
        );

        $this->expectException(CommandException::class);
        $command->execute($this->subject());
    }

    public function testRethrowsTheOriginalFailureWhenThePaymentCannotBeReadBack(): void
    {
        $failure = new ClientException(__('Could not reach Afterpay. Please try again.'));
        $reader = $this->createMock(PaymentReader::class);
        $reader->method('retrieveByToken')->willThrowException(new ClientException(__('still down')));
        $reader->expects($this->never())->method('reverse');

        $command = new PaymentCommand($this->failingCommand($failure), $reader, new NullLogger());

        try {
            $command->execute($this->subject());
            $this->fail('Expected the original exception.');
        } catch (ClientException $e) {
            $this->assertSame($failure, $e);
        }
    }

    public function testRethrowsTheOriginalFailureWhenTheReversalFails(): void
    {
        $reader = $this->createMock(PaymentReader::class);
        $reader->method('retrieveByToken')
            ->willReturn(['id' => '100101', 'status' => 'APPROVED', 'paymentState' => 'AUTH_APPROVED']);
        $reader->expects($this->once())->method('reverse')->willThrowException(new ClientException(__('down')));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('critical');

        $command = new PaymentCommand(
            $this->failingCommand(new CommandException(__('Unexpected state'))),
            $reader,
            $logger
        );

        $this->expectException(CommandException::class);
        $command->execute($this->subject());
    }

    public function testLeavesASuccessfulPaymentAndBuilderRefusalsAlone(): void
    {
        $reader = $this->createMock(PaymentReader::class);
        $reader->expects($this->never())->method('retrieveByToken');
        $inner = $this->createMock(CommandInterface::class);
        $inner->expects($this->exactly(2))->method('execute')->willReturnOnConsecutiveCalls(
            null,
            $this->throwException(new LocalizedException(__('The checkout does not match the order.')))
        );
        $command = new PaymentCommand($inner, $reader, new NullLogger());

        $this->assertNull($command->execute($this->subject()));
        $this->expectException(LocalizedException::class);
        $command->execute($this->subject());
    }

    private function failingCommand(\Exception $failure): CommandInterface
    {
        $command = $this->createStub(CommandInterface::class);
        $command->method('execute')->willThrowException($failure);

        return $command;
    }

    /**
     * @return array{payment: PaymentDataObject, amount: float}
     */
    private function subject(): array
    {
        $order = $this->createConfiguredStub(
            OrderAdapterInterface::class,
            ['getStoreId' => 1, 'getOrderIncrementId' => '000000042']
        );

        return ['payment' => new PaymentDataObject($order, $this->payment), 'amount' => 99.0];
    }
}
