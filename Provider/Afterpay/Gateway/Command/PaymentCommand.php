<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Afterpay\Gateway\Command;

use Magento\Payment\Gateway\Command\CommandException;
use Magento\Payment\Gateway\CommandInterface;
use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Payment\Gateway\Http\ClientException;
use Psr\Log\LoggerInterface;
use UpturnStudio\Payments\Provider\Afterpay\Gateway\Helper\PaymentInfo;

/**
 * authorize and sale: runs the gateway command that turns the checkout into a payment, and makes sure a failed
 * placement does not leave the shopper charged without an order.
 *
 * When the call cannot be completed (Afterpay unreachable or timed out) or its answer is rejected (an error, a
 * decline or an unexpected state), the payment is read back by checkout token. If Afterpay did approve it, it is
 * reversed (Afterpay accepts a reversal for 10 minutes) before the original exception is rethrown, so Magento
 * does not place the order.
 */
class PaymentCommand implements CommandInterface
{
    /** Payment states in which Afterpay holds or has taken the shopper's money. */
    private const TAKEN_STATES = [
        PaymentInfo::STATE_AUTH_APPROVED,
        PaymentInfo::STATE_CAPTURED,
        PaymentInfo::STATE_PARTIALLY_CAPTURED,
    ];

    /**
     * @param CommandInterface $command The gateway command (v2/payments/auth or v2/payments/capture).
     * @param PaymentReader $reader
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly CommandInterface $command,
        private readonly PaymentReader $reader,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute(array $commandSubject)
    {
        try {
            return $this->command->execute($commandSubject);
        } catch (ClientException | CommandException $e) {
            $this->reverseIfTaken($commandSubject, $e);
            throw $e;
        }
    }

    /**
     * Reverse the checkout's payment when Afterpay approved it although the placement failed.
     *
     * @param array<string,mixed> $commandSubject
     * @param \Exception $failure Why the placement failed.
     * @return void
     */
    private function reverseIfTaken(array $commandSubject, \Exception $failure): void
    {
        $paymentDO = SubjectReader::readPayment($commandSubject);
        $token = (string) $paymentDO->getPayment()->getAdditionalInformation(PaymentInfo::CHECKOUT_TOKEN);
        if ($token === '') {
            return;
        }
        $storeId = (int) $paymentDO->getOrder()->getStoreId();
        $context = [
            'order' => $paymentDO->getOrder()->getOrderIncrementId(),
            'token' => $token,
            'failure' => $failure->getMessage(),
        ];

        try {
            $afterpayPayment = $this->reader->retrieveByToken($token, $storeId);
        } catch (\Exception $e) {
            // A token that never became a payment answers 404; anything else leaves the outcome unknown.
            $this->logger->warning(
                'Afterpay payment placement failed and its outcome could not be read back',
                $context + ['exception' => $e->getMessage()]
            );

            return;
        }
        $status = (string) ($afterpayPayment['status'] ?? '');
        $state = (string) ($afterpayPayment['paymentState'] ?? '');
        if ($status !== PaymentInfo::STATUS_APPROVED || !in_array($state, self::TAKEN_STATES, true)) {
            return;
        }

        $context += ['afterpay_order_id' => $afterpayPayment['id'] ?? null, 'payment_state' => $state];
        try {
            $this->reader->reverse($token, $storeId);
            $this->logger->critical('Afterpay approved a payment whose order could not be placed; reversed', $context);
        } catch (\Exception $e) {
            $this->logger->critical(
                'Afterpay approved a payment whose order could not be placed and the reversal failed; '
                . 'refund it in the Afterpay merchant portal',
                $context + ['exception' => $e->getMessage()]
            );
        }
    }
}
