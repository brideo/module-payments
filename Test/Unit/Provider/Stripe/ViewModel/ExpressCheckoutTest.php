<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Test\Unit\Provider\Stripe\ViewModel;

use Magento\Catalog\Api\Data\ProductInterface;
use Magento\Directory\Model\AllowedCountries;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Config\Config;
use UpturnStudio\Payments\Provider\Stripe\Model\AmountConverter;
use UpturnStudio\Payments\Provider\Stripe\ViewModel\ExpressCheckout;

#[CoversClass(ExpressCheckout::class)]
class ExpressCheckoutTest extends TestCase
{
    public function testBuildsTheProductPageConfigWithoutShopperData(): void
    {
        $product = $this->createStub(ProductInterface::class);
        $product->method('getPrice')->willReturn(34.0);
        $product->method('getTypeId')->willReturn('simple');

        $config = $this->viewModel(heightSetting: 48)
            ->getJsConfig('product', $product, ['buttonTheme' => ['applePay' => 'white']]);

        $this->assertSame('product', $config['location']);
        $this->assertSame('pk_test_123', $config['publishableKey']);
        $this->assertSame('gbp', $config['currency']);
        $this->assertSame('manual', $config['captureMethod']);
        $this->assertSame(3400, $config['initialAmountMinor']);
        $this->assertTrue($config['shippingRequired']);
        $this->assertSame('https://shop.test/rest/uk/V1', $config['restUrl']);
        $this->assertSame(['buttonTheme' => ['applePay' => 'white'], 'buttonHeight' => 48], $config['elementOptions']);
        $this->assertArrayNotHasKey('cart_id', $config);
    }

    public function testDropsCountriesStripeRejects(): void
    {
        $config = $this->viewModel()->getJsConfig('cart');

        // AS (American Samoa) and UM are allowed by Magento but not by the Express Checkout Element.
        $this->assertSame(['GB', 'US'], $config['allowedCountries']);
        $this->assertNull($config['shippingRequired']);
        $this->assertSame(0, $config['initialAmountMinor']);
    }

    public function testVirtualAndDownloadableProductsNeedNoShipping(): void
    {
        foreach (['virtual', 'downloadable'] as $type) {
            $product = $this->createStub(ProductInterface::class);
            $product->method('getTypeId')->willReturn($type);

            $this->assertFalse($this->viewModel()->getJsConfig('product', $product)['shippingRequired'], $type);
        }
    }

    public function testLayoutOptionsWinOverTheAdminButtonHeight(): void
    {
        $config = $this->viewModel(heightSetting: 48)->getJsConfig('cart', null, ['buttonHeight' => 44]);

        $this->assertSame(44, $config['elementOptions']['buttonHeight']);
    }

    public function testWrapsTheConfigForDataMageInit(): void
    {
        $json = json_decode($this->viewModel()->getMageInitJson('cart'), true);

        $this->assertSame('cart', $json['UpturnStudio_Payments/js/express-checkout']['location']);
    }

    public function testAsksTheConfigWhetherThePageIsEnabled(): void
    {
        $this->assertTrue($this->viewModel(enabledFor: 'cart')->isEnabled('cart'));
        $this->assertFalse($this->viewModel(enabledFor: 'cart')->isEnabled('product'));
    }

    private function viewModel(int $heightSetting = 0, string $enabledFor = 'product'): ExpressCheckout
    {
        $config = $this->createStub(Config::class);
        $config->method('getPublishableKey')->willReturn('pk_test_123');
        $config->method('getCaptureMethod')->willReturn('manual');
        $config->method('getExpressCheckoutButtonHeight')->willReturn($heightSetting);
        $config->method('isExpressCheckoutEnabled')
            ->willReturnCallback(static fn (string $location) => $location === $enabledFor);

        $store = $this->createStub(Store::class);
        $store->method('getId')->willReturn(2);
        $store->method('getCode')->willReturn('uk');
        $store->method('getBaseCurrencyCode')->willReturn('GBP');
        $store->method('getBaseUrl')->willReturn('https://shop.test/');
        $storeManager = $this->createStub(StoreManagerInterface::class);
        $storeManager->method('getStore')->willReturn($store);

        $url = $this->createStub(UrlInterface::class);
        $url->method('getUrl')->willReturnCallback(static fn (string $route) => 'https://shop.test/' . $route);

        $countries = $this->createStub(AllowedCountries::class);
        $countries->method('getAllowedCountries')->willReturn(['AS' => 'AS', 'GB' => 'GB', 'UM' => 'UM', 'US' => 'US']);

        return new ExpressCheckout($config, $storeManager, $url, $countries, new AmountConverter(), new Json());
    }
}
