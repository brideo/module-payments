<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Api\Data;

use Magento\Framework\Api\ExtensibleDataInterface;

/**
 * A provider-specific setting passed to the storefront.
 *
 * @api
 */
interface KeyValueInterface extends ExtensibleDataInterface
{
    public const KEY = 'key';
    public const VALUE = 'value';

    /**
     * Setting name.
     *
     * @return string
     */
    public function getKey(): string;

    /**
     * Set the setting name.
     *
     * @param string $key
     * @return $this
     */
    public function setKey(string $key): static;

    /**
     * Setting value.
     *
     * @return string
     */
    public function getValue(): string;

    /**
     * Set the setting value.
     *
     * @param string $value
     * @return $this
     */
    public function setValue(string $value): static;

    /**
     * Extension attributes.
     *
     * @return \UpturnStudio\Payments\Api\Data\KeyValueExtensionInterface|null
     */
    public function getExtensionAttributes(): ?KeyValueExtensionInterface;

    /**
     * Set extension attributes.
     *
     * @param \UpturnStudio\Payments\Api\Data\KeyValueExtensionInterface $extensionAttributes
     * @return $this
     */
    public function setExtensionAttributes(KeyValueExtensionInterface $extensionAttributes): static;
}
