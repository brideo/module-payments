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
 * Captures all or part of an authorised Afterpay payment when the order is invoiced (deferred capture):
 * POST v2/payments/{id}/capture with the invoice amount.
 *
 * Each capture gets its own payment event reference: the invoice increment ID when Magento has assigned one, else
 * "{order}-c{n}" for the n-th capture of the order.
 */
class CaptureDataBuilder implements BuilderInterface
{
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
        $orderIncrementId = (string) $order->getOrderIncrementId();

        return [
            TransferFactory::METHOD => 'POST',
            TransferFactory::PATH => sprintf('v2/payments/%s/capture', AfterpayOrderId::fromPayment($payment)),
            TransferFactory::STORE_ID => (int) $order->getStoreId(),
            'amount' => $this->amountFormatter->toMoney(
                (float) SubjectReader::readAmount($buildSubject),
                (string) $order->getCurrencyCode()
            ),
            'merchantReference' => $orderIncrementId,
            'paymentEventMerchantReference' => $this->invoiceReference($payment)
                ?? $this->captureReference($payment, $orderIncrementId),
        ];
    }

    /**
     * Increment ID of the invoice being captured, when Magento has already assigned one.
     *
     * @param mixed $payment
     * @return string|null
     */
    private function invoiceReference(mixed $payment): ?string
    {
        if (!$payment instanceof Payment) {
            return null;
        }
        $invoice = $payment->getCreatedInvoice() ?: $payment->getData('invoice');
        $incrementId = is_object($invoice) && method_exists($invoice, 'getIncrementId')
            ? (string) $invoice->getIncrementId()
            : '';

        return $incrementId !== '' ? substr($incrementId, 0, 128) : null;
    }

    /**
     * "{order increment ID}-c{number of earlier invoices + 1}".
     *
     * @param mixed $payment
     * @param string $orderIncrementId
     * @return string
     */
    private function captureReference(mixed $payment, string $orderIncrementId): string
    {
        $earlier = 0;
        if ($payment instanceof Payment && $payment->getOrder()) {
            foreach ($payment->getOrder()->getInvoiceCollection() as $invoice) {
                if ($invoice->getId()) {
                    $earlier++;
                }
            }
        }

        return sprintf('%s-c%d', $orderIncrementId, $earlier + 1);
    }
}
