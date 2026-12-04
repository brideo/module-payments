<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Cron;

use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Sales\Model\Order;
use Psr\Log\LoggerInterface;
use UpturnStudio\Payments\Api\Data\PaymentStateInterface;
use UpturnStudio\Payments\Model\Config;
use UpturnStudio\Payments\Model\PaymentReview\Synchronizer;
use UpturnStudio\Payments\Model\ProviderPool;

/**
 * Settles orders left in payment review: first asks the provider (a missed webhook), then cancels those whose
 * customer never finished 3-D Secure or the redirect. Payments the bank is still processing are left alone.
 */
class ExpireAbandonedPayments
{
    private const BATCH_SIZE = 100;

    /**
     * @param OrderRepositoryInterface $orderRepository
     * @param SearchCriteriaBuilder $searchCriteriaBuilder
     * @param ProviderPool $providerPool
     * @param Synchronizer $synchronizer
     * @param Config $config
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly SearchCriteriaBuilder $searchCriteriaBuilder,
        private readonly ProviderPool $providerPool,
        private readonly Synchronizer $synchronizer,
        private readonly Config $config,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Run the job.
     *
     * @return void
     */
    public function execute(): void
    {
        $cutoff = gmdate('Y-m-d H:i:s', time() - $this->config->getAbandonAfterMinutes() * 60);
        $criteria = $this->searchCriteriaBuilder
            ->addFilter(OrderInterface::STATE, Order::STATE_PAYMENT_REVIEW)
            ->addFilter(OrderInterface::CREATED_AT, $cutoff, 'lt')
            ->setPageSize(self::BATCH_SIZE)
            ->create();

        foreach ($this->orderRepository->getList($criteria)->getItems() as $order) {
            if ($this->providerPool->findByMethodCode((string) $order->getPayment()?->getMethod()) === null) {
                continue;
            }
            try {
                $this->settle((int) $order->getEntityId());
            } catch (\Throwable $e) {
                $this->logger->error('Upturn Payments could not settle an abandoned payment', [
                    'order' => $order->getIncrementId(),
                    'exception' => $e,
                ]);
            }
        }
    }

    /**
     * Sync one order and cancel it when the customer action is still outstanding.
     *
     * @param int $orderId
     * @return void
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    private function settle(int $orderId): void
    {
        $order = $this->synchronizer->sync($orderId);
        $status = $order->getPayment()?->getAdditionalInformation(PaymentStateInterface::INFO_STATUS);
        if ($order->getState() === Order::STATE_PAYMENT_REVIEW
            && $status === PaymentStateInterface::STATUS_REQUIRES_ACTION
        ) {
            $this->synchronizer->deny($orderId);
        }
    }
}
