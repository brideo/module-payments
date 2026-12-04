<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Psr\Log\LoggerInterface;
use UpturnStudio\Payments\Model\ProviderPool;

/**
 * When an order fails to save after the provider took the money (stock, totals, a crash in another observer),
 * asks the provider to release it so the customer is not charged for an order that does not exist.
 */
class VoidOrphanOnSubmitFailure implements ObserverInterface
{
    /**
     * @param ProviderPool $providerPool
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly ProviderPool $providerPool,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute(Observer $observer): void
    {
        $order = $observer->getEvent()->getData('order');
        $payment = $order instanceof OrderInterface ? $order->getPayment() : null;
        if ($payment === null) {
            return;
        }
        $provider = $this->providerPool->findByMethodCode((string) $payment->getMethod());
        if ($provider === null) {
            return;
        }
        try {
            $provider->releaseOrphanedPayment($payment, (int) $order->getStoreId());
        } catch (\Throwable $e) {
            $this->logger->critical('Upturn Payments could not release the payment of a failed order', [
                'order' => $order->getIncrementId(),
                'provider' => $provider->getCode(),
                'exception' => $e,
            ]);
        }
    }
}
