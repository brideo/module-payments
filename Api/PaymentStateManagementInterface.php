<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Api;

/**
 * Payment state of a logged-in customer's order, and confirmation after 3-D Secure or a redirect.
 *
 * @api
 */
interface PaymentStateManagementInterface
{
    /**
     * Payment state of one of the customer's orders.
     *
     * @param int $customerId
     * @param int $orderId
     * @return \UpturnStudio\Payments\Api\Data\PaymentStateInterface
     * @throws \Magento\Framework\Exception\NoSuchEntityException
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function get(int $customerId, int $orderId): \UpturnStudio\Payments\Api\Data\PaymentStateInterface;

    /**
     * Ask the provider for the payment's outcome now and settle the order; call after the customer action.
     *
     * A failed payment cancels the order and reactivates the cart so the customer can pay again.
     *
     * @param int $customerId
     * @param int $orderId
     * @return \UpturnStudio\Payments\Api\Data\PaymentStateInterface
     * @throws \Magento\Framework\Exception\NoSuchEntityException
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function confirm(int $customerId, int $orderId): \UpturnStudio\Payments\Api\Data\PaymentStateInterface;
}
