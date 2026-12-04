<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Gateway\ErrorMapper;

use Magento\Payment\Gateway\ErrorMapper\ErrorMessageMapperInterface;

/**
 * Customer-facing messages for Stripe error and decline codes. Codes that would help a fraudster (stolen card,
 * fraudulent, pickup card) get the same message as a generic decline, as Stripe recommends.
 *
 * @see https://docs.stripe.com/declines/codes
 */
class DeclineMessageMapper implements ErrorMessageMapperInterface
{
    /**
     * @inheritdoc
     */
    public function getMessage(string $code)
    {
        return match ($code) {
            'card_declined',
            'generic_decline',
            'do_not_honor',
            'transaction_not_allowed',
            'not_permitted',
            'fraudulent',
            'lost_card',
            'stolen_card',
            'pickup_card',
            'restricted_card',
            'security_violation',
            'merchant_blacklist',
            'unexpected_status' => __('Your card was declined. Please use a different payment method.'),
            'insufficient_funds' => __('Your card has insufficient funds. Please use a different payment method.'),
            'card_velocity_exceeded',
            'withdrawal_count_limit_exceeded' => __(
                'Your card has reached its limit. Please use a different payment method.'
            ),
            'expired_card' => __('Your card has expired. Please use a different card.'),
            'incorrect_cvc',
            'invalid_cvc' => __('Your card\'s security code is incorrect.'),
            'incorrect_number',
            'invalid_number' => __('Your card number is incorrect.'),
            'invalid_expiry_month',
            'invalid_expiry_year' => __('Your card\'s expiry date is incorrect.'),
            'incorrect_zip' => __('Your card\'s postal code is incorrect.'),
            'processing_error',
            'try_again_later' => __('An error occurred while processing your card. Please try again.'),
            'authentication_required' => __(
                'Your bank asked to verify this payment. Please try again and complete the verification.'
            ),
            'payment_intent_authentication_failure' => __(
                'We could not verify your payment. Please try again or use a different payment method.'
            ),
            'currency_not_supported' => __(
                'Your card does not support this currency. Please use a different payment method.'
            ),
            'amount_too_small' => __('The order total is below the minimum this payment method accepts.'),
            'amount_too_large' => __('The order total is above the maximum this payment method accepts.'),
            'resource_missing' => __('Your payment details have expired. Please enter them again.'),
            'payment_intent_unexpected_state' => __(
                'This payment was already processed. Please refresh and check your order.'
            ),
            default => null,
        };
    }
}
