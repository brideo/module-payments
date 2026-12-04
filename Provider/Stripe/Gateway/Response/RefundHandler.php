<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Gateway\Response;

use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Payment\Gateway\Response\HandlerInterface;
use Magento\Sales\Model\Order\Payment;

/**
 * Records a Stripe refund as the credit memo's transaction, closing the capture once nothing is left to refund.
 */
class RefundHandler implements HandlerInterface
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
        $payment->setTransactionId((string) $response['id']);
        $payment->setIsTransactionClosed(true);
        $invoice = $payment->getCreditmemo()?->getInvoice();
        $payment->setShouldCloseParentTransaction($invoice !== null && !$invoice->canRefund());
    }
}
