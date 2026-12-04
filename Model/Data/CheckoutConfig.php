<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Model\Data;

use Magento\Framework\Api\AbstractExtensibleObject;
use UpturnStudio\Payments\Api\Data\CheckoutConfigExtensionInterface;
use UpturnStudio\Payments\Api\Data\CheckoutConfigInterface;

/**
 * What a storefront needs to render a provider's payment form for a cart.
 */
class CheckoutConfig extends AbstractExtensibleObject implements CheckoutConfigInterface
{
    /**
     * @inheritdoc
     */
    public function getProviderCode(): string
    {
        return (string) $this->_get(self::PROVIDER_CODE);
    }

    /**
     * @inheritdoc
     */
    public function setProviderCode(string $providerCode): static
    {
        return $this->setData(self::PROVIDER_CODE, $providerCode);
    }

    /**
     * @inheritdoc
     */
    public function getMethodCode(): string
    {
        return (string) $this->_get(self::METHOD_CODE);
    }

    /**
     * @inheritdoc
     */
    public function setMethodCode(string $methodCode): static
    {
        return $this->setData(self::METHOD_CODE, $methodCode);
    }

    /**
     * @inheritdoc
     */
    public function getPublicKey(): string
    {
        return (string) $this->_get(self::PUBLIC_KEY);
    }

    /**
     * @inheritdoc
     */
    public function setPublicKey(string $publicKey): static
    {
        return $this->setData(self::PUBLIC_KEY, $publicKey);
    }

    /**
     * @inheritdoc
     */
    public function getAmount(): float
    {
        return (float) $this->_get(self::AMOUNT);
    }

    /**
     * @inheritdoc
     */
    public function setAmount(float $amount): static
    {
        return $this->setData(self::AMOUNT, $amount);
    }

    /**
     * @inheritdoc
     */
    public function getAmountMinor(): int
    {
        return (int) $this->_get(self::AMOUNT_MINOR);
    }

    /**
     * @inheritdoc
     */
    public function setAmountMinor(int $amountMinor): static
    {
        return $this->setData(self::AMOUNT_MINOR, $amountMinor);
    }

    /**
     * @inheritdoc
     */
    public function getCurrency(): string
    {
        return (string) $this->_get(self::CURRENCY);
    }

    /**
     * @inheritdoc
     */
    public function setCurrency(string $currency): static
    {
        return $this->setData(self::CURRENCY, $currency);
    }

    /**
     * @inheritdoc
     */
    public function getParams(): array
    {
        return (array) ($this->_get(self::PARAMS) ?? []);
    }

    /**
     * @inheritdoc
     */
    public function setParams(array $params): static
    {
        return $this->setData(self::PARAMS, $params);
    }

    /**
     * @inheritdoc
     */
    public function getExtensionAttributes(): ?CheckoutConfigExtensionInterface
    {
        return $this->_getExtensionAttributes();
    }

    /**
     * @inheritdoc
     */
    public function setExtensionAttributes(CheckoutConfigExtensionInterface $extensionAttributes): static
    {
        return $this->_setExtensionAttributes($extensionAttributes);
    }
}
