<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Model\PaymentReview;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment;
use UpturnStudio\Payments\Model\ProviderPool;

/**
 * Settles orders whose payment is in review (waiting for 3-D Secure, a redirect or the bank) through Magento's
 * own payment update flow: Payment::update() runs the provider's fetch_transaction_information command, which
 * marks the payment approved or denied, and Magento then invoices, sets processing or cancels the order.
 *
 * Webhooks, the storefront's confirm call, the admin "Get Payment Update" button and the abandonment cron all
 * end up here, so the order is serialised with a lock.
 */
class Synchronizer
{
    private const LOCK_PREFIX = 'upturn_payments_order_';
    private const LOCK_TIMEOUT = 30;

    /**
     * @param OrderRepositoryInterface $orderRepository
     * @param LockManagerInterface $lockManager
     * @param ProviderPool $providerPool
     */
    public function __construct(
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly LockManagerInterface $lockManager,
        private readonly ProviderPool $providerPool
    ) {
    }

    /**
     * Ask the provider for the payment's outcome and apply it to the order when it is in payment review.
     *
     * @param int $orderId
     * @return OrderInterface The order as it stands afterwards.
     * @throws LocalizedException
     */
    public function sync(int $orderId): OrderInterface
    {
        return $this->withLock($orderId, static function (Payment $payment): void {
            $payment->update(true);
        });
    }

    /**
     * Deny a payment still in review: the provider cancels it and Magento cancels the order.
     *
     * @param int $orderId
     * @return OrderInterface
     * @throws LocalizedException
     */
    public function deny(int $orderId): OrderInterface
    {
        return $this->withLock($orderId, static function (Payment $payment): void {
            $payment->deny(true);
        });
    }

    /**
     * Run a payment review action on the order under a lock, then save it.
     *
     * @param int $orderId
     * @param callable $action Receives the order payment.
     * @return OrderInterface
     * @throws LocalizedException
     */
    private function withLock(int $orderId, callable $action): OrderInterface
    {
        $lockName = self::LOCK_PREFIX . $orderId;
        if (!$this->lockManager->lock($lockName, self::LOCK_TIMEOUT)) {
            throw new LocalizedException(__('The payment of this order is being updated. Please try again shortly.'));
        }
        try {
            $order = $this->orderRepository->get($orderId);
            $payment = $order->getPayment();
            if ($order->getState() !== Order::STATE_PAYMENT_REVIEW
                || !$payment instanceof Payment
                || $this->providerPool->findByMethodCode((string) $payment->getMethod()) === null
            ) {
                return $order;
            }
            $action($payment);
            $this->orderRepository->save($order);

            return $order;
        } finally {
            $this->lockManager->unlock($lockName);
        }
    }
}
