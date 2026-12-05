<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\ViewModel;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Catalog\Model\Product;
use Magento\Catalog\Model\Product\Type as ProductType;
use Magento\Directory\Model\AllowedCountries;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Config\Config;
use UpturnStudio\Payments\Provider\Stripe\Model\AmountConverter;
use UpturnStudio\Payments\Provider\Stripe\Model\Ui\ConfigProvider;

/**
 * Settings for the Express Checkout (wallet) buttons on product and cart pages.
 *
 * Product pages are full-page cached and shared by every visitor, so nothing here depends on the shopper:
 * the cart and whether they are logged in are read by the buttons from upturnpayments/express/cart on click.
 */
class ExpressCheckout implements ArgumentInterface
{
    // 'downloadable' is Magento_Downloadable's type code; not referenced as a class so that module stays optional.
    private const VIRTUAL_TYPES = [ProductType::TYPE_VIRTUAL, 'downloadable'];

    /**
     * Shipping countries Stripe's Express Checkout Element accepts (its error message lists them). Magento allows a
     * few more, such as AS and UM, which make Stripe reject the whole options object.
     */
    private const STRIPE_SHIPPING_COUNTRIES = [
        'AC', 'AD', 'AE', 'AF', 'AG', 'AI', 'AL', 'AM', 'AO', 'AQ', 'AR', 'AT', 'AU', 'AW', 'AX', 'AZ', 'BA', 'BB',
        'BD', 'BE', 'BF', 'BG', 'BH', 'BI', 'BJ', 'BL', 'BM', 'BN', 'BO', 'BQ', 'BR', 'BS', 'BT', 'BV', 'BW', 'BY',
        'BZ', 'CA', 'CD', 'CF', 'CG', 'CH', 'CI', 'CK', 'CL', 'CM', 'CN', 'CO', 'CR', 'CV', 'CW', 'CY', 'CZ', 'DE',
        'DJ', 'DK', 'DM', 'DO', 'DZ', 'EC', 'EE', 'EG', 'EH', 'ER', 'ES', 'ET', 'FI', 'FJ', 'FK', 'FO', 'FR', 'GA',
        'GB', 'GD', 'GE', 'GF', 'GG', 'GH', 'GI', 'GL', 'GM', 'GN', 'GP', 'GQ', 'GR', 'GS', 'GT', 'GU', 'GW', 'GY',
        'HK', 'HN', 'HR', 'HT', 'HU', 'ID', 'IE', 'IL', 'IM', 'IN', 'IO', 'IQ', 'IS', 'IT', 'JE', 'JM', 'JO', 'JP',
        'KE', 'KG', 'KH', 'KI', 'KM', 'KN', 'KR', 'KW', 'KY', 'KZ', 'LA', 'LB', 'LC', 'LI', 'LK', 'LR', 'LS', 'LT',
        'LU', 'LV', 'LY', 'MA', 'MC', 'MD', 'ME', 'MF', 'MG', 'MK', 'ML', 'MM', 'MN', 'MO', 'MQ', 'MR', 'MS', 'MT',
        'MU', 'MV', 'MW', 'MX', 'MY', 'MZ', 'NA', 'NC', 'NE', 'NG', 'NI', 'NL', 'NO', 'NP', 'NR', 'NU', 'NZ', 'OM',
        'PA', 'PE', 'PF', 'PG', 'PH', 'PK', 'PL', 'PM', 'PN', 'PR', 'PS', 'PT', 'PY', 'QA', 'RE', 'RO', 'RS', 'RU',
        'RW', 'SA', 'SB', 'SC', 'SD', 'SE', 'SG', 'SH', 'SI', 'SJ', 'SK', 'SL', 'SM', 'SN', 'SO', 'SR', 'SS', 'ST',
        'SV', 'SX', 'SZ', 'TA', 'TC', 'TD', 'TF', 'TG', 'TH', 'TJ', 'TK', 'TL', 'TM', 'TN', 'TO', 'TR', 'TT', 'TV',
        'TW', 'TZ', 'UA', 'UG', 'US', 'UY', 'UZ', 'VA', 'VC', 'VE', 'VG', 'VN', 'VU', 'WF', 'WS', 'XK', 'YE', 'YT',
        'ZA', 'ZM', 'ZW', 'ZZ',
    ];

