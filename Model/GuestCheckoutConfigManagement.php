<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Model;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\MaskedQuoteIdToQuoteIdInterface;
use UpturnStudio\Payments\Api\Data\CheckoutConfigInterface;
use UpturnStudio\Payments\Api\GuestCheckoutConfigManagementInterface;

/**
 * Payment form configuration for a guest cart addressed by its masked ID.
 */
class GuestCheckoutConfigManagement implements GuestCheckoutConfigManagementInterface
{
    /**
     * @param MaskedQuoteIdToQuoteIdInterface $maskedQuoteIdToQuoteId
     * @param CartRepositoryInterface $cartRepository
     * @param CheckoutConfigManagement $checkoutConfigManagement
     */
    public function __construct(
        private readonly MaskedQuoteIdToQuoteIdInterface $maskedQuoteIdToQuoteId,
        private readonly CartRepositoryInterface $cartRepository,
        private readonly CheckoutConfigManagement $checkoutConfigManagement
    ) {
    }

    /**
     * @inheritdoc
     */
    public function get(string $cartId, string $methodCode): CheckoutConfigInterface
    {
        $quote = $this->cartRepository->getActive($this->maskedQuoteIdToQuoteId->execute($cartId));
        if ((int) $quote->getCustomerId() > 0) {
            throw new NoSuchEntityException(__('No such entity with %fieldName = %fieldValue', [
                'fieldName' => 'cartId',
                'fieldValue' => $cartId,
            ]));
        }

        return $this->checkoutConfigManagement->getForCart($quote, $methodCode);
    }
}
