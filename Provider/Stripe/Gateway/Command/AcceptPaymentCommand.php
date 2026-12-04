<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Gateway\Command;

use Magento\Framework\Exception\LocalizedException;
use Magento\Payment\Gateway\CommandInterface;
use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Sales\Model\Order\Payment;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Helper\PaymentInfo;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Helper\PaymentIntentRecorder;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Response\VaultDetailsHandler;

/**
 * accept_payment (the admin "Accept Payment" button on an order in review): allowed only once Stripe has taken
 * or holds the order's exact total, so an admin cannot release goods for a payment that never completed.
 */
class AcceptPaymentCommand implements CommandInterface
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
     * @inheritdoc
     */
    public function execute(array $commandSubject)
    {
        $paymentDO = SubjectReader::readPayment($commandSubject);
        $paymentIntent = $this->reader->retrieve($paymentDO);
        $status = (string) ($paymentIntent['status'] ?? '');
        if (!in_array($status, PaymentInfo::APPROVED_STATUSES, true)) {
            throw new LocalizedException(__('Stripe has not approved this payment yet (status: %1).', $status));
        }
        if (!$this->reader->matchesOrder($paymentDO, $paymentIntent)) {
            throw new LocalizedException(__('The Stripe payment amount does not match the order total.'));
        }
        $payment = $paymentDO->getPayment();
        if ($payment instanceof Payment) {
            $this->recorder->record($payment, $paymentIntent);
            $this->vaultDetailsHandler->handle($commandSubject, $paymentIntent);
        }

        return null;
    }
}
