<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Gateway\Command;

use Magento\Framework\Exception\LocalizedException;
use Magento\Payment\Gateway\CommandInterface;
use Magento\Payment\Gateway\Helper\SubjectReader;
use UpturnStudio\Payments\Api\Data\PaymentStateInterface;

/**
 * deny_payment (the admin "Deny Payment" button and the abandonment cron): cancels the PaymentIntent so the
 * customer can no longer complete it, then Magento cancels the order. A captured payment must be refunded.
 */
class DenyPaymentCommand implements CommandInterface
{
    /**
     * @param PaymentIntentReader $reader
     */
    public function __construct(
        private readonly PaymentIntentReader $reader
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute(array $commandSubject)
    {
        $paymentDO = SubjectReader::readPayment($commandSubject);
        $paymentIntent = $this->reader->retrieve($paymentDO);
        if (($paymentIntent['status'] ?? '') === 'succeeded') {
            throw new LocalizedException(
                __('Stripe has already captured this payment. Invoice the order and refund it instead.')
            );
        }
        if (!$this->reader->cancel($paymentDO, $paymentIntent)) {
            throw new LocalizedException(
                __('Stripe could not cancel this payment. Please check it in the Stripe Dashboard.')
            );
        }
        $paymentDO->getPayment()->setAdditionalInformation(
            PaymentStateInterface::INFO_STATUS,
            PaymentStateInterface::STATUS_CANCELED
        );

        return null;
    }
}
