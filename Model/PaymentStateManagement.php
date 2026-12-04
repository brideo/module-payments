<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Model;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use UpturnStudio\Payments\Api\Data\PaymentStateInterface;
use UpturnStudio\Payments\Api\PaymentStateManagementInterface;

/**
 * Payment state of a customer's own orders.
 */
class PaymentStateManagement implements PaymentStateManagementInterface
{
    /**
     * @param OrderRepositoryInterface $orderRepository
     * @param PaymentStateService $paymentStateService
     */
    public function __construct(
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly PaymentStateService $paymentStateService
    ) {
    }

    /**
     * @inheritdoc
     */
    public function get(int $customerId, int $orderId): PaymentStateInterface
    {
        return $this->paymentStateService->resolve($this->getCustomerOrder($customerId, $orderId));
    }

    /**
     * @inheritdoc
     */
    public function confirm(int $customerId, int $orderId): PaymentStateInterface
    {
        return $this->paymentStateService->confirm($this->getCustomerOrder($customerId, $orderId));
    }

    /**
     * Order of the customer; any other order is reported as missing.
     *
     * @param int $customerId
     * @param int $orderId
     * @return OrderInterface
     * @throws NoSuchEntityException
     */
    private function getCustomerOrder(int $customerId, int $orderId): OrderInterface
    {
        try {
            $order = $this->orderRepository->get($orderId);
        } catch (NoSuchEntityException) {
            $order = null;
        }
        // One message for "missing" and "not yours", so order ids cannot be probed.
        if ($order === null || $customerId <= 0 || (int) $order->getCustomerId() !== $customerId) {
            throw new NoSuchEntityException(__('The order does not exist.'));
        }

        return $order;
    }
}
