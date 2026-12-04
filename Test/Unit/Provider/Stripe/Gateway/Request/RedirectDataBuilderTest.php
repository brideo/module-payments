<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Test\Unit\Provider\Stripe\Gateway\Request;

use Magento\Payment\Gateway\Data\OrderAdapterInterface;
use Magento\Payment\Gateway\Data\PaymentDataObject;
use Magento\Payment\Model\InfoInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Config\Config;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Helper\PaymentInfo;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Request\RedirectDataBuilder;

#[CoversClass(RedirectDataBuilder::class)]
class RedirectDataBuilderTest extends TestCase
{
    public function testUsesTheStorefrontReturnUrlOverTheConfiguredOne(): void
    {
        $result = $this->build(true, 'https://shop.test/return', [PaymentInfo::RETURN_URL => 'https://shop.test/order/1']);

        $this->assertSame(['return_url' => 'https://shop.test/order/1'], $result);
    }

    public function testFallsBackToTheConfiguredReturnUrl(): void
    {
        $this->assertSame(['return_url' => 'https://shop.test/return'], $this->build(true, 'https://shop.test/return', []));
    }

    public function testRestrictsToOnPageMethodsWhenRedirectsAreOffOrThereIsNowhereToReturn(): void
    {
        $never = ['automatic_payment_methods' => ['enabled' => true, 'allow_redirects' => 'never']];

        $this->assertSame($never, $this->build(false, 'https://shop.test/return', []));
        $this->assertSame($never, $this->build(true, '', []));
    }

    public function testSendsNothingForMerchantInitiatedRenewals(): void
    {
        $this->assertSame([], $this->build(true, 'https://shop.test/return', [PaymentInfo::MERCHANT_INITIATED => true]));
    }

    /**
     * @param array<string, mixed> $info
     * @return array<string, mixed>
     */
    private function build(bool $allowRedirects, string $returnUrl, array $info): array
    {
        $config = $this->createConfiguredStub(Config::class, [
            'allowsRedirects' => $allowRedirects,
            'getReturnUrl' => $returnUrl,
        ]);
        $payment = $this->createStub(InfoInterface::class);
        $payment->method('getAdditionalInformation')->willReturnCallback(static fn (string $key) => $info[$key] ?? null);
        $order = $this->createConfiguredStub(OrderAdapterInterface::class, ['getStoreId' => 1]);

        return (new RedirectDataBuilder($config))->build(['payment' => new PaymentDataObject($order, $payment)]);
    }
}
