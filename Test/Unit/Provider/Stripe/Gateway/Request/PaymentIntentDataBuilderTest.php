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
use UpturnStudio\Payments\Provider\Stripe\Gateway\Http\TransferFactory;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Request\PaymentIntentDataBuilder;
use UpturnStudio\Payments\Provider\Stripe\Model\AmountConverter;

#[CoversClass(PaymentIntentDataBuilder::class)]
class PaymentIntentDataBuilderTest extends TestCase
{
    public function testBuildsAConfirmedPaymentIntentFromTheOrderAmount(): void
    {
        $order = $this->createConfiguredStub(OrderAdapterInterface::class, [
            'getStoreId' => 2,
            'getCurrencyCode' => 'GBP',
            'getOrderIncrementId' => '000000042',
            'getCustomerId' => 7,
            'getShippingAddress' => null,
        ]);
        $config = $this->createConfiguredStub(Config::class, ['getStatementDescriptorSuffix' => 'ORDER']);
        $builder = new PaymentIntentDataBuilder(new AmountConverter(), $config, 'manual');

        $request = $builder->build([
            'payment' => new PaymentDataObject($order, $this->createStub(InfoInterface::class)),
            'amount' => 49.5,
        ]);

        $this->assertSame('payment_intents', $request[TransferFactory::PATH]);
        $this->assertSame(2, $request[TransferFactory::STORE_ID]);
        $this->assertSame(4950, $request['amount']);
        $this->assertSame('gbp', $request['currency']);
        $this->assertSame('manual', $request['capture_method']);
        $this->assertTrue($request['confirm']);
        $this->assertSame('000000042', $request['metadata']['order_increment_id']);
        $this->assertSame('ORDER', $request['statement_descriptor_suffix']);
        $this->assertArrayNotHasKey('payment_method_types', $request);
        $this->assertArrayNotHasKey('shipping', $request);
    }
}
