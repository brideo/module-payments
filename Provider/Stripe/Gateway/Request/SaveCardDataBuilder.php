<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Gateway\Request;

use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Payment\Gateway\Request\BuilderInterface;
use Magento\Vault\Model\Ui\VaultConfigProvider;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Config\Config;
use UpturnStudio\Payments\Provider\Stripe\Model\CustomerResolver;

/**
 * When a logged-in customer ticks "save for later", attaches their Stripe customer and asks Stripe to keep the
 * payment method for off-session use. The storefront must pass setupFutureUsage: 'off_session' to Elements too.
 */
class SaveCardDataBuilder implements BuilderInterface
{
    /**
     * @param Config $config
     * @param CustomerResolver $customerResolver
     */
    public function __construct(
        private readonly Config $config,
        private readonly CustomerResolver $customerResolver
    ) {
    }

    /**
     * @inheritdoc
     */
    public function build(array $buildSubject)
    {
        $paymentDO = SubjectReader::readPayment($buildSubject);
        $order = $paymentDO->getOrder();
        $storeId = (int) $order->getStoreId();
        $customerId = (int) $order->getCustomerId();
        $wantsToSave = (bool) $paymentDO->getPayment()->getAdditionalInformation(VaultConfigProvider::IS_ACTIVE_CODE);

        if (!$wantsToSave || $customerId <= 0 || !$this->config->isVaultEnabled($storeId)) {
            return [];
        }

        return [
            'customer' => $this->customerResolver->getStripeCustomerId($customerId, $storeId),
            'setup_future_usage' => 'off_session',
        ];
    }
}
