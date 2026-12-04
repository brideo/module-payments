<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Gateway\Helper;

use Magento\Framework\Exception\LocalizedException;
use Magento\Payment\Model\InfoInterface;
use Magento\Sales\Api\Data\OrderPaymentInterface;
use UpturnStudio\Payments\Api\Data\PaymentStateInterface;

/**
 * Payment additional information keys of the Stripe method, and the PaymentIntent status mapping.
 */
class PaymentInfo
{
    public const CONFIRMATION_TOKEN = 'confirmation_token';
    public const RETURN_URL = 'return_url';
    public const PAYMENT_INTENT = 'stripe_payment_intent';
    public const PAYMENT_METHOD_TYPE = 'stripe_payment_method_type';
    public const CARD_BRAND = 'stripe_card_brand';
    public const CARD_LAST4 = 'stripe_card_last4';
    public const RISK_LEVEL = 'stripe_risk_level';
    /** Set by UpturnStudio_Subscriptions on renewals; charges the saved card off-session. */
    public const MERCHANT_INITIATED = 'upturn_subscription_merchant_initiated';

    /** PaymentIntent statuses at which the money is taken or held. */
    public const APPROVED_STATUSES = ['succeeded', 'requires_capture'];

    private const STATUS_MAP = [
        'succeeded' => PaymentStateInterface::STATUS_SUCCEEDED,
        'requires_capture' => PaymentStateInterface::STATUS_AUTHORIZED,
        'requires_action' => PaymentStateInterface::STATUS_REQUIRES_ACTION,
        'requires_confirmation' => PaymentStateInterface::STATUS_REQUIRES_ACTION,
        'processing' => PaymentStateInterface::STATUS_PROCESSING,
        'requires_payment_method' => PaymentStateInterface::STATUS_FAILED,
        'canceled' => PaymentStateInterface::STATUS_CANCELED,
    ];

    /**
     * PaymentIntent ID of a payment.
     *
     * @param InfoInterface|OrderPaymentInterface $payment
     * @return string
     * @throws LocalizedException
     */
    public static function getPaymentIntentId(InfoInterface|OrderPaymentInterface $payment): string
    {
        $id = (string) $payment->getAdditionalInformation(self::PAYMENT_INTENT);
        if ($id === '') {
            $id = (string) preg_replace('/-(capture|void|cancel)$/', '', (string) $payment->getLastTransId());
        }
        if (!str_starts_with($id, 'pi_')) {
            throw new LocalizedException(__('The Stripe payment of this order could not be found.'));
        }

        return $id;
    }

    /**
     * Module payment status of a PaymentIntent status.
     *
     * @param string $stripeStatus
     * @return string
     */
    public static function toPaymentStatus(string $stripeStatus): string
    {
        return self::STATUS_MAP[$stripeStatus] ?? PaymentStateInterface::STATUS_PROCESSING;
    }
}
