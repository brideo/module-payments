<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Gateway\Response;

use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Payment\Gateway\Response\HandlerInterface;
use Magento\Sales\Model\Order\Payment;
use UpturnStudio\Payments\Api\Data\PaymentStateInterface;

/**
 * Records the cancellation of a held PaymentIntent and closes the authorisation.
 */
class VoidHandler implements HandlerInterface
{
    /**
     * @inheritdoc
     */
    public function handle(array $handlingSubject, array $response)
    {
        $payment = SubjectReader::readPayment($handlingSubject)->getPayment();
        if (!$payment instanceof Payment) {
            return;
        }
        $payment->setTransactionId($response['id'] . '-void');
        $payment->setIsTransactionClosed(true);
        $payment->setShouldCloseParentTransaction(true);
        $payment->setAdditionalInformation(PaymentStateInterface::INFO_STATUS, PaymentStateInterface::STATUS_CANCELED);
    }
}
