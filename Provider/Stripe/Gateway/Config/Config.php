<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Gateway\Config;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Payment\Gateway\Config\Config as GatewayConfig;
use Magento\Payment\Model\MethodInterface;
use Magento\Store\Model\ScopeInterface;

/**
 * Settings of the Stripe payment method (payment/upturn_stripe/*), with typed accessors.
 */
class Config extends GatewayConfig
{
    public const PROVIDER_CODE = 'stripe';
    public const CODE = 'upturn_stripe';
    public const VAULT_CODE = 'upturn_stripe_vault';

    /** Stripe API version every request is pinned to. */
    public const API_VERSION = '2026-09-30.endive';

    private const XML_PATH_VAULT_ACTIVE = 'payment/upturn_stripe_vault/active';

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
        parent::__construct($scopeConfig, self::CODE);
    }

    /**
     * Whether the method is switched on.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isEnabled(?int $storeId = null): bool
    {
        return (bool) $this->getValue('active', $storeId);
    }

    /**
     * Whether the method is switched on and has both API keys.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isConfigured(?int $storeId = null): bool
    {
        return $this->isEnabled($storeId)
            && $this->getPublishableKey($storeId) !== ''
            && $this->getSecretKey($storeId) !== '';
    }

    /**
     * Publishable key shared with the storefront.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getPublishableKey(?int $storeId = null): string
    {
        return trim((string) $this->getValue('publishable_key', $storeId));
    }

    /**
     * Restricted or secret API key, decrypted.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getSecretKey(?int $storeId = null): string
    {
        return $this->secret('secret_key', $storeId);
    }

    /**
     * Webhook signing secret, decrypted.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getWebhookSecret(?int $storeId = null): string
    {
        return $this->secret('webhook_secret', $storeId);
    }

    /**
     * Whether funds are only held at checkout and captured on invoice.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isAuthorizeOnly(?int $storeId = null): bool
    {
        return $this->getValue('payment_action', $storeId) === MethodInterface::ACTION_AUTHORIZE;
    }

    /**
     * Stripe capture method matching the payment action.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getCaptureMethod(?int $storeId = null): string
    {
        return $this->isAuthorizeOnly($storeId) ? 'manual' : 'automatic';
    }

    /**
     * Whether customers may save cards.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isVaultEnabled(?int $storeId = null): bool
    {
        return $this->scopeConfig->isSetFlag(self::XML_PATH_VAULT_ACTIVE, ScopeInterface::SCOPE_STORE, $storeId);
    }

    /**
     * Whether Express Checkout (wallet) buttons are shown on the given storefront page.
     *
     * @param string $location One of Model\Source\ExpressCheckoutLocation's values
     * @param int|null $storeId
     * @return bool
     */
    public function isExpressCheckoutEnabled(string $location, ?int $storeId = null): bool
    {
        if (!$this->isConfigured($storeId) || !$this->getValue('express_checkout_active', $storeId)) {
            return false;
        }
        $locations = array_map('trim', explode(',', (string) $this->getValue('express_checkout_locations', $storeId)));

        return in_array($location, $locations, true);
    }

    /**
     * Express Checkout button height in pixels (40-55); 0 lets Stripe choose.
     *
     * @param int|null $storeId
     * @return int
     */
    public function getExpressCheckoutButtonHeight(?int $storeId = null): int
    {
        $height = (int) $this->getValue('express_checkout_button_height', $storeId);

        return $height >= 40 && $height <= 55 ? $height : 0;
    }

    /**
     * Whether payment methods that redirect the customer away are offered.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function allowsRedirects(?int $storeId = null): bool
    {
        return (bool) $this->getValue('allow_redirects', $storeId);
    }

    /**
     * Storefront page customers return to after a redirect; empty when not set.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getReturnUrl(?int $storeId = null): string
    {
        return trim((string) $this->getValue('return_url', $storeId));
    }

    /**
     * Suffix for the card statement descriptor; empty when not set.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getStatementDescriptorSuffix(?int $storeId = null): string
    {
        return mb_substr(trim((string) $this->getValue('statement_descriptor_suffix', $storeId)), 0, 22);
    }

    /**
     * Whether request summaries are logged.
     *
     * @param int|null $storeId
     * @return bool
     */
    public function isDebug(?int $storeId = null): bool
    {
        return (bool) $this->getValue('debug', $storeId);
    }

    /**
     * Stable hash identifying the Stripe account and mode, from the publishable key.
     *
     * Customers and saved cards belong to one account; switching keys must not reuse their IDs.
     *
     * @param int|null $storeId
     * @return string
     */
    public function getAccountKey(?int $storeId = null): string
    {
        return substr(hash('sha256', $this->getPublishableKey($storeId)), 0, 32);
    }

    /**
     * Value of an encrypted field.
     *
     * Magento decrypts it on read: config.xml declares the Encrypted backend model for these paths, so
     * MetadataConfigTypeProcessor runs Encrypted::processValue(). Decrypting again here would garble it.
     *
     * @param string $field
     * @param int|null $storeId
     * @return string
     */
    private function secret(string $field, ?int $storeId): string
    {
        return trim((string) $this->getValue($field, $storeId));
    }
}
