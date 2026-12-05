<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;

/**
 * Storefront pages that can show Express Checkout (wallet) buttons.
 */
class ExpressCheckoutLocation implements OptionSourceInterface
{
    public const PRODUCT = 'product';
    public const CART = 'cart';
    public const MINICART = 'minicart';

    /**
     * @inheritdoc
     */
    public function toOptionArray(): array
    {
        return [
            ['value' => self::PRODUCT, 'label' => __('Product Page')],
            ['value' => self::CART, 'label' => __('Shopping Cart')],
            ['value' => self::MINICART, 'label' => __('Mini Cart')],
        ];
    }
}
