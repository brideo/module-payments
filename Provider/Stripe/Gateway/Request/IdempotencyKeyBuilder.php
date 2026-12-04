<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Gateway\Request;

use Magento\Framework\Math\Random;
use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Payment\Gateway\Request\BuilderInterface;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Http\TransferFactory;

/**
 * A fresh idempotency key per command, so the API client can safely retry a request whose answer was lost.
 *
 * A key is not reused across commands on purpose: Stripe replays the saved answer for a key, so reusing one
 * would repeat yesterday's decline when the customer tries the same card again.
 */
class IdempotencyKeyBuilder implements BuilderInterface
{
    /**
     * @param Random $random
     */
    public function __construct(
        private readonly Random $random
    ) {
    }

    /**
     * @inheritdoc
     */
    public function build(array $buildSubject)
    {
        $order = SubjectReader::readPayment($buildSubject)->getOrder();

        return [
            TransferFactory::IDEMPOTENCY_KEY => sprintf(
                'upturn-%s-%s',
                $order->getOrderIncrementId(),
                $this->random->getRandomString(24)
            ),
        ];
    }
}
