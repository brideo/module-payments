<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Block;

use Magento\Framework\Phrase;
use Magento\Payment\Block\ConfigurableInfo;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Helper\PaymentInfo;

/**
 * Payment information of Stripe orders in the admin, customer account and emails. Which fields show, and which
 * are admin-only, is set by paymentInfoKeys and privateInfoKeys in config.xml.
 */
class Info extends ConfigurableInfo
{
    /**
     * @inheritdoc
     */
    protected function getLabel($field)
    {
        return match ($field) {
            PaymentInfo::PAYMENT_METHOD_TYPE => __('Payment Method'),
            PaymentInfo::CARD_BRAND => __('Card Brand'),
            PaymentInfo::CARD_LAST4 => __('Card Number'),
            PaymentInfo::RISK_LEVEL => __('Stripe Radar Risk'),
            PaymentInfo::PAYMENT_INTENT => __('Stripe Payment'),
            default => new Phrase((string) $field),
        };
    }

    /**
     * @inheritdoc
     */
    protected function getValueView($field, $value)
    {
        return match ($field) {
            PaymentInfo::CARD_LAST4 => 'xxxx-' . $value,
            PaymentInfo::PAYMENT_METHOD_TYPE,
            PaymentInfo::CARD_BRAND => ucwords(str_replace('_', ' ', (string) $value)),
            default => parent::getValueView($field, $value),
        };
    }
}
