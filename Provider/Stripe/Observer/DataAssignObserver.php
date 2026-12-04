<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Observer;

use Magento\Framework\Event\Observer;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\UrlInterface;
use Magento\Payment\Observer\AbstractDataAssignObserver;
use Magento\Quote\Api\Data\PaymentInterface;
use Magento\Quote\Model\Quote\Payment as QuotePayment;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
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
     * @param StoreManagerInterface $storeManager
     */
    public function __construct(
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager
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
        $store = $this->storeManager->getStore($storeId);
        $storeUrl = $store instanceof Store ? (string) $store->getBaseUrl(UrlInterface::URL_TYPE_LINK, true) : '';
        // phpcs:disable Magento2.Functions.DiscouragedFunction -- pure string parsing, no I/O; Laminas Uri is heavier
        $parts = parse_url($returnUrl);
        $allowedHosts = array_filter([
            // The headless storefront's host, from the configured Return URL.
            parse_url($this->config->getReturnUrl($storeId), PHP_URL_HOST),
            // The store's own host, for the Luma checkout's upturnpayments/checkout/return.
            parse_url($storeUrl, PHP_URL_HOST),
        ], 'is_string');
        // phpcs:enable Magento2.Functions.DiscouragedFunction
        $host = is_array($parts) ? strtolower((string) ($parts['host'] ?? '')) : '';
        $valid = is_array($parts)
            && ($parts['scheme'] ?? '') === 'https'
            && in_array($host, array_map('strtolower', $allowedHosts), true);
        if (!$valid) {
            throw new LocalizedException(__('The return URL is not allowed for this store.'));
        }
    }
}
