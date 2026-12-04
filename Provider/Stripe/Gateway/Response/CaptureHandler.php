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
 * Records the capture of a held PaymentIntent as a capture transaction under the authorisation.
 */
class CaptureHandler implements HandlerInterface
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
        $payment->setTransactionId($response['id'] . '-capture');
        $payment->setParentTransactionId((string) $response['id']);
        $payment->setIsTransactionClosed(false);
        $payment->setShouldCloseParentTransaction(true);
        $payment->setAdditionalInformation(PaymentStateInterface::INFO_STATUS, PaymentStateInterface::STATUS_SUCCEEDED);
    }
}
