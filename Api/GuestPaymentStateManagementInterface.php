<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Api;

/**
 * Payment state of the order placed from a guest cart, and confirmation after 3-D Secure or a redirect.
 *
 * @api
 */
interface GuestPaymentStateManagementInterface
{
    /**
     * Payment state of the order placed from the cart.
     *
     * @param string $cartId Masked cart ID the order was placed from.
     * @return \UpturnStudio\Payments\Api\Data\PaymentStateInterface
     * @throws \Magento\Framework\Exception\NoSuchEntityException
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function get(string $cartId): \UpturnStudio\Payments\Api\Data\PaymentStateInterface;

    /**
     * Ask the provider for the payment's outcome now and settle the order; call after the customer action.
     *
     * A failed payment cancels the order and reactivates the cart so the customer can pay again.
     *
     * @param string $cartId Masked cart ID the order was placed from.
     * @return \UpturnStudio\Payments\Api\Data\PaymentStateInterface
     * @throws \Magento\Framework\Exception\NoSuchEntityException
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function confirm(string $cartId): \UpturnStudio\Payments\Api\Data\PaymentStateInterface;
}
