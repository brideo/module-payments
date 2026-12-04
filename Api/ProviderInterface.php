<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Api;

use Magento\Quote\Api\Data\CartInterface;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\OrderPaymentInterface;
use UpturnStudio\Payments\Api\Data\CheckoutConfigInterface;
use UpturnStudio\Payments\Api\Data\PaymentStateInterface;

/**
 * A payment provider plugged into the module (service provider interface).
 *
 * Money moves through the provider's Magento payment method facades and gateway commands; this interface only
 * covers what the headless checkout, payment review and webhook layers need on top. Register implementations in
 * di.xml on UpturnStudio\Payments\Model\ProviderPool.
 *
 * @api
 */
interface ProviderInterface
{
    /**
     * Short provider code used in URLs and logs, e.g. "stripe".
     *
     * @return string
     */
    public function getCode(): string;

    /**
     * Payment method codes the provider owns: its own method first, then any vault method.
     *
     * @return string[]
     */
    public function getMethodCodes(): array;

    /**
     * Whether the provider is enabled and configured for a store.
     *
     * @param int $storeId
     * @return bool
     */
    public function isActive(int $storeId): bool;

    /**
     * What a headless storefront needs to render the provider's payment form for a cart.
     *
     * @param CartInterface $quote
     * @param string $methodCode
     * @return CheckoutConfigInterface
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function getCheckoutConfig(CartInterface $quote, string $methodCode): CheckoutConfigInterface;

    /**
     * Live state of an order's payment that is waiting in payment review: what the customer must still do.
     *
     * @param OrderInterface $order
     * @return PaymentStateInterface
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function getPaymentState(OrderInterface $order): PaymentStateInterface;

    /**
     * Release money taken for an order that failed to save after the provider approved it.
     *
     * Called from the quote submit failure event; must never throw for a provider outcome.
     *
     * @param OrderPaymentInterface $payment
     * @param int $storeId
     * @return void
     */
    public function releaseOrphanedPayment(OrderPaymentInterface $payment, int $storeId): void;

    /**
     * The provider's webhook handler, or null when it receives none.
     *
     * @return WebhookHandlerInterface|null
     */
    public function getWebhookHandler(): ?WebhookHandlerInterface;
}
