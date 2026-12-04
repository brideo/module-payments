<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Model\Order;
use UpturnStudio\Payments\Api\Data\PaymentStateInterface;
use UpturnStudio\Payments\Api\Data\PaymentStateInterfaceFactory;
use UpturnStudio\Payments\Model\PaymentReview\Synchronizer;

/**
 * Describes an order's payment for the storefront and settles it on request. Callers check ownership first.
 */
class PaymentStateService
{
    private const FINAL_FAILURES = [PaymentStateInterface::STATUS_FAILED, PaymentStateInterface::STATUS_CANCELED];

    /**
     * @param ProviderPool $providerPool
     * @param PaymentStateInterfaceFactory $paymentStateFactory
     * @param Synchronizer $synchronizer
     * @param CartRestorer $cartRestorer
     */
    public function __construct(
        private readonly ProviderPool $providerPool,
        private readonly PaymentStateInterfaceFactory $paymentStateFactory,
        private readonly Synchronizer $synchronizer,
        private readonly CartRestorer $cartRestorer
    ) {
    }

    /**
     * Payment state of the order; asks the provider only while the order is in payment review.
     *
     * @param OrderInterface $order
     * @return PaymentStateInterface
     * @throws LocalizedException
     */
    public function resolve(OrderInterface $order): PaymentStateInterface
    {
        $payment = $order->getPayment();
        $methodCode = (string) $payment?->getMethod();
        $provider = $this->providerPool->getByMethodCode($methodCode);

        if ($order->getState() === Order::STATE_PAYMENT_REVIEW) {
            $state = $provider->getPaymentState($order);
        } else {
            $state = $this->paymentStateFactory->create();
            $state->setStatus($this->settledStatus($order));
        }

        return $state->setOrderId((int) $order->getEntityId())
            ->setOrderNumber((string) $order->getIncrementId())
            ->setProviderCode($provider->getCode())
            ->setMethodCode($methodCode)
            ->setOrderState((string) $order->getState());
    }

    /**
     * Settle the order with the provider's latest outcome, then describe it; restores the cart on failure.
     *
     * @param OrderInterface $order
     * @return PaymentStateInterface
     * @throws LocalizedException
     */
    public function confirm(OrderInterface $order): PaymentStateInterface
    {
        $orderId = (int) $order->getEntityId();
        $order = $this->synchronizer->sync($orderId);
        $state = $this->resolve($order);
        if (in_array($state->getStatus(), self::FINAL_FAILURES, true)
            && $order->getState() === Order::STATE_PAYMENT_REVIEW
        ) {
            // The sync and the state read are two provider reads: right after a failed 3-D Secure the
            // first can still see "requires_action". The provider now reports a failure, so settle again.
            $order = $this->synchronizer->sync($orderId);
            $state = $this->resolve($order);
        }
        if (in_array($state->getStatus(), self::FINAL_FAILURES, true)) {
            $state->setCartRestored($this->cartRestorer->restore($order));
            if ($state->getMessage() === null) {
                $state->setMessage(
                    (string) __('The payment was not completed. Please try again or use a different payment method.')
                );
            }
        }

        return $state;
    }

    /**
     * Status of a payment that is no longer in review.
     *
     * @param OrderInterface $order
     * @return string
     */
    private function settledStatus(OrderInterface $order): string
    {
        $known = (string) $order->getPayment()?->getAdditionalInformation(PaymentStateInterface::INFO_STATUS);
        if (in_array($order->getState(), [Order::STATE_CANCELED, Order::STATE_CLOSED], true)
            && (float) $order->getBaseTotalPaid() <= 0.0
        ) {
            return $known === PaymentStateInterface::STATUS_FAILED
                ? PaymentStateInterface::STATUS_FAILED
                : PaymentStateInterface::STATUS_CANCELED;
        }
        if ((float) $order->getBaseTotalPaid() > 0.0) {
            return PaymentStateInterface::STATUS_SUCCEEDED;
        }

        return $known === PaymentStateInterface::STATUS_SUCCEEDED
            ? PaymentStateInterface::STATUS_SUCCEEDED
            : PaymentStateInterface::STATUS_AUTHORIZED;
    }
}
