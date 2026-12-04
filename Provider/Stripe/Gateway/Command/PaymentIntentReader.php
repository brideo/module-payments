<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Gateway\Command;

use Magento\Payment\Gateway\Data\PaymentDataObjectInterface;
use Psr\Log\LoggerInterface;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Helper\PaymentInfo;
use UpturnStudio\Payments\Provider\Stripe\Model\AmountConverter;
use UpturnStudio\Payments\Provider\Stripe\Model\ApiClient;
use UpturnStudio\Payments\Provider\Stripe\Model\ApiException;

/**
 * Reads, checks and cancels the PaymentIntent of an order for the payment review commands.
 */
class PaymentIntentReader
{
    private const CANCELABLE = [
        'requires_payment_method', 'requires_capture', 'requires_confirmation', 'requires_action', 'processing',
    ];

    /**
     * @param ApiClient $apiClient
     * @param AmountConverter $amountConverter
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly ApiClient $apiClient,
        private readonly AmountConverter $amountConverter,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Current PaymentIntent of the payment, with payment_method and latest_charge expanded.
     *
     * @param PaymentDataObjectInterface $paymentDO
     * @return array
     * @throws \Magento\Framework\Exception\LocalizedException
     * @throws \Magento\Payment\Gateway\Http\ClientException
     */
    public function retrieve(PaymentDataObjectInterface $paymentDO): array
    {
        return $this->apiClient->request(
            'GET',
            'payment_intents/' . PaymentInfo::getPaymentIntentId($paymentDO->getPayment()),
            ['expand' => ['payment_method', 'latest_charge']],
            (int) $paymentDO->getOrder()->getStoreId()
        );
    }

    /**
     * Whether the PaymentIntent is for exactly the order's amount and currency.
     *
     * @param PaymentDataObjectInterface $paymentDO
     * @param array $paymentIntent
     * @return bool
     */
    public function matchesOrder(PaymentDataObjectInterface $paymentDO, array $paymentIntent): bool
    {
        $order = $paymentDO->getOrder();
        $currency = (string) $order->getCurrencyCode();
        $expected = $this->amountConverter->toMinor((float) $order->getGrandTotalAmount(), $currency);
        $matches = (int) ($paymentIntent['amount'] ?? -1) === $expected
            && strtolower((string) ($paymentIntent['currency'] ?? '')) === strtolower($currency);
        if (!$matches) {
            $this->logger->critical('Stripe PaymentIntent does not match the order total', [
                'order' => $order->getOrderIncrementId(),
                'payment_intent' => $paymentIntent['id'] ?? null,
                'expected' => $expected . ' ' . $currency,
                'actual' => ($paymentIntent['amount'] ?? '?') . ' ' . ($paymentIntent['currency'] ?? '?'),
            ]);
        }

        return $matches;
    }

    /**
     * Cancel the PaymentIntent when Stripe still allows it, so it can no longer be paid.
     *
     * @param PaymentDataObjectInterface $paymentDO
     * @param array $paymentIntent
     * @return bool Whether it is cancelled afterwards.
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function cancel(PaymentDataObjectInterface $paymentDO, array $paymentIntent): bool
    {
        $status = (string) ($paymentIntent['status'] ?? '');
        if ($status === 'canceled') {
            return true;
        }
        if (!in_array($status, self::CANCELABLE, true)) {
            return false;
        }
        try {
            $this->apiClient->request(
                'POST',
                sprintf('payment_intents/%s/cancel', $paymentIntent['id']),
                ['cancellation_reason' => 'abandoned'],
                (int) $paymentDO->getOrder()->getStoreId(),
                'upturn-cancel-' . $paymentIntent['id']
            );

            return true;
        } catch (ApiException $e) {
            $this->logger->warning('Stripe refused to cancel a PaymentIntent', [
                'payment_intent' => $paymentIntent['id'],
                'error' => $e->getErrorCode(),
            ]);

            return false;
        }
    }
}
