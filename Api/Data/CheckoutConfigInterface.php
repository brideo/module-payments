<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Api\Data;

use Magento\Framework\Api\ExtensibleDataInterface;

/**
 * What a storefront needs to render a provider's payment form for a cart.
 *
 * @api
 */
interface CheckoutConfigInterface extends ExtensibleDataInterface
{
    public const PROVIDER_CODE = 'provider_code';
    public const METHOD_CODE = 'method_code';
    public const PUBLIC_KEY = 'public_key';
    public const AMOUNT = 'amount';
    public const AMOUNT_MINOR = 'amount_minor';
    public const CURRENCY = 'currency';
    public const PARAMS = 'params';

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
     * Magento payment method code to send with setPaymentMethodOnCart.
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
     * Key the storefront may use with the provider's client library (e.g. a Stripe publishable key).
     *
     * @return string
     */
    public function getPublicKey(): string;

    /**
     * Set the public key.
     *
     * @param string $publicKey
     * @return $this
     */
    public function setPublicKey(string $publicKey): static;

    /**
     * Amount that will be charged, in major units of the currency.
     *
     * @return float
     */
    public function getAmount(): float;

    /**
     * Set the amount.
     *
     * @param float $amount
     * @return $this
     */
    public function setAmount(float $amount): static;

    /**
     * Amount that will be charged, in the currency's smallest unit as the provider counts it.
     *
     * @return int
     */
    public function getAmountMinor(): int;

    /**
     * Set the amount in minor units.
     *
     * @param int $amountMinor
     * @return $this
     */
    public function setAmountMinor(int $amountMinor): static;

    /**
     * Lower-case ISO currency code that will be charged.
     *
     * @return string
     */
    public function getCurrency(): string;

    /**
     * Set the currency.
     *
     * @param string $currency
     * @return $this
     */
    public function setCurrency(string $currency): static;

    /**
     * Provider-specific settings.
     *
     * @return \UpturnStudio\Payments\Api\Data\KeyValueInterface[]
     */
    public function getParams(): array;

    /**
     * Set provider-specific settings.
     *
     * @param \UpturnStudio\Payments\Api\Data\KeyValueInterface[] $params
     * @return $this
     */
    public function setParams(array $params): static;

    /**
     * Extension attributes.
     *
     * @return \UpturnStudio\Payments\Api\Data\CheckoutConfigExtensionInterface|null
     */
    public function getExtensionAttributes(): ?CheckoutConfigExtensionInterface;

    /**
     * Set extension attributes.
     *
     * @param \UpturnStudio\Payments\Api\Data\CheckoutConfigExtensionInterface $extensionAttributes
     * @return $this
     */
    public function setExtensionAttributes(CheckoutConfigExtensionInterface $extensionAttributes): static;
}
