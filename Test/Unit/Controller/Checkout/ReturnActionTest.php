<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Test\Unit\Controller\Checkout;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Message\ManagerInterface as MessageManagerInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\OrderPaymentInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use UpturnStudio\Payments\Api\Data\PaymentStateInterface;
use UpturnStudio\Payments\Api\ProviderInterface;
use UpturnStudio\Payments\Controller\Checkout\ReturnAction;
use UpturnStudio\Payments\Model\Data\PaymentState;
use UpturnStudio\Payments\Model\PaymentStateService;
use UpturnStudio\Payments\Model\ProviderPool;

#[CoversClass(ReturnAction::class)]
class ReturnActionTest extends TestCase
{
    private string $path = '';

    /**
     * @return array<string, array{string, string}>
     */
    public static function outcomes(): array
    {
        return [
            'succeeded' => [PaymentStateInterface::STATUS_SUCCEEDED, 'checkout/onepage/success'],
            'authorised' => [PaymentStateInterface::STATUS_AUTHORIZED, 'checkout/onepage/success'],
            'still processing' => [PaymentStateInterface::STATUS_PROCESSING, 'checkout/onepage/success'],
            'failed' => [PaymentStateInterface::STATUS_FAILED, 'checkout/cart'],
            'abandoned' => [PaymentStateInterface::STATUS_REQUIRES_ACTION, 'checkout/cart'],
        ];
    }

    #[DataProvider('outcomes')]
    public function testSettlesTheSessionsLastOrderAndRedirects(string $status, string $expectedPath): void
    {
        $state = (new \ReflectionClass(PaymentState::class))->newInstanceWithoutConstructor();
        $state->setData(PaymentStateInterface::STATUS, $status);
        $service = $this->createMock(PaymentStateService::class);
        $service->expects($this->once())->method('confirm')->willReturn($state);

        $this->action(42, 'upturn_stripe', $service)->execute();

        $this->assertSame($expectedPath, $this->path);
    }

    public function testDoesNothingWithoutAnOrderInTheSession(): void
    {
        $service = $this->createMock(PaymentStateService::class);
        $service->expects($this->never())->method('confirm');

        $this->action(0, 'upturn_stripe', $service)->execute();

        $this->assertSame('checkout/cart', $this->path);
    }

    public function testLeavesOrdersOfOtherPaymentMethodsAlone(): void
    {
        $service = $this->createMock(PaymentStateService::class);
        $service->expects($this->never())->method('confirm');

        $this->action(42, 'checkmo', $service)->execute();

        $this->assertSame('checkout/cart', $this->path);
    }

    private function action(int $lastOrderId, string $method, PaymentStateService $service): ReturnAction
    {
        // getLastOrderId() is a magic session getter, so stub it with a subclass.
        $session = new class ($lastOrderId) extends CheckoutSession {
            // phpcs:ignore Magento2.CodeAnalysis.EmptyBlock.DetectedFunction -- skip the session's constructor
            public function __construct(private readonly int $lastOrderId)
            {
            }

            public function getLastOrderId(): int
            {
                return $this->lastOrderId;
            }
        };

        $payment = $this->createConfiguredStub(OrderPaymentInterface::class, ['getMethod' => $method]);
        $order = $this->createConfiguredStub(OrderInterface::class, ['getPayment' => $payment]);
        $orderRepository = $this->createConfiguredStub(OrderRepositoryInterface::class, ['get' => $order]);

        $providerPool = $this->createStub(ProviderPool::class);
        $providerPool->method('findByMethodCode')->willReturnCallback(
            fn (string $code) => $code === 'upturn_stripe' ? $this->createStub(ProviderInterface::class) : null
        );

        $redirect = $this->createStub(Redirect::class);
        $redirect->method('setPath')->willReturnCallback(function (string $path) use ($redirect) {
            $this->path = $path;
            return $redirect;
        });
        $redirectFactory = $this->createConfiguredStub(RedirectFactory::class, ['create' => $redirect]);

        return new ReturnAction(
            $session,
            $orderRepository,
            $providerPool,
            $service,
            $redirectFactory,
            $this->createStub(MessageManagerInterface::class),
            new NullLogger()
        );
    }
}
