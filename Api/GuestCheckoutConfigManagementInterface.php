<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Api;

/**
 * Payment form configuration for a guest cart.
 *
 * @api
 */
interface GuestCheckoutConfigManagementInterface
{
    /**
     * Configuration a storefront needs to render a provider's payment form for the cart.
     *
     * @param string $cartId Masked cart ID.
     * @param string $methodCode
     * @return \UpturnStudio\Payments\Api\Data\CheckoutConfigInterface
     * @throws \Magento\Framework\Exception\NoSuchEntityException
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function get(string $cartId, string $methodCode): \UpturnStudio\Payments\Api\Data\CheckoutConfigInterface;
}
