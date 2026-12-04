<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Gateway\Request;

use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Payment\Gateway\Request\BuilderInterface;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Config\Config;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Helper\PaymentInfo;

/**
 * Where Stripe sends a customer back after a redirect-based method, or, when redirects are not allowed or there
 * is nowhere to return to, restricts the payment to methods that complete on the page.
 */
class RedirectDataBuilder implements BuilderInterface
{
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
    public function build(array $buildSubject)
    {
        $paymentDO = SubjectReader::readPayment($buildSubject);
        $payment = $paymentDO->getPayment();
        $storeId = (int) $paymentDO->getOrder()->getStoreId();

        if ($payment->getAdditionalInformation(PaymentInfo::MERCHANT_INITIATED)) {
            return [];
        }
        $returnUrl = (string) $payment->getAdditionalInformation(PaymentInfo::RETURN_URL)
            ?: $this->config->getReturnUrl($storeId);
        if ($this->config->allowsRedirects($storeId) && $returnUrl !== '') {
            return ['return_url' => $returnUrl];
        }

        return ['automatic_payment_methods' => ['enabled' => true, 'allow_redirects' => 'never']];
    }
}
