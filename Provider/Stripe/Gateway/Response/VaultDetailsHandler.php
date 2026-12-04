<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Gateway\Response;

use Magento\Framework\Serialize\Serializer\Json;
use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Payment\Gateway\Response\HandlerInterface;
use Magento\Sales\Api\Data\OrderPaymentExtensionInterfaceFactory;
use Magento\Sales\Model\Order\Payment;
use Magento\Vault\Api\Data\PaymentTokenFactoryInterface;
use Magento\Vault\Model\Ui\VaultConfigProvider;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Helper\CardBrand;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Helper\PaymentInfo;

/**
 * Hands a card Stripe saved to the customer to Magento Vault, which stores it when the payment is saved.
 *
 * Only once the payment is approved: Stripe attaches the card to the customer after 3-D Secure succeeds, so a
 * card from a payment still waiting for authentication is vaulted later, by the fetch command.
 */
class VaultDetailsHandler implements HandlerInterface
{
    /**
     * @param PaymentTokenFactoryInterface $paymentTokenFactory
     * @param OrderPaymentExtensionInterfaceFactory $paymentExtensionFactory
     * @param Json $json
     */
    public function __construct(
        private readonly PaymentTokenFactoryInterface $paymentTokenFactory,
        private readonly OrderPaymentExtensionInterfaceFactory $paymentExtensionFactory,
        private readonly Json $json
    ) {
    }

    /**
     * @inheritdoc
     */
    public function handle(array $handlingSubject, array $response)
    {
        $payment = SubjectReader::readPayment($handlingSubject)->getPayment();
        $paymentMethod = $response['payment_method'] ?? null;
        $card = is_array($paymentMethod) ? ($paymentMethod['card'] ?? null) : null;
        if (!$payment instanceof Payment
            || !$payment->getAdditionalInformation(VaultConfigProvider::IS_ACTIVE_CODE)
            || !in_array($response['status'] ?? '', PaymentInfo::APPROVED_STATUSES, true)
            || empty($response['customer'])
            || empty($response['setup_future_usage'])
            || !is_array($card)
        ) {
            return;
        }
        $extensionAttributes = $payment->getExtensionAttributes() ?? $this->paymentExtensionFactory->create();
        if ($extensionAttributes->getVaultPaymentToken() !== null) {
            return;
        }

        $month = max(1, min(12, (int) ($card['exp_month'] ?? 12)));
        $year = (int) ($card['exp_year'] ?? gmdate('Y'));
        $expires = (new \DateTimeImmutable(sprintf('%04d-%02d-01', $year, $month), new \DateTimeZone('UTC')))
            ->modify('+1 month');

        $token = $this->paymentTokenFactory->create(PaymentTokenFactoryInterface::TOKEN_TYPE_CREDIT_CARD);
        $token->setGatewayToken((string) $paymentMethod['id']);
        $token->setExpiresAt($expires->format('Y-m-d 00:00:00'));
        $token->setTokenDetails($this->json->serialize([
            'type' => CardBrand::toMagentoCode((string) ($card['brand'] ?? '')),
            'brand' => (string) ($card['brand'] ?? ''),
            'maskedCC' => (string) ($card['last4'] ?? ''),
            'expirationDate' => sprintf('%02d/%04d', $month, $year),
            'customer' => is_array($response['customer']) ? $response['customer']['id'] : $response['customer'],
        ]));

        $extensionAttributes->setVaultPaymentToken($token);
        $payment->setExtensionAttributes($extensionAttributes);
    }
}
