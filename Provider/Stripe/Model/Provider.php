<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Api\Data\CartInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\OrderPaymentInterface;
use Psr\Log\LoggerInterface;
use UpturnStudio\Payments\Api\Data\CheckoutConfigInterface;
use UpturnStudio\Payments\Api\Data\CheckoutConfigInterfaceFactory;
use UpturnStudio\Payments\Api\Data\KeyValueInterfaceFactory;
use UpturnStudio\Payments\Api\Data\PaymentStateInterface;
use UpturnStudio\Payments\Api\Data\PaymentStateInterfaceFactory;
use UpturnStudio\Payments\Api\ProviderInterface;
use UpturnStudio\Payments\Api\WebhookHandlerInterface;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Config\Config;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Helper\PaymentInfo;

/**
 * The Stripe provider.
 */
class Provider implements ProviderInterface
{
    /**
     * @param Config $config
     * @param ApiClient $apiClient
     * @param AmountConverter $amountConverter
     * @param CheckoutConfigInterfaceFactory $checkoutConfigFactory
     * @param KeyValueInterfaceFactory $keyValueFactory
     * @param PaymentStateInterfaceFactory $paymentStateFactory
     * @param WebhookHandlerInterface $webhookHandler
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly Config $config,
        private readonly ApiClient $apiClient,
        private readonly AmountConverter $amountConverter,
        private readonly CheckoutConfigInterfaceFactory $checkoutConfigFactory,
        private readonly KeyValueInterfaceFactory $keyValueFactory,
        private readonly PaymentStateInterfaceFactory $paymentStateFactory,
        private readonly WebhookHandlerInterface $webhookHandler,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritdoc
     */
    public function getCode(): string
    {
        return Config::PROVIDER_CODE;
    }

    /**
     * @inheritdoc
     */
    public function getMethodCodes(): array
    {
        return [Config::CODE, Config::VAULT_CODE];
    }

    /**
     * @inheritdoc
     */
    public function isActive(int $storeId): bool
    {
        return $this->config->isConfigured($storeId);
    }

    /**
     * @inheritdoc
     */
    public function getCheckoutConfig(CartInterface $quote, string $methodCode): CheckoutConfigInterface
    {
        $storeId = (int) $quote->getStoreId();
        $currency = (string) $quote->getBaseCurrencyCode();
        $amount = (float) $quote->getBaseGrandTotal();
        $canSave = (int) $quote->getCustomerId() > 0 && $this->config->isVaultEnabled($storeId);

        $params = [
            'capture_method' => $this->config->getCaptureMethod($storeId),
            'payment_method_creation' => 'manual',
            'can_save_payment_method' => $canSave ? 'true' : 'false',
            'setup_future_usage_when_saving' => 'off_session',
            'allow_redirects' => $this->config->allowsRedirects($storeId) ? 'always' : 'never',
            'return_url' => $this->config->getReturnUrl($storeId),
            'api_version' => Config::API_VERSION,
        ];

        return $this->checkoutConfigFactory->create()
            ->setProviderCode($this->getCode())
            ->setMethodCode($methodCode)
            ->setPublicKey($this->config->getPublishableKey($storeId))
            ->setAmount($amount)
            ->setAmountMinor($this->amountConverter->toMinor($amount, $currency))
            ->setCurrency(strtolower($currency))
            ->setParams(array_map(
                fn (string $key, string $value) => $this->keyValueFactory->create()->setKey($key)->setValue($value),
                array_keys($params),
                array_values($params)
            ));
    }

    /**
     * @inheritdoc
     */
    public function getPaymentState(OrderInterface $order): PaymentStateInterface
    {
        $payment = $order->getPayment() ?? throw new LocalizedException(__('The order has no payment.'));
        $paymentIntent = $this->apiClient->request(
            'GET',
            'payment_intents/' . PaymentInfo::getPaymentIntentId($payment),
            [],
            (int) $order->getStoreId()
        );
        $status = PaymentInfo::toPaymentStatus((string) ($paymentIntent['status'] ?? ''));
        $state = $this->paymentStateFactory->create()->setStatus($status);

        if ($status === PaymentStateInterface::STATUS_REQUIRES_ACTION) {
            $state->setClientSecret((string) ($paymentIntent['client_secret'] ?? '') ?: null);
            $nextAction = (array) ($paymentIntent['next_action'] ?? []);
            if (($nextAction['type'] ?? '') === 'redirect_to_url') {
                $state->setRedirectUrl((string) ($nextAction['redirect_to_url']['url'] ?? '') ?: null);
            }
        }
        if ($status === PaymentStateInterface::STATUS_FAILED) {
            $state->setMessage(
                (string) __('The payment was not completed. Please try again or use a different payment method.')
            );
        }

        return $state;
    }

    /**
     * @inheritdoc
     */
    public function releaseOrphanedPayment(OrderPaymentInterface $payment, int $storeId): void
    {
        $paymentIntentId = (string) $payment->getAdditionalInformation(PaymentInfo::PAYMENT_INTENT);
        if ($paymentIntentId === '') {
            return;
        }
        $paymentIntent = $this->apiClient->request('GET', 'payment_intents/' . $paymentIntentId, [], $storeId);
        $status = (string) ($paymentIntent['status'] ?? '');
        if ($status === 'succeeded') {
            $this->apiClient->request(
                'POST',
                'refunds',
                ['payment_intent' => $paymentIntentId, 'metadata' => ['reason' => 'magento_order_not_saved']],
                $storeId,
                'upturn-orphan-refund-' . $paymentIntentId
            );
        } elseif ($status !== 'canceled') {
            $this->apiClient->request(
                'POST',
                sprintf('payment_intents/%s/cancel', $paymentIntentId),
                ['cancellation_reason' => 'abandoned'],
                $storeId,
                'upturn-orphan-cancel-' . $paymentIntentId
            );
        } else {
            return;
        }
        $this->logger->warning('Released the Stripe payment of an order that failed to save', [
            'payment_intent' => $paymentIntentId,
            'status' => $status,
        ]);
    }

    /**
     * @inheritdoc
     */
    public function getWebhookHandler(): ?WebhookHandlerInterface
    {
        return $this->webhookHandler;
    }
}
