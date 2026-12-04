<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Model\Webhook;

use Magento\Framework\Serialize\Serializer\Json;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Psr\Log\LoggerInterface;
use UpturnStudio\Payments\Api\WebhookHandlerInterface;
use UpturnStudio\Payments\Exception\InvalidWebhookException;
use UpturnStudio\Payments\Model\OrderLocator;
use UpturnStudio\Payments\Model\PaymentReview\Synchronizer;
use UpturnStudio\Payments\Model\Webhook\Event;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Config\Config;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Helper\PaymentInfo;
use UpturnStudio\Payments\Provider\Stripe\Model\AmountConverter;
use UpturnStudio\Payments\Provider\Stripe\Model\ApiClient;

/**
 * Stripe webhooks. PaymentIntent events settle orders in payment review (3-D Secure finished in another tab,
 * a bank debit cleared, an abandoned redirect failed); dispute events are noted on the order.
 *
 * The event only says which order to look at: the synchroniser re-reads the PaymentIntent from Stripe, so an
 * out-of-order or replayed event cannot move an order to the wrong state.
 */
class Handler implements WebhookHandlerInterface
{
    private const SYNC_EVENTS = [
        'payment_intent.succeeded',
        'payment_intent.amount_capturable_updated',
        'payment_intent.payment_failed',
        'payment_intent.canceled',
        'payment_intent.processing',
    ];
    private const DISPUTE_EVENTS = ['charge.dispute.created', 'charge.dispute.closed'];

    /**
     * @param SignatureVerifier $signatureVerifier
     * @param Config $config
     * @param Json $json
     * @param OrderLocator $orderLocator
     * @param Synchronizer $synchronizer
     * @param ApiClient $apiClient
     * @param OrderRepositoryInterface $orderRepository
     * @param AmountConverter $amountConverter
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly SignatureVerifier $signatureVerifier,
        private readonly Config $config,
        private readonly Json $json,
        private readonly OrderLocator $orderLocator,
        private readonly Synchronizer $synchronizer,
        private readonly ApiClient $apiClient,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly AmountConverter $amountConverter,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritdoc
     */
    public function parse(string $payload, array $headers, int $storeId): Event
    {
        $this->signatureVerifier->verify(
            $payload,
            (string) ($headers['stripe-signature'] ?? ''),
            $this->config->getWebhookSecret($storeId)
        );
        try {
            $body = (array) $this->json->unserialize($payload);
        } catch (\InvalidArgumentException) {
            throw new InvalidWebhookException(__('The Stripe webhook body is not valid JSON.'));
        }
        if (empty($body['id']) || empty($body['type']) || !isset($body['data']['object'])) {
            throw new InvalidWebhookException(__('The Stripe webhook body is not an event.'));
        }

        return new Event((string) $body['id'], (string) $body['type'], $storeId, $body);
    }

    /**
     * @inheritdoc
     */
    public function process(Event $event): void
    {
        $object = (array) $event->getPayload()['data']['object'];
        if (in_array($event->getType(), self::SYNC_EVENTS, true)) {
            $this->syncPaymentIntent($object);
        } elseif (in_array($event->getType(), self::DISPUTE_EVENTS, true)) {
            $this->noteDispute($event->getType(), $object, $event->getStoreId());
        }
    }

    /**
     * Settle the order of a PaymentIntent.
     *
     * @param array $paymentIntent
     * @return void
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    private function syncPaymentIntent(array $paymentIntent): void
    {
        $order = $this->findOrder($paymentIntent);
        if ($order === null) {
            // Not ours, or the order is still being placed and will record the outcome itself.
            return;
        }
        $this->synchronizer->sync((int) $order->getEntityId());
    }

    /**
     * Add a dispute comment to the order of the disputed charge.
     *
     * @param string $type
     * @param array $dispute
     * @param int $storeId
     * @return void
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    private function noteDispute(string $type, array $dispute, int $storeId): void
    {
        $paymentIntentId = (string) ($dispute['payment_intent'] ?? '');
        if ($paymentIntentId === '') {
            return;
        }
        $paymentIntent = $this->apiClient->request('GET', 'payment_intents/' . $paymentIntentId, [], $storeId);
        $order = $this->findOrder($paymentIntent);
        if ($order === null) {
            return;
        }
        $currency = (string) ($dispute['currency'] ?? '');
        $amount = $this->amountConverter->toMajor((int) ($dispute['amount'] ?? 0), $currency);
        $comment = $type === 'charge.dispute.created'
            ? __(
                'Stripe: the customer disputed %1 %2 (reason: %3). '
                . 'Respond in the Stripe Dashboard before the deadline.',
                $amount,
                strtoupper((string) ($dispute['currency'] ?? '')),
                (string) ($dispute['reason'] ?? 'unknown')
            )
            : __('Stripe: the dispute was closed with status "%1".', (string) ($dispute['status'] ?? 'unknown'));
        $order->addCommentToStatusHistory((string) $comment);
        $this->orderRepository->save($order);
    }

    /**
     * Order a PaymentIntent belongs to, when its payment still carries that PaymentIntent.
     *
     * @param array $paymentIntent
     * @return OrderInterface|null
     */
    private function findOrder(array $paymentIntent): ?OrderInterface
    {
        $incrementId = (string) ($paymentIntent['metadata']['order_increment_id'] ?? '');
        $storeId = isset($paymentIntent['metadata']['store_id']) ? (int) $paymentIntent['metadata']['store_id'] : null;
        $order = $this->orderLocator->getByIncrementId($incrementId, $storeId);
        $recorded = (string) $order?->getPayment()?->getAdditionalInformation(PaymentInfo::PAYMENT_INTENT);
        if ($order === null || $recorded !== (string) ($paymentIntent['id'] ?? '')) {
            if ($order !== null) {
                $this->logger->info('Stripe event for a superseded PaymentIntent ignored', [
                    'order' => $incrementId,
                    'payment_intent' => $paymentIntent['id'] ?? null,
                ]);
            }

            return null;
        }

        return $order;
    }
}
