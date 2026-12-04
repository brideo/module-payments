<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Gateway\Request;

use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Payment\Gateway\Request\BuilderInterface;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Helper\PaymentInfo;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Http\TransferFactory;
use UpturnStudio\Payments\Provider\Stripe\Model\AmountConverter;

/**
 * Captures a held PaymentIntent when the order is invoiced.
 */
class CaptureDataBuilder implements BuilderInterface
{
    /**
     * @param AmountConverter $amountConverter
     */
    public function __construct(
        private readonly AmountConverter $amountConverter
    ) {
    }

    /**
     * @inheritdoc
     */
    public function build(array $buildSubject)
    {
        $paymentDO = SubjectReader::readPayment($buildSubject);
        $order = $paymentDO->getOrder();

        return [
            TransferFactory::METHOD => 'POST',
            TransferFactory::PATH => sprintf(
                'payment_intents/%s/capture',
                PaymentInfo::getPaymentIntentId($paymentDO->getPayment())
            ),
            TransferFactory::STORE_ID => (int) $order->getStoreId(),
            'amount_to_capture' => $this->amountConverter->toMinor(
                (float) SubjectReader::readAmount($buildSubject),
                (string) $order->getCurrencyCode()
            ),
        ];
    }
}
