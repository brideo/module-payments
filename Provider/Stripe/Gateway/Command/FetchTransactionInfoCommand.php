<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Gateway\Command;

use Magento\Payment\Gateway\CommandInterface;
use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Sales\Model\Order\Payment;
use UpturnStudio\Payments\Api\Data\PaymentStateInterface;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Helper\PaymentInfo;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Helper\PaymentIntentRecorder;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Response\VaultDetailsHandler;

/**
 * fetch_transaction_information: reads the PaymentIntent of an order in payment review and tells
 * Payment::update() whether it is approved (taken or held for the order's exact total) or denied (failed
 * authentication or cancelled). A failed PaymentIntent is cancelled first so it can never be paid afterwards.
 */
class FetchTransactionInfoCommand implements CommandInterface
{
    /**
     * @param PaymentIntentReader $reader
     * @param PaymentIntentRecorder $recorder
     * @param VaultDetailsHandler $vaultDetailsHandler
     */
    public function __construct(
        private readonly PaymentIntentReader $reader,
        private readonly PaymentIntentRecorder $recorder,
        private readonly VaultDetailsHandler $vaultDetailsHandler
    ) {
    }

    /**
     * Settle a payment in review from the PaymentIntent's current status.
     *
     * Returns an array, not a ResultInterface: Order\Payment::update() ignores the result and the admin "Fetch"
     * button stores it as the transaction's raw details.
     *
     * @param array<string,mixed> $commandSubject
     * @return array<string, mixed>
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function execute(array $commandSubject)
    {
        $paymentDO = SubjectReader::readPayment($commandSubject);
        $payment = $paymentDO->getPayment();
        if (!$payment instanceof Payment) {
            return [];
        }
        $paymentIntent = $this->reader->retrieve($paymentDO);
        $status = (string) ($paymentIntent['status'] ?? '');
        $this->recorder->record($payment, $paymentIntent);

        if (in_array($status, PaymentInfo::APPROVED_STATUSES, true)) {
            if ($this->reader->matchesOrder($paymentDO, $paymentIntent)) {
                $payment->setIsTransactionApproved(true);
                $this->vaultDetailsHandler->handle($commandSubject, $paymentIntent);
            } else {
                $payment->setIsFraudDetected(true);
            }
        } elseif ($status === 'requires_payment_method' && $this->reader->cancel($paymentDO, $paymentIntent)) {
            $payment->setIsTransactionDenied(true);
            $payment->setAdditionalInformation(
                PaymentStateInterface::INFO_STATUS,
                PaymentStateInterface::STATUS_FAILED
            );
        } elseif ($status === 'canceled') {
            $payment->setIsTransactionDenied(true);
        }

        return ['status' => $status];
    }
}
