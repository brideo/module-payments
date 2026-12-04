<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Model;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Sales\Api\Data\OrderInterface;

/**
 * Reactivates the cart of an order whose payment failed, so the customer can pay again with the same cart ID.
 */
class CartRestorer
{
    /**
     * @param CartRepositoryInterface $cartRepository
     */
    public function __construct(
        private readonly CartRepositoryInterface $cartRepository
    ) {
    }

    /**
     * Reactivate the order's cart unless the customer already has another active cart.
     *
     * @param OrderInterface $order
     * @return bool Whether the order's cart is active afterwards.
     */
    public function restore(OrderInterface $order): bool
    {
        try {
            $quote = $this->cartRepository->get((int) $order->getQuoteId());
        } catch (NoSuchEntityException) {
            return false;
        }
        if ($quote->getIsActive()) {
            return true;
        }
        $customerId = (int) $quote->getCustomerId();
        if ($customerId > 0 && $this->hasActiveCart($customerId)) {
            return false;
        }
        $quote->setIsActive(true);
        $quote->setReservedOrderId(null);
        $this->cartRepository->save($quote);

        return true;
    }

    /**
     * Whether the customer has an active cart.
     *
     * @param int $customerId
     * @return bool
     */
    private function hasActiveCart(int $customerId): bool
    {
        try {
            $this->cartRepository->getActiveForCustomer($customerId);

            return true;
        } catch (NoSuchEntityException) {
            return false;
        }
    }
}