    /**
     * @param Config $config
     * @param StoreManagerInterface $storeManager
     * @param UrlInterface $urlBuilder
     * @param AllowedCountries $allowedCountries
     * @param AmountConverter $amountConverter
     * @param Json $json
     */
    public function __construct(
        private readonly Config $config,
        private readonly StoreManagerInterface $storeManager,
        private readonly UrlInterface $urlBuilder,
        private readonly AllowedCountries $allowedCountries,
        private readonly AmountConverter $amountConverter,
        private readonly Json $json
    ) {
    }

    /**
     * Whether the buttons are switched on for this page in the current store.
     *
     * @param string $location product or cart
     * @return bool
     */
    public function isEnabled(string $location): bool
    {
        return $this->config->isExpressCheckoutEnabled($location, $this->getStoreId());
    }

    /**
     * Configuration for UpturnStudio_Payments/js/express-checkout.
     *
     * @param string $location product or cart
     * @param ProductInterface|null $product The product on a product page
     * @param mixed[] $elementOptions Express Checkout Element options from layout XML
     * @return array<string, mixed>
     */
    public function getJsConfig(string $location, ?ProductInterface $product = null, array $elementOptions = []): array
    {
        $storeId = $this->getStoreId();
        $store = $this->storeManager->getStore($storeId);
        $currency = $store instanceof Store ? (string) $store->getBaseCurrencyCode() : 'USD';
        $buttonHeight = $this->config->getExpressCheckoutButtonHeight($storeId);
        if ($buttonHeight > 0) {
            $elementOptions += ['buttonHeight' => $buttonHeight];
        }

        return [
            'location' => $location,
            'publishableKey' => $this->config->getPublishableKey($storeId),
            'currency' => strtolower($currency),
            'captureMethod' => $this->config->getCaptureMethod($storeId),
            'initialAmountMinor' => $product ? $this->getProductAmountMinor($product, $currency) : 0,
            'shippingRequired' => $product ? !in_array($product->getTypeId(), self::VIRTUAL_TYPES, true) : null,
            'allowedCountries' => array_values(array_intersect(
                $this->allowedCountries->getAllowedCountries(ScopeInterface::SCOPE_STORE, $storeId),
                self::STRIPE_SHIPPING_COUNTRIES
            )),
            'restUrl' => $this->getRestUrl(),
            'cartContextUrl' => $this->urlBuilder->getUrl('upturnpayments/express/cart', ['_secure' => true]),
            'returnUrl' => $this->urlBuilder->getUrl(ConfigProvider::RETURN_ROUTE, ['_secure' => true]),
            'successUrl' => $this->urlBuilder->getUrl('checkout/onepage/success', ['_secure' => true]),
            'elementOptions' => $elementOptions,
        ];
    }

    /**
     * The same configuration as a data-mage-init JSON string.
     *
     * @param string $location
     * @param ProductInterface|null $product
     * @param mixed[] $elementOptions Express Checkout Element options from layout XML
     * @return string
     */
    public function getMageInitJson(
        string $location,
        ?ProductInterface $product = null,
        array $elementOptions = []
    ): string {
        return (string) $this->json->serialize([
            'UpturnStudio_Payments/js/express-checkout' => $this->getJsConfig($location, $product, $elementOptions),
        ]);
    }

    /**
     * The product's price for one unit, shown in the wallet until the cart total is known.
     *
     * @param ProductInterface $product
     * @param string $currency
     * @return int
     */
    private function getProductAmountMinor(ProductInterface $product, string $currency): int
    {
        $price = $product instanceof Product
            ? (float) $product->getPriceInfo()->getPrice('final_price')->getAmount()->getValue()
            : (float) $product->getPrice();

        return $this->amountConverter->toMinor($price, $currency);
    }

    /**
     * Base of the store's REST API, e.g. https://shop.test/rest/default/V1.
     *
     * @return string
     */
    private function getRestUrl(): string
    {
        $store = $this->storeManager->getStore($this->getStoreId());
        $baseUrl = $store instanceof Store ? (string) $store->getBaseUrl(UrlInterface::URL_TYPE_WEB, true) : '/';

        return rtrim($baseUrl, '/') . '/rest/' . $store->getCode() . '/V1';
    }

    /**
     * The current store's ID.
     *
     * @return int
     */
    private function getStoreId(): int
    {
        return (int) $this->storeManager->getStore()->getId();
    }
}
