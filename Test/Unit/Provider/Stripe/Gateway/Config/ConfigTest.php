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
}
