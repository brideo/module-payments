<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Test\Unit\Provider\Stripe\Gateway\Config;

use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Config\Config;

#[CoversClass(Config::class)]
class ConfigTest extends TestCase
{
    public function testReturnsSecretsAsMagentoAlreadyDecryptedThem(): void
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(static fn (string $path) => match ($path) {
            'payment/upturn_stripe/secret_key' => " rk_test_abc \n",
            'payment/upturn_stripe/webhook_secret' => 'whsec_123',
            default => null,
        });
        $config = new Config($scopeConfig);

        $this->assertSame('rk_test_abc', $config->getSecretKey(1));
        $this->assertSame('whsec_123', $config->getWebhookSecret(1));
    }

    public function testIsNotConfiguredWithoutThePublishableKey(): void
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(static fn (string $path) => match ($path) {
            'payment/upturn_stripe/active' => '1',
            'payment/upturn_stripe/secret_key' => 'sk_test_abc',
            default => null,
        });

        $this->assertFalse((new Config($scopeConfig))->isConfigured(1));
    }
    public function testExpressCheckoutNeedsTheSwitchAndThePage(): void
    {
        $values = [
            'payment/upturn_stripe/active' => '1',
            'payment/upturn_stripe/publishable_key' => 'pk_test_abc',
            'payment/upturn_stripe/secret_key' => 'rk_test_abc',
            'payment/upturn_stripe/express_checkout_active' => '1',
            'payment/upturn_stripe/express_checkout_locations' => 'product, cart',
        ];
        $config = new Config($this->scopeConfig($values));

        $this->assertTrue($config->isExpressCheckoutEnabled('product', 1));
        $this->assertTrue($config->isExpressCheckoutEnabled('cart', 1));

        $values['payment/upturn_stripe/express_checkout_locations'] = 'cart';
        $this->assertFalse((new Config($this->scopeConfig($values)))->isExpressCheckoutEnabled('product', 1));

        $values['payment/upturn_stripe/express_checkout_active'] = '0';
        $this->assertFalse((new Config($this->scopeConfig($values)))->isExpressCheckoutEnabled('cart', 1));

        $values['payment/upturn_stripe/express_checkout_active'] = '1';
        unset($values['payment/upturn_stripe/publishable_key']);
        $this->assertFalse((new Config($this->scopeConfig($values)))->isExpressCheckoutEnabled('cart', 1));
    }

    public function testButtonHeightOutsideStripesRangeLetsStripeChoose(): void
    {
        foreach (['' => 0, '39' => 0, '40' => 40, '55' => 55, '56' => 0] as $setting => $expected) {
            $config = new Config(
                $this->scopeConfig(['payment/upturn_stripe/express_checkout_button_height' => (string) $setting])
            );

            $this->assertSame($expected, $config->getExpressCheckoutButtonHeight(1), 'setting ' . $setting);
        }
    }

    /**
     * @param array<string, string> $values
     */
    private function scopeConfig(array $values): ScopeConfigInterface
    {
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturnCallback(static fn (string $path) => $values[$path] ?? null);

        return $scopeConfig;
    }
}
