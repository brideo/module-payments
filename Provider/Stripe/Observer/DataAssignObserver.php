<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Exception\LocalizedException;
use Magento\Payment\Observer\AbstractDataAssignObserver;
use Magento\Quote\Api\Data\PaymentInterface;
use Magento\Quote\Model\Quote\Payment as QuotePayment;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Config\Config;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Helper\PaymentInfo;

/**
 * Copies the ConfirmationToken and return URL the storefront sent with the payment method onto the payment.
 * "Save for later" (is_active_payment_token_enabler) is handled by Magento Vault itself.
 */
class DataAssignObserver extends AbstractDataAssignObserver
{
    private const TOKEN_PATTERN = '/^ctoken_[A-Za-z0-9_]{1,255}$/';

    /**
     * @param Config $config
     */
    public function __construct(
        private readonly Config $config
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute(Observer $observer)
    {
        $additionalData = $this->readDataArgument($observer)->getData(PaymentInterface::KEY_ADDITIONAL_DATA);
        if (!is_array($additionalData)) {
            return;
        }
        $payment = $this->readPaymentModelArgument($observer);

        if (isset($additionalData[PaymentInfo::CONFIRMATION_TOKEN])) {
            $token = (string) $additionalData[PaymentInfo::CONFIRMATION_TOKEN];
            if (!preg_match(self::TOKEN_PATTERN, $token)) {
                throw new LocalizedException(__('The payment details are invalid. Please enter them again.'));
            }
            $payment->setAdditionalInformation(PaymentInfo::CONFIRMATION_TOKEN, $token);
        }

        $payment->unsAdditionalInformation(PaymentInfo::RETURN_URL);
        $returnUrl = trim((string) ($additionalData[PaymentInfo::RETURN_URL] ?? ''));
        if ($returnUrl !== '') {
            $storeId = $payment instanceof QuotePayment ? (int) $payment->getQuote()->getStoreId() : null;
            $this->assertAllowedReturnUrl($returnUrl, $storeId);
            $payment->setAdditionalInformation(PaymentInfo::RETURN_URL, $returnUrl);
        }
    }

    /**
     * Accept only an https URL on the host of the configured return URL.
     *
     * A storefront can add order details to the path, but nobody can send customers to another site.
     *
     * @param string $returnUrl
     * @param int|null $storeId
     * @return void
     * @throws LocalizedException
     */
    private function assertAllowedReturnUrl(string $returnUrl, ?int $storeId): void
    {
        // phpcs:disable Magento2.Functions.DiscouragedFunction -- pure string parsing, no I/O; Laminas Uri is heavier
        $configuredHost = parse_url($this->config->getReturnUrl($storeId), PHP_URL_HOST);
        $parts = parse_url($returnUrl);
        // phpcs:enable Magento2.Functions.DiscouragedFunction
        $valid = is_array($parts)
            && ($parts['scheme'] ?? '') === 'https'
            && is_string($configuredHost)
            && strcasecmp((string) ($parts['host'] ?? ''), $configuredHost) === 0;
        if (!$valid) {
            throw new LocalizedException(__('The return URL is not allowed for this store.'));
        }
    }
}
