<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Test\Unit\Provider\Stripe\Model\Ui;

use Magento\Framework\UrlInterface;
use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Config\Config;
use UpturnStudio\Payments\Provider\Stripe\Model\Ui\ConfigProvider;

#[CoversClass(ConfigProvider::class)]
class ConfigProviderTest extends TestCase
{
    public function testGivesTheRendererThePublishableKeyAndTheStoresReturnRoute(): void
    {
        $urlBuilder = $this->createMock(UrlInterface::class);
        $urlBuilder->expects($this->once())->method('getUrl')
            ->with('upturnpayments/checkout/return', ['_secure' => true])
            ->willReturn('https://magento.test/upturnpayments/checkout/return/');

        $config = $this->provider(true, $urlBuilder)->getConfig();

        $this->assertSame([
            'publishableKey' => 'pk_test_123',
            'returnUrl' => 'https://magento.test/upturnpayments/checkout/return/',
        ], $config['payment']['upturn_stripe']);
        $this->assertArrayNotHasKey('secretKey', $config['payment']['upturn_stripe']);
    }

    public function testAddsNothingWhenStripeIsNotConfigured(): void
    {
        $this->assertSame([], $this->provider(false, $this->createStub(UrlInterface::class))->getConfig());
    }

    private function provider(bool $configured, UrlInterface $urlBuilder): ConfigProvider
    {
        $config = $this->createConfiguredStub(Config::class, [
            'isConfigured' => $configured,
            'getPublishableKey' => 'pk_test_123',
        ]);
        $store = $this->createConfiguredStub(StoreInterface::class, ['getId' => 1]);
        $storeManager = $this->createConfiguredStub(StoreManagerInterface::class, ['getStore' => $store]);

        return new ConfigProvider($config, $storeManager, $urlBuilder);
    }
}
