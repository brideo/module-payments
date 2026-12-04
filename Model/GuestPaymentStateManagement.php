<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Model;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\MaskedQuoteIdToQuoteIdInterface;
use Magento\Sales\Api\Data\OrderInterface;
use UpturnStudio\Payments\Api\Data\PaymentStateInterface;
use UpturnStudio\Payments\Api\GuestPaymentStateManagementInterface;

/**
 * Payment state of the order placed from a guest cart; the masked cart ID is the guest's proof of ownership.
 */
class GuestPaymentStateManagement implements GuestPaymentStateManagementInterface
{
    /**
     * @param MaskedQuoteIdToQuoteIdInterface $maskedQuoteIdToQuoteId
     * @param CartRepositoryInterface $cartRepository
     * @param OrderLocator $orderLocator
     * @param PaymentStateService $paymentStateService
     */
    public function __construct(
        private readonly MaskedQuoteIdToQuoteIdInterface $maskedQuoteIdToQuoteId,
        private readonly CartRepositoryInterface $cartRepository,
        private readonly OrderLocator $orderLocator,
        private readonly PaymentStateService $paymentStateService
    ) {
    }

    /**
     * @inheritdoc
     */
    public function get(string $cartId): PaymentStateInterface
    {
        return $this->paymentStateService->resolve($this->getGuestOrder($cartId));
    }

    /**
     * @inheritdoc
     */
    public function confirm(string $cartId): PaymentStateInterface
    {
        return $this->paymentStateService->confirm($this->getGuestOrder($cartId));
    }

    /**
     * Guest order placed from the cart.
     *
     * @param string $cartId
     * @return OrderInterface
     * @throws NoSuchEntityException
     */
    private function getGuestOrder(string $cartId): OrderInterface
    {
        $quoteId = $this->maskedQuoteIdToQuoteId->execute($cartId);
        $quote = $this->cartRepository->get($quoteId);
        $order = (int) $quote->getCustomerId() > 0 ? null : $this->orderLocator->getByQuoteId($quoteId);
        if ($order === null || (int) $order->getCustomerId() > 0) {
            throw new NoSuchEntityException(__('No order has been placed from this cart.'));
        }

        return $order;
    }
}
