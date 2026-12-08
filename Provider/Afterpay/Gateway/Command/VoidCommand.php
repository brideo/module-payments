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
 * void and cancel: voids the uncaptured remainder of an Afterpay authorisation.
 *
 * The payment is read first. When nothing is left to void because the authorisation expired, or the payment was
 * already voided or reversed (in the Afterpay portal, by a webhook or by Deny Payment), its state is recorded and
 * the authorisation closed without calling Afterpay, so the admin can still cancel the order. Otherwise the
 * gateway void command runs.
 */
class VoidCommand implements CommandInterface
{
    /** Payment states in which nothing is left to void. */
    private const RELEASED_STATES = [
        PaymentInfo::STATE_EXPIRED,
        PaymentInfo::STATE_VOIDED,
        PaymentInfo::STATE_REVERSED,
    ];

    /**
     * @param CommandInterface $voidCommand Gateway command for POST v2/payments/{id}/void.
     * @param PaymentReader $reader
     * @param PaymentRecorder $recorder
     */
    public function __construct(
        private readonly CommandInterface $voidCommand,
        private readonly PaymentReader $reader,
        private readonly PaymentRecorder $recorder
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute(array $commandSubject)
    {
        $paymentDO = SubjectReader::readPayment($commandSubject);
        $payment = $paymentDO->getPayment();
        if (!$payment instanceof Payment) {
            return $this->voidCommand->execute($commandSubject);
        }
        $afterpayOrderId = AfterpayOrderId::fromPayment($payment);
        $afterpayPayment = $this->reader->retrieve($afterpayOrderId, (int) $paymentDO->getOrder()->getStoreId());
        $state = (string) ($afterpayPayment['paymentState'] ?? '');
        if (!in_array($state, self::RELEASED_STATES, true)) {
            return $this->voidCommand->execute($commandSubject);
        }

        $this->recorder->record($payment, $afterpayPayment);
        $payment->setTransactionId($afterpayOrderId . '-void');
        $payment->setIsTransactionClosed(true);
        $payment->setShouldCloseParentTransaction(true);

        return null;
    }
}
