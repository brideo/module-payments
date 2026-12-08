<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Afterpay\Gateway\Command;

use Magento\Payment\Gateway\CommandInterface;
use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Sales\Model\Order\Payment;
use UpturnStudio\Payments\Provider\Afterpay\Gateway\Helper\AfterpayOrderId;
use UpturnStudio\Payments\Provider\Afterpay\Gateway\Helper\PaymentInfo;
use UpturnStudio\Payments\Provider\Afterpay\Gateway\Helper\PaymentRecorder;

/**
 * fetch_transaction_information: reads the Afterpay payment of an order in payment review and tells
 * Payment::update() whether it is approved (authorised or captured for the order's exact total), fraud (approved
 * for another amount or currency) or denied (declined, voided, expired or reversed).
 */
class FetchTransactionInfoCommand implements CommandInterface
{
    public const APPROVED_STATES = [
        PaymentInfo::STATE_AUTH_APPROVED,
        PaymentInfo::STATE_CAPTURED,
        PaymentInfo::STATE_PARTIALLY_CAPTURED,
    ];

    public const DENIED_STATES = [
        PaymentInfo::STATE_VOIDED,
        PaymentInfo::STATE_EXPIRED,
        PaymentInfo::STATE_REVERSED,
        PaymentInfo::STATE_AUTH_DECLINED,
    ];

    /**
     * @param PaymentReader $reader
     * @param PaymentRecorder $recorder
     */
    public function __construct(
        private readonly PaymentReader $reader,
        private readonly PaymentRecorder $recorder
    ) {
    }

    /**
     * Settle a payment in review from the Afterpay payment's current status.
     *
     * Returns an array, not the ResultInterface CommandInterface declares: Order\Payment::update() ignores the result,
     * and the admin "Fetch" button stores whatever the command returns as the transaction's raw details, which must be
     * an array.
     *
     * @param array<string,mixed> $commandSubject
     * @return array<string, mixed>
     * @throws \Magento\Framework\Exception\LocalizedException
     */
    public function execute(array $commandSubject) // @phpstan-ignore method.childReturnType (raw details array)
    {
        $paymentDO = SubjectReader::readPayment($commandSubject);
        $payment = $paymentDO->getPayment();
        if (!$payment instanceof Payment) {
            return [];
        }
        $afterpayPayment = $this->reader->retrieve(
            AfterpayOrderId::fromPayment($payment),
            (int) $paymentDO->getOrder()->getStoreId()
        );
        $status = (string) ($afterpayPayment['status'] ?? '');
        $state = (string) ($afterpayPayment['paymentState'] ?? '');
        $this->recorder->record($payment, $afterpayPayment);

        if ($status === PaymentInfo::STATUS_APPROVED && in_array($state, self::APPROVED_STATES, true)) {
            if ($this->reader->matchesOrder($afterpayPayment, $payment->getOrder())) {
                $payment->setIsTransactionApproved(true);
            } else {
                $payment->setIsFraudDetected(true);
            }
        } elseif ($status === PaymentInfo::STATUS_DECLINED || in_array($state, self::DENIED_STATES, true)) {
            $payment->setIsTransactionDenied(true);
        }

        return ['status' => $status, 'paymentState' => $state];
    }
}
