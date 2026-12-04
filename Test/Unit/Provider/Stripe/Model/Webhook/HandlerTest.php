<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Test\Unit\Provider\Stripe\Model\Webhook;

use Magento\Framework\Serialize\Serializer\Json;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\OrderPaymentInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use UpturnStudio\Payments\Exception\InvalidWebhookException;
use UpturnStudio\Payments\Model\OrderLocator;
use UpturnStudio\Payments\Model\PaymentReview\Synchronizer;
use UpturnStudio\Payments\Model\Webhook\Event;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Config\Config;
use UpturnStudio\Payments\Provider\Stripe\Model\AmountConverter;
use UpturnStudio\Payments\Provider\Stripe\Model\ApiClient;
use UpturnStudio\Payments\Provider\Stripe\Model\Webhook\Handler;
use UpturnStudio\Payments\Provider\Stripe\Model\Webhook\SignatureVerifier;

#[CoversClass(Handler::class)]
class HandlerTest extends TestCase
{
    private const SECRET = 'whsec_abc';

    /**
     * @var OrderLocator
     */
    private OrderLocator $orderLocator;

    /**
     * @var Synchronizer
     */
    private Synchronizer $synchronizer;

    protected function setUp(): void
    {
        $this->orderLocator = $this->createStub(OrderLocator::class);
        $this->synchronizer = $this->createStub(Synchronizer::class);
    }

    private function handler(): Handler
    {
        return new Handler(
            new SignatureVerifier(),
            $this->createConfiguredStub(Config::class, ['getWebhookSecret' => self::SECRET]),
            new Json(),
            $this->orderLocator,
            $this->synchronizer,
            $this->createStub(ApiClient::class),
            $this->createStub(OrderRepositoryInterface::class),
            new AmountConverter(),
            new NullLogger()
        );
    }

    public function testParsesASignedEvent(): void
    {
        $payload = '{"id":"evt_1","type":"payment_intent.succeeded","data":{"object":{"id":"pi_1"}}}';
        $timestamp = time();
        $signature = hash_hmac('sha256', $timestamp . '.' . $payload, self::SECRET);

        $event = $this->handler()->parse($payload, ['stripe-signature' => "t=$timestamp,v1=$signature"], 3);

        $this->assertSame('evt_1', $event->getId());
        $this->assertSame('payment_intent.succeeded', $event->getType());
        $this->assertSame(3, $event->getStoreId());
    }

    public function testRejectsAnUnsignedEvent(): void
    {
        $this->expectException(InvalidWebhookException::class);

        $this->handler()->parse('{"id":"evt_1"}', [], 1);
    }

    public function testSettlesTheOrderOfTheCurrentPaymentIntent(): void
    {
        $order = $this->order('pi_current');
        $this->orderLocator->method('getByIncrementId')->willReturnCallback(
            static fn (string $incrementId, ?int $storeId) => $incrementId === '100000009' && $storeId === 1 ? $order : null
        );
        $this->synchronizer = $this->createMock(Synchronizer::class);
        $this->synchronizer->expects($this->once())->method('sync')->with(9);

        $this->handler()->process($this->event('payment_intent.succeeded', 'pi_current'));
    }

    public function testIgnoresAnEventForASupersededPaymentIntent(): void
    {
        $this->orderLocator->method('getByIncrementId')->willReturn($this->order('pi_current'));
        $this->synchronizer = $this->createMock(Synchronizer::class);
        $this->synchronizer->expects($this->never())->method('sync');

        $this->handler()->process($this->event('payment_intent.payment_failed', 'pi_old_attempt'));
    }

    public function testIgnoresAnEventWhoseOrderIsStillBeingPlaced(): void
    {
        $this->orderLocator->method('getByIncrementId')->willReturn(null);
        $this->synchronizer = $this->createMock(Synchronizer::class);
        $this->synchronizer->expects($this->never())->method('sync');

        $this->handler()->process($this->event('payment_intent.succeeded', 'pi_new'));
    }

    private function event(string $type, string $paymentIntentId): Event
    {
        return new Event('evt_1', $type, 1, ['data' => ['object' => [
            'id' => $paymentIntentId,
            'metadata' => ['order_increment_id' => '100000009', 'store_id' => '1'],
        ]]]);
    }

    private function order(string $paymentIntentId): OrderInterface
    {
        $payment = $this->createStub(OrderPaymentInterface::class);
        $payment->method('getAdditionalInformation')->willReturn($paymentIntentId);

        return $this->createConfiguredStub(OrderInterface::class, ['getEntityId' => 9, 'getPayment' => $payment]);
    }
}
