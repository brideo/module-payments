<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Model\GraphQl;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\GraphQl\Exception\GraphQlAuthorizationException;
use Magento\Framework\GraphQl\Exception\GraphQlNoSuchEntityException;
use Magento\GraphQl\Model\Query\ContextInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\MaskedQuoteIdToQuoteIdInterface;
use Magento\Sales\Api\Data\OrderInterface;
use UpturnStudio\Payments\Model\OrderLocator;

/**
 * Order placed from a cart, after checking the cart belongs to the caller. Works on carts that are no longer
 * active, which core's GetCartForUser refuses.
 */
class CartOrderProvider
{
    /**
     * @param MaskedQuoteIdToQuoteIdInterface $maskedQuoteIdToQuoteId
     * @param CartRepositoryInterface $cartRepository
     * @param OrderLocator $orderLocator
     */
    public function __construct(
        private readonly MaskedQuoteIdToQuoteIdInterface $maskedQuoteIdToQuoteId,
        private readonly CartRepositoryInterface $cartRepository,
        private readonly OrderLocator $orderLocator
    ) {
    }

    /**
     * Order placed from the caller's cart.
     *
     * @param string $maskedCartId
     * @param ContextInterface $context
     * @return OrderInterface
     * @throws GraphQlNoSuchEntityException
     * @throws GraphQlAuthorizationException
     */
    public function get(string $maskedCartId, ContextInterface $context): OrderInterface
    {
        try {
            $quoteId = $this->maskedQuoteIdToQuoteId->execute($maskedCartId);
            $quote = $this->cartRepository->get($quoteId);
        } catch (NoSuchEntityException) {
            throw new GraphQlNoSuchEntityException(__('Could not find a cart with ID "%1".', $maskedCartId));
        }
        $cartCustomerId = (int) $quote->getCustomerId();
        $isCustomer = (bool) $context->getExtensionAttributes()->getIsCustomer();
        $callerId = $isCustomer ? (int) $context->getUserId() : 0;
        if ($cartCustomerId !== $callerId) {
            throw new GraphQlAuthorizationException(
                __('The current user cannot perform operations on cart "%1".', $maskedCartId)
            );
        }
        $storeId = (int) $context->getExtensionAttributes()->getStore()->getId();
        $order = $this->orderLocator->getByQuoteId($quoteId);
        if ($order === null || (int) $order->getStoreId() !== $storeId) {
            throw new GraphQlNoSuchEntityException(__('No order has been placed from this cart.'));
        }

        return $order;
    }
}
