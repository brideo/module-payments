<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Gateway\Request;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Payment\Gateway\Request\BuilderInterface;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Helper\PaymentInfo;

/**
 * Pays with a saved card: the Stripe PaymentMethod and customer stored on the Magento vault token. Renewals
 * flagged merchant-initiated are charged off-session, so Stripe applies the saved mandate instead of asking
 * for 3-D Secure.
 */
class VaultDataBuilder implements BuilderInterface
{
    /**
     * @param Json $json
     */
    public function __construct(
        private readonly Json $json
    ) {
    }

    /**
     * @inheritdoc
     */
    public function build(array $buildSubject)
    {
        $payment = SubjectReader::readPayment($buildSubject)->getPayment();
        $token = $payment->getExtensionAttributes()?->getVaultPaymentToken();
        if ($token === null || (string) $token->getGatewayToken() === '') {
            throw new LocalizedException(
                __('The saved card could not be found. Please choose another payment method.')
            );
        }
        $details = (array) $this->json->unserialize((string) ($token->getTokenDetails() ?: '{}'));
        $request = [
            'payment_method' => $token->getGatewayToken(),
            'customer' => (string) ($details['customer'] ?? '') ?: null,
        ];
        if ($payment->getAdditionalInformation(PaymentInfo::MERCHANT_INITIATED)) {
            $request['off_session'] = true;
        }

        return $request;
    }
}
