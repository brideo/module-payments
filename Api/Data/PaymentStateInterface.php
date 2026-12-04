<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Api\Data;

use Magento\Framework\Api\ExtensibleDataInterface;

/**
 * Where an order's payment stands, and what the customer must still do.
 *
 * @api
 */
interface PaymentStateInterface extends ExtensibleDataInterface
{
    /** The money was taken. */
    public const STATUS_SUCCEEDED = 'succeeded';
    /** The money is held and is taken when the order is invoiced. */
    public const STATUS_AUTHORIZED = 'authorized';
    /** The customer must authenticate (3-D Secure) or visit a redirect before the payment completes. */
    public const STATUS_REQUIRES_ACTION = 'requires_action';
    /** The provider or bank is still deciding; settled later by webhook. */
    public const STATUS_PROCESSING = 'processing';
    /** The payment failed; the order is cancelled. */
    public const STATUS_FAILED = 'failed';
    /** The payment was cancelled; the order is cancelled. */
    public const STATUS_CANCELED = 'canceled';

    /** Order payment additional information key holding the last known status above. */
    public const INFO_STATUS = 'upturn_payments_status';

    public const ORDER_ID = 'order_id';
    public const ORDER_NUMBER = 'order_number';
    public const PROVIDER_CODE = 'provider_code';
    public const METHOD_CODE = 'method_code';
    public const STATUS = 'status';
    public const ORDER_STATE = 'order_state';
    public const CLIENT_SECRET = 'client_secret';
    public const REDIRECT_URL = 'redirect_url';
    public const MESSAGE = 'message';
    public const CART_RESTORED = 'cart_restored';

    /**
     * Order ID.
     *
     * @return int
     */
    public function getOrderId(): int;

    /**
     * Set the order ID.
     *
     * @param int $orderId
     * @return $this
     */
    public function setOrderId(int $orderId): static;

    /**
     * Order increment ID shown to the customer.
     *
     * @return string
     */
    public function getOrderNumber(): string;

    /**
     * Set the order number.
     *
     * @param string $orderNumber
     * @return $this
     */
    public function setOrderNumber(string $orderNumber): static;

    /**
     * Provider code, e.g. "stripe".
     *
     * @return string
     */
    public function getProviderCode(): string;

    /**
     * Set the provider code.
     *
     * @param string $providerCode
     * @return $this
     */
    public function setProviderCode(string $providerCode): static;

    /**
     * Payment method code of the order.
     *
     * @return string
     */
    public function getMethodCode(): string;

    /**
     * Set the payment method code.
     *
     * @param string $methodCode
     * @return $this
     */
    public function setMethodCode(string $methodCode): static;

    /**
     * Payment status: succeeded, authorized, requires_action, processing, failed or canceled.
     *
     * @return string
     */
    public function getStatus(): string;

    /**
     * Set the payment status.
     *
     * @param string $status
     * @return $this
     */
    public function setStatus(string $status): static;

    /**
     * Magento order state, e.g. processing, payment_review or canceled.
     *
     * @return string
     */
    public function getOrderState(): string;

    /**
     * Set the order state.
     *
     * @param string $orderState
     * @return $this
     */
    public function setOrderState(string $orderState): static;

    /**
     * Secret the provider's client library needs to complete the customer action; only set for requires_action.
     *
     * @return string|null
     */
    public function getClientSecret(): ?string;

    /**
     * Set the client secret.
     *
     * @param string|null $clientSecret
     * @return $this
     */
    public function setClientSecret(?string $clientSecret): static;

    /**
     * URL to send the customer to when the action is a redirect.
     *
     * @return string|null
     */
    public function getRedirectUrl(): ?string;

    /**
     * Set the redirect URL.
     *
     * @param string|null $redirectUrl
     * @return $this
     */
    public function setRedirectUrl(?string $redirectUrl): static;

    /**
     * Message for the customer, e.g. why the payment failed.
     *
     * @return string|null
     */
    public function getMessage(): ?string;

    /**
     * Set the message.
     *
     * @param string|null $message
     * @return $this
     */
    public function setMessage(?string $message): static;

    /**
     * Whether the cart was reactivated so the customer can try to pay again.
     *
     * @return bool
     */
    public function getCartRestored(): bool;

    /**
     * Set whether the cart was reactivated.
     *
     * @param bool $cartRestored
     * @return $this
     */
    public function setCartRestored(bool $cartRestored): static;

    /**
     * Extension attributes.
     *
     * @return \UpturnStudio\Payments\Api\Data\PaymentStateExtensionInterface|null
     */
    public function getExtensionAttributes(): ?PaymentStateExtensionInterface;

    /**
     * Set extension attributes.
     *
     * @param \UpturnStudio\Payments\Api\Data\PaymentStateExtensionInterface $extensionAttributes
     * @return $this
     */
    public function setExtensionAttributes(PaymentStateExtensionInterface $extensionAttributes): static;
}
