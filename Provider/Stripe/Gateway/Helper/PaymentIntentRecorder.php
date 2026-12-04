<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Gateway\Helper;

use Magento\Payment\Model\InfoInterface;
use UpturnStudio\Payments\Api\Data\PaymentStateInterface;

/**
 * Copies what Magento shows about a payment from a PaymentIntent (expanded payment_method and latest_charge)
 * onto the order payment: the intent, status, method type, card brand and last four, and Radar's risk level.
 */
class PaymentIntentRecorder
{
    /**
     * Record the PaymentIntent on the payment.
     *
     * @param InfoInterface $payment
     * @param array $paymentIntent
     * @return void
     */
    public function record(InfoInterface $payment, array $paymentIntent): void
    {
        if (!empty($paymentIntent['id'])) {
            $payment->setAdditionalInformation(PaymentInfo::PAYMENT_INTENT, (string) $paymentIntent['id']);
        }
        $payment->setAdditionalInformation(
            PaymentStateInterface::INFO_STATUS,
            PaymentInfo::toPaymentStatus((string) ($paymentIntent['status'] ?? ''))
        );

        $paymentMethod = $paymentIntent['payment_method'] ?? null;
        if (is_array($paymentMethod)) {
            $type = (string) ($paymentMethod['type'] ?? '');
            $payment->setAdditionalInformation(PaymentInfo::PAYMENT_METHOD_TYPE, $type);
            $card = $paymentMethod['card'] ?? null;
            if (is_array($card)) {
                $payment->setAdditionalInformation(PaymentInfo::CARD_BRAND, (string) ($card['brand'] ?? ''));
                $payment->setAdditionalInformation(PaymentInfo::CARD_LAST4, (string) ($card['last4'] ?? ''));
                $payment->setCcLast4((string) ($card['last4'] ?? ''));
                $payment->setCcType(CardBrand::toMagentoCode((string) ($card['brand'] ?? '')));
                $payment->setCcExpMonth((string) ($card['exp_month'] ?? ''));
                $payment->setCcExpYear((string) ($card['exp_year'] ?? ''));
            }
        }

        $riskLevel = $paymentIntent['latest_charge']['outcome']['risk_level'] ?? null;
        if (is_string($riskLevel) && $riskLevel !== '') {
            $payment->setAdditionalInformation(PaymentInfo::RISK_LEVEL, $riskLevel);
        }
    }
}
