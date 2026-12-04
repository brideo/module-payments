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

/**
 * Cancels an uncaptured PaymentIntent, releasing the hold, when the order is voided or cancelled.
 */
class CancelDataBuilder implements BuilderInterface
{
    /**
     * @inheritdoc
     */
    public function build(array $buildSubject)
    {
        $paymentDO = SubjectReader::readPayment($buildSubject);

        return [
            TransferFactory::METHOD => 'POST',
            TransferFactory::PATH => sprintf(
                'payment_intents/%s/cancel',
                PaymentInfo::getPaymentIntentId($paymentDO->getPayment())
            ),
            TransferFactory::STORE_ID => (int) $paymentDO->getOrder()->getStoreId(),
        ];
    }
}
