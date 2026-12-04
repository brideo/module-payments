<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Model\Ui;

use Magento\Checkout\Model\ConfigProviderInterface;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\StoreManagerInterface;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Config\Config;

/**
 * Adds the public Stripe settings the Luma checkout renderer needs to window.checkoutConfig.
 *
 * Amount, currency and capture method are not here: the renderer reads them from the
 * upturn-payments config REST route, so they follow the cart totals and the server's rounding.
 */
class ConfigProvider implements ConfigProviderInterface
{
    public const RETURN_ROUTE = 'upturnpayments/checkout/return';

    /**
     * @param Config $config
     * @param StoreManagerInterface $storeManager
     * @param UrlInterface $urlBuilder
     */
    public function __construct(
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager,
        private readonly UrlInterface $urlBuilder
    ) {
    }

    /**
     * @inheritdoc
     *
     * @return array<string, array<string, array<string, string>>>
     */
    public function getConfig(): array
    {
        $storeId = (int) $this->storeManager->getStore()->getId();
        if (!$this->config->isConfigured($storeId)) {
            return [];
        }

        return [
            'payment' => [
                Config::CODE => [
                    'publishableKey' => $this->config->getPublishableKey($storeId),
                    'returnUrl' => $this->urlBuilder->getUrl(self::RETURN_ROUTE, ['_secure' => true]),
                ],
            ],
        ];
    }
}
