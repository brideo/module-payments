<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Gateway\Response;

use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Payment\Gateway\Response\HandlerInterface;
use Magento\Sales\Model\Order\Payment;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Helper\PaymentInfo;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Helper\PaymentIntentRecorder;

/**
 * Records a confirmed PaymentIntent as the order's transaction. When the customer must still authenticate, or
 * the bank is still processing, the transaction is marked pending: Magento puts the order in payment review
 * and the synchroniser settles it later.
 */
class PaymentIntentHandler implements HandlerInterface
{
    /**
     * @param PaymentIntentRecorder $recorder
     */
    public function __construct(
        private readonly PaymentIntentRecorder $recorder
    ) {
    }

    /**
     * @inheritdoc
     */
    public function handle(array $handlingSubject, array $response)
    {
        $payment = SubjectReader::readPayment($handlingSubject)->getPayment();
        if (!$payment instanceof Payment) {
            return;
        }
        $this->recorder->record($payment, $response);
        $payment->setTransactionId((string) $response['id']);
        $payment->setIsTransactionClosed(false);
        $payment->setShouldCloseParentTransaction(false);
        if (!in_array($response['status'] ?? '', PaymentInfo::APPROVED_STATUSES, true)) {
            $payment->setIsTransactionPending(true);
        }
    }
}
