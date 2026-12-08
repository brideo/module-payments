<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Afterpay\Gateway\Request;

use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Payment\Gateway\Request\BuilderInterface;
use Magento\Sales\Model\Order\Payment;
use UpturnStudio\Payments\Provider\Afterpay\Gateway\Helper\AfterpayOrderId;
use UpturnStudio\Payments\Provider\Afterpay\Gateway\Http\TransferFactory;
use UpturnStudio\Payments\Provider\Afterpay\Model\AmountFormatter;

/**
 * Refunds part or all of a captured Afterpay payment for a credit memo: POST v2/payments/{id}/refund.
 *
 * Afterpay de-duplicates a refund only by requestId together with merchantReference, so both references are set
 * to a value that is stable for the credit memo: its increment ID, else "{order}-r{n}" for the n-th refund.
 */
class RefundDataBuilder implements BuilderInterface
{
    /** Afterpay's limit on a refund's merchantReference. */
    private const MAX_REFERENCE_LENGTH = 85;

    /**
     * @param AmountFormatter $amountFormatter
     */
    public function __construct(
        private readonly AmountFormatter $amountFormatter
    ) {
    }

    /**
     * @inheritdoc
     */
    public function build(array $buildSubject)
    {
        $paymentDO = SubjectReader::readPayment($buildSubject);
        $order = $paymentDO->getOrder();
        $payment = $paymentDO->getPayment();
        $reference = substr(
            $this->refundReference($payment, (string) $order->getOrderIncrementId()),
            0,
            self::MAX_REFERENCE_LENGTH
        );

        return [
            TransferFactory::METHOD => 'POST',
            TransferFactory::PATH => sprintf('v2/payments/%s/refund', AfterpayOrderId::fromPayment($payment)),
            TransferFactory::STORE_ID => (int) $order->getStoreId(),
            'amount' => $this->amountFormatter->toMoney(
                (float) SubjectReader::readAmount($buildSubject),
                (string) $order->getCurrencyCode()
            ),
            'merchantReference' => $reference,
            'refundMerchantReference' => $reference,
        ];
    }

    /**
     * Credit memo increment ID, else "{order increment ID}-r{number of earlier credit memos + 1}".
     *
     * @param mixed $payment
     * @param string $orderIncrementId
     * @return string
     */
    private function refundReference(mixed $payment, string $orderIncrementId): string
    {
        if (!$payment instanceof Payment) {
            return $orderIncrementId . '-r1';
        }
        $incrementId = (string) $payment->getCreditmemo()?->getIncrementId();
        if ($incrementId !== '') {
            return $incrementId;
        }
        $earlier = 0;
        $order = $payment->getOrder();
        $creditmemos = $order ? $order->getCreditmemosCollection() : false;
        if ($creditmemos) {
            foreach ($creditmemos as $creditmemo) {
                if ($creditmemo->getId()) {
                    $earlier++;
                }
            }
        }

        return sprintf('%s-r%d', $orderIncrementId, $earlier + 1);
    }
}
