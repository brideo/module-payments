<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Afterpay\Gateway\Response;

use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Payment\Gateway\Response\HandlerInterface;
use Magento\Sales\Model\Order\Creditmemo;
use Magento\Sales\Model\Order\Payment;

/**
 * Records an Afterpay refund as the credit memo's transaction, closing the capture once nothing is left to refund.
 *
 * Whether the invoice is fully refunded is worked out from the credit memos, not Invoice::canRefund(): the admin
 * adds this credit memo to the invoice's refunded total before the refund runs, the REST API only after it.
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
        $payment->setTransactionId((string) $response['refundId']);
        $payment->setIsTransactionClosed(true);
        $creditmemo = $payment->getCreditmemo();
        $payment->setShouldCloseParentTransaction($creditmemo !== null && $this->refundsWholeInvoice($creditmemo));
    }

    /**
     * Whether this credit memo and the invoice's earlier, saved credit memos together refund all of the invoice.
     *
     * @param Creditmemo $creditmemo
     * @return bool
     */
    private function refundsWholeInvoice(Creditmemo $creditmemo): bool
    {
        $invoice = $creditmemo->getInvoice();
        if (!$invoice) {
            return false;
        }
        $refunded = (float) $creditmemo->getBaseGrandTotal();
        $order = $creditmemo->getOrder();
        $earlierCreditmemos = $order ? $order->getCreditmemosCollection() : false;
        foreach ($earlierCreditmemos ?: [] as $earlier) {
            if ($earlier->getId()
                && $earlier->getId() !== $creditmemo->getId()
                && (int) $earlier->getInvoiceId() === (int) $invoice->getId()
            ) {
                $refunded += (float) $earlier->getBaseGrandTotal();
            }
        }

        return $refunded >= (float) $invoice->getBaseGrandTotal() - 0.0001;
    }
}
