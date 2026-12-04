<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Model\Data;

use Magento\Framework\Api\AbstractExtensibleObject;
use UpturnStudio\Payments\Api\Data\PaymentStateExtensionInterface;
use UpturnStudio\Payments\Api\Data\PaymentStateInterface;

/**
 * Where an order's payment stands, and what the customer must still do.
 */
class PaymentState extends AbstractExtensibleObject implements PaymentStateInterface
{
    /**
     * @inheritdoc
     */
    public function getOrderId(): int
    {
        return (int) $this->_get(self::ORDER_ID);
    }

    /**
     * @inheritdoc
     */
    public function setOrderId(int $orderId): static
    {
        return $this->setData(self::ORDER_ID, $orderId);
    }

    /**
     * @inheritdoc
     */
    public function getOrderNumber(): string
    {
        return (string) $this->_get(self::ORDER_NUMBER);
    }

    /**
     * @inheritdoc
     */
    public function setOrderNumber(string $orderNumber): static
    {
        return $this->setData(self::ORDER_NUMBER, $orderNumber);
    }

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
    public function getStatus(): string
    {
        return (string) $this->_get(self::STATUS);
    }

    /**
     * @inheritdoc
     */
    public function setStatus(string $status): static
    {
        return $this->setData(self::STATUS, $status);
    }

    /**
     * @inheritdoc
     */
    public function getOrderState(): string
    {
        return (string) $this->_get(self::ORDER_STATE);
    }

    /**
     * @inheritdoc
     */
    public function setOrderState(string $orderState): static
    {
        return $this->setData(self::ORDER_STATE, $orderState);
    }

    /**
     * @inheritdoc
     */
    public function getClientSecret(): ?string
    {
        $value = $this->_get(self::CLIENT_SECRET);

        return $value === null ? null : (string) $value;
    }

    /**
     * @inheritdoc
     */
    public function setClientSecret(?string $clientSecret): static
    {
        return $this->setData(self::CLIENT_SECRET, $clientSecret);
    }

    /**
     * @inheritdoc
     */
    public function getRedirectUrl(): ?string
    {
        $value = $this->_get(self::REDIRECT_URL);

        return $value === null ? null : (string) $value;
    }

    /**
     * @inheritdoc
     */
    public function setRedirectUrl(?string $redirectUrl): static
    {
        return $this->setData(self::REDIRECT_URL, $redirectUrl);
    }

    /**
     * @inheritdoc
     */
    public function getMessage(): ?string
    {
        $value = $this->_get(self::MESSAGE);

        return $value === null ? null : (string) $value;
    }

    /**
     * @inheritdoc
     */
    public function setMessage(?string $message): static
    {
        return $this->setData(self::MESSAGE, $message);
    }

    /**
     * @inheritdoc
     */
    public function getCartRestored(): bool
    {
        return (bool) $this->_get(self::CART_RESTORED);
    }

    /**
     * @inheritdoc
     */
    public function setCartRestored(bool $cartRestored): static
    {
        return $this->setData(self::CART_RESTORED, $cartRestored);
    }

    /**
     * @inheritdoc
     */
    public function getExtensionAttributes(): ?PaymentStateExtensionInterface
    {
        return $this->_getExtensionAttributes();
    }

    /**
     * @inheritdoc
     */
    public function setExtensionAttributes(PaymentStateExtensionInterface $extensionAttributes): static
    {
        return $this->_setExtensionAttributes($extensionAttributes);
    }
}
