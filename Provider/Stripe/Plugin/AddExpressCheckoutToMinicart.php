<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Plugin;

use Magento\Checkout\Block\Cart\Sidebar;
use UpturnStudio\Payments\Model\Source\ExpressCheckoutLocation;
use UpturnStudio\Payments\Provider\Stripe\ViewModel\ExpressCheckout;

/**
 * Express Checkout settings for the minicart, in window.checkout.upturnExpressCheckout.
 *
 * The minicart renders on every page, which is full-page cached, so these settings hold nothing about the shopper:
 * the buttons read the cart from upturnpayments/express/cart. Core extends the minicart config the same way
 * (Magento\Customer\Model\Cart\ConfigPlugin).
 */
class AddExpressCheckoutToMinicart
{
    public const CONFIG_KEY = 'upturnExpressCheckout';

    /**
     * @param ExpressCheckout $expressCheckout
     */
    public function __construct(
        private readonly ExpressCheckout $expressCheckout
    ) {
    }

    /**
     * Add the buttons' settings when the minicart location is switched on.
     *
     * @param Sidebar $subject
     * @param mixed[] $result
     * @return mixed[]
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterGetConfig(Sidebar $subject, array $result): array
    {
        if (!$this->expressCheckout->isEnabled(ExpressCheckoutLocation::MINICART)) {
            return $result;
        }
        $result[self::CONFIG_KEY] = $this->expressCheckout->getJsConfig(ExpressCheckoutLocation::MINICART);

        return $result;
    }
}
