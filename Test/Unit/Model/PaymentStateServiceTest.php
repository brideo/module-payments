<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Test\Unit\Model;

use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\OrderPaymentInterface;
use Magento\Sales\Model\Order;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UpturnStudio\Payments\Api\Data\PaymentStateInterface;
use UpturnStudio\Payments\Api\Data\PaymentStateInterfaceFactory;
use UpturnStudio\Payments\Api\ProviderInterface;
use UpturnStudio\Payments\Model\CartRestorer;
use UpturnStudio\Payments\Model\Data\PaymentState;
use UpturnStudio\Payments\Model\PaymentReview\Synchronizer;
use UpturnStudio\Payments\Model\PaymentStateService;
use UpturnStudio\Payments\Model\ProviderPool;

#[CoversClass(PaymentStateService::class)]
class PaymentStateServiceTest extends TestCase
{
    public function testAsksTheProviderWhileTheOrderIsInPaymentReview(): void
    {
        $provider = $this->provider(true);
        $provider->expects($this->once())->method('getPaymentState')
            ->willReturn($this->state()->setStatus(PaymentStateInterface::STATUS_REQUIRES_ACTION)->setClientSecret('pi_1_secret'));

        $state = $this->service($provider)->resolve($this->order(Order::STATE_PAYMENT_REVIEW));

        $this->assertSame(PaymentStateInterface::STATUS_REQUIRES_ACTION, $state->getStatus());
        $this->assertSame('pi_1_secret', $state->getClientSecret());
        $this->assertSame('100000001', $state->getOrderNumber());
        $this->assertSame('stripe', $state->getProviderCode());
    }

    public function testDescribesASettledOrderWithoutCallingTheProvider(): void
    {
        $provider = $this->provider(true);
        $provider->expects($this->never())->method('getPaymentState');
        $service = $this->service($provider);

        $this->assertSame(
            PaymentStateInterface::STATUS_SUCCEEDED,
            $service->resolve($this->order(Order::STATE_PROCESSING, 25.0))->getStatus()
        );
        $this->assertSame(
            PaymentStateInterface::STATUS_AUTHORIZED,
            $service->resolve($this->order(Order::STATE_PROCESSING, 0.0, PaymentStateInterface::STATUS_AUTHORIZED))->getStatus()
        );
        $this->assertSame(
            PaymentStateInterface::STATUS_FAILED,
            $service->resolve($this->order(Order::STATE_CANCELED, 0.0, PaymentStateInterface::STATUS_FAILED))->getStatus()
        );
    }

    public function testConfirmingAFailedPaymentRestoresTheCart(): void
    {
        $failed = $this->order(Order::STATE_CANCELED, 0.0, PaymentStateInterface::STATUS_FAILED);
        $synchronizer = $this->createMock(Synchronizer::class);
        $synchronizer->expects($this->once())->method('sync')->with(5)->willReturn($failed);
        $cartRestorer = $this->createMock(CartRestorer::class);
        $cartRestorer->expects($this->once())->method('restore')->with($failed)->willReturn(true);

        $state = $this->service($this->provider(), $synchronizer, $cartRestorer)
            ->confirm($this->order(Order::STATE_PAYMENT_REVIEW));

        $this->assertSame(PaymentStateInterface::STATUS_FAILED, $state->getStatus());
        $this->assertTrue($state->getCartRestored());
        $this->assertNotNull($state->getMessage());
    }

    public function testSettlesAgainWhenTheProviderReportsAFailureTheSyncDidNotSee(): void
    {
        $stillInReview = $this->order(Order::STATE_PAYMENT_REVIEW);
        $denied = $this->order(Order::STATE_CANCELED, 0.0, PaymentStateInterface::STATUS_FAILED);
        $synchronizer = $this->createMock(Synchronizer::class);
        $synchronizer->expects($this->exactly(2))->method('sync')->with(5)
            ->willReturnOnConsecutiveCalls($stillInReview, $denied);
        $provider = $this->provider(true);
        $provider->expects($this->once())->method('getPaymentState')
            ->willReturn($this->state()->setStatus(PaymentStateInterface::STATUS_FAILED));
        $cartRestorer = $this->createMock(CartRestorer::class);
        $cartRestorer->expects($this->once())->method('restore')->with($denied)->willReturn(true);

        $state = $this->service($provider, $synchronizer, $cartRestorer)->confirm($stillInReview);

        $this->assertSame(PaymentStateInterface::STATUS_FAILED, $state->getStatus());
        $this->assertSame(Order::STATE_CANCELED, $state->getOrderState());
    }

    public function testConfirmingASucceededPaymentLeavesTheCartAlone(): void
    {
        $synchronizer = $this->createStub(Synchronizer::class);
        $synchronizer->method('sync')->willReturn($this->order(Order::STATE_PROCESSING, 25.0));
        $cartRestorer = $this->createMock(CartRestorer::class);
        $cartRestorer->expects($this->never())->method('restore');

        $state = $this->service($this->provider(), $synchronizer, $cartRestorer)
            ->confirm($this->order(Order::STATE_PAYMENT_REVIEW));

        $this->assertSame(PaymentStateInterface::STATUS_SUCCEEDED, $state->getStatus());
        $this->assertFalse($state->getCartRestored());
    }

    /**
     * @return ($withExpectations is true ? ProviderInterface&\PHPUnit\Framework\MockObject\MockObject : ProviderInterface)
     */
    private function provider(bool $withExpectations = false): ProviderInterface
    {
        $provider = $withExpectations
            ? $this->createMock(ProviderInterface::class)
            : $this->createStub(ProviderInterface::class);
        $provider->method('getCode')->willReturn('stripe');
        $provider->method('getMethodCodes')->willReturn(['upturn_stripe', 'upturn_stripe_vault']);

        return $provider;
    }

    private function service(
        ProviderInterface $provider,
        ?Synchronizer $synchronizer = null,
        ?CartRestorer $cartRestorer = null
    ): PaymentStateService {
        $factory = $this->createStub(PaymentStateInterfaceFactory::class);
        $factory->method('create')->willReturnCallback(fn () => $this->state());

        return new PaymentStateService(
            new ProviderPool(['stripe' => $provider]),
            $factory,
            $synchronizer ?? $this->createStub(Synchronizer::class),
            $cartRestorer ?? $this->createStub(CartRestorer::class)
        );
    }

    private function order(string $state, float $paid = 0.0, ?string $knownStatus = null): OrderInterface
    {
        $payment = $this->createStub(OrderPaymentInterface::class);
        $payment->method('getMethod')->willReturn('upturn_stripe');
        $payment->method('getAdditionalInformation')->willReturn($knownStatus);

        return $this->createConfiguredStub(OrderInterface::class, [
            'getEntityId' => 5,
            'getIncrementId' => '100000001',
            'getState' => $state,
            'getBaseTotalPaid' => $paid,
            'getPayment' => $payment,
        ]);
    }

    private function state(): PaymentState
    {
        return (new \ReflectionClass(PaymentState::class))->newInstanceWithoutConstructor();
    }
}
