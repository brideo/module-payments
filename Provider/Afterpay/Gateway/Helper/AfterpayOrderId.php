<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Afterpay\Gateway\Helper;

use Magento\Framework\Exception\LocalizedException;
use Magento\Payment\Model\InfoInterface;
use Magento\Sales\Model\Order\Payment;

/**
 * Finds the Afterpay order ID (the Payment `id`) of an order payment.
 */
class AfterpayOrderId
{
    /**
     * Afterpay order ID: the stored one, else the parent or last transaction ID without Magento's suffixes.
     *
     * @param InfoInterface $payment
     * @return string
     * @throws LocalizedException When the payment has no Afterpay order.
     */
    public static function fromPayment(InfoInterface $payment): string
    {
        $candidates = [(string) $payment->getAdditionalInformation(PaymentInfo::ORDER_ID)];
        if ($payment instanceof Payment) {
            $candidates[] = (string) $payment->getParentTransactionId();
            $candidates[] = (string) $payment->getLastTransId();
        }
        foreach ($candidates as $candidate) {
            $id = (string) preg_replace('/-(capture|void|cancel|refund|auth)(-.*)?$/', '', $candidate);
            if ($id !== '' && preg_match('/^[A-Za-z0-9]{1,64}$/', $id)) {
                return $id;
            }
        }

        throw new LocalizedException(__('The Afterpay payment of this order could not be found.'));
    }
}
