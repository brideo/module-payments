<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Gateway\Command;

use Magento\Payment\Gateway\Command\CommandPoolInterface;
use Magento\Payment\Gateway\CommandInterface;
use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Sales\Model\Order\Payment;

/**
 * Magento's capture covers two Stripe calls: capturing a PaymentIntent held at checkout ("settlement"), or
 * creating an automatically captured one when the payment action is Authorize and Capture ("sale").
 */
class CaptureStrategyCommand implements CommandInterface
{
    public const SALE = 'sale';
    public const SETTLEMENT = 'settlement';

    /**
     * @param CommandPoolInterface $commandPool
     */
    public function __construct(
        private readonly CommandPoolInterface $commandPool
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute(array $commandSubject)
    {
        $payment = SubjectReader::readPayment($commandSubject)->getPayment();
        $command = $payment instanceof Payment && $payment->getAuthorizationTransaction()
            ? self::SETTLEMENT
            : self::SALE;

        return $this->commandPool->get($command)->execute($commandSubject);
    }
}
