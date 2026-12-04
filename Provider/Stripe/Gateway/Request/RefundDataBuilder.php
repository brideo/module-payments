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
 * Refunds part or all of a captured PaymentIntent for a credit memo.
 */
class RefundDataBuilder implements BuilderInterface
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
            TransferFactory::PATH => 'refunds',
            TransferFactory::STORE_ID => (int) $order->getStoreId(),
            'payment_intent' => PaymentInfo::getPaymentIntentId($paymentDO->getPayment()),
            'amount' => $this->amountConverter->toMinor(
                (float) SubjectReader::readAmount($buildSubject),
                (string) $order->getCurrencyCode()
            ),
            'metadata' => ['order_increment_id' => $order->getOrderIncrementId()],
        ];
    }
}
