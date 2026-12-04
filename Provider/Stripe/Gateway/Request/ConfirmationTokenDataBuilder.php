<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Gateway\Request;

use Magento\Framework\Exception\LocalizedException;
use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Payment\Gateway\Request\BuilderInterface;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Helper\PaymentInfo;

/**
 * The ConfirmationToken the storefront created with Stripe.js (stripe.createConfirmationToken). It carries the
 * payment details collected by the Payment Element, which never touch Magento.
 */
class ConfirmationTokenDataBuilder implements BuilderInterface
{
    /**
     * @inheritdoc
     */
    public function build(array $buildSubject)
    {
        $payment = SubjectReader::readPayment($buildSubject)->getPayment();
        $token = (string) $payment->getAdditionalInformation(PaymentInfo::CONFIRMATION_TOKEN);
        if ($token === '') {
            throw new LocalizedException(__('Your payment details are missing. Please enter them again.'));
        }

        return ['confirmation_token' => $token];
    }
}
