<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Model\Data;

use Magento\Framework\Api\AbstractExtensibleObject;
use UpturnStudio\Payments\Api\Data\KeyValueExtensionInterface;
use UpturnStudio\Payments\Api\Data\KeyValueInterface;

/**
 * A provider-specific setting passed to the storefront.
 */
class KeyValue extends AbstractExtensibleObject implements KeyValueInterface
{
    /**
     * @inheritdoc
     */
    public function getKey(): string
    {
        return (string) $this->_get(self::KEY);
    }

    /**
     * @inheritdoc
     */
    public function setKey(string $key): static
    {
        return $this->setData(self::KEY, $key);
    }

    /**
     * @inheritdoc
     */
    public function getValue(): string
    {
        return (string) $this->_get(self::VALUE);
    }

    /**
     * @inheritdoc
     */
    public function setValue(string $value): static
    {
        return $this->setData(self::VALUE, $value);
    }

    /**
     * @inheritdoc
     */
    public function getExtensionAttributes(): ?KeyValueExtensionInterface
    {
        return $this->_getExtensionAttributes();
    }

    /**
     * @inheritdoc
     */
    public function setExtensionAttributes(KeyValueExtensionInterface $extensionAttributes): static
    {
        return $this->_setExtensionAttributes($extensionAttributes);
    }
}
