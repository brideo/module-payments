<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Test\Unit\Provider\Stripe\Observer;

use Magento\Framework\DataObject;
use Magento\Framework\Event;
use Magento\Framework\Event\Observer;
use Magento\Framework\Exception\LocalizedException;
use Magento\Payment\Model\Info;
use Magento\Payment\Observer\AbstractDataAssignObserver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Config\Config;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Helper\PaymentInfo;
use UpturnStudio\Payments\Provider\Stripe\Observer\DataAssignObserver;

#[CoversClass(DataAssignObserver::class)]
class DataAssignObserverTest extends TestCase
{
    public function testCopiesAValidConfirmationTokenAndReturnUrl(): void
    {
        $payment = $this->execute([
            PaymentInfo::CONFIRMATION_TOKEN => 'ctoken_1AbC',
            PaymentInfo::RETURN_URL => 'https://SHOP.test/checkout/complete?order=1',
        ]);

        $this->assertSame('ctoken_1AbC', $payment->getAdditionalInformation(PaymentInfo::CONFIRMATION_TOKEN));
        $this->assertSame(
            'https://SHOP.test/checkout/complete?order=1',
            $payment->getAdditionalInformation(PaymentInfo::RETURN_URL)
        );
    }

    public function testRejectsSomethingThatIsNotAConfirmationToken(): void
    {
        $this->expectException(LocalizedException::class);

        $this->execute([PaymentInfo::CONFIRMATION_TOKEN => 'pm_card_visa']);
    }

    public function testRejectsAReturnUrlOnAnotherHost(): void
    {
        $this->expectException(LocalizedException::class);

        $this->execute([PaymentInfo::RETURN_URL => 'https://evil.test/phish']);
    }

    public function testRejectsAPlainHttpReturnUrl(): void
    {
        $this->expectException(LocalizedException::class);

        $this->execute([PaymentInfo::RETURN_URL => 'http://shop.test/checkout/complete']);
    }

    /**
     * @param array<string, string> $additionalData
     */
    private function execute(array $additionalData): Info
    {
        $payment = (new \ReflectionClass(Info::class))->newInstanceWithoutConstructor();
        $config = $this->createConfiguredStub(Config::class, ['getReturnUrl' => 'https://shop.test/checkout/complete']);
        $event = new Event([
            AbstractDataAssignObserver::MODEL_CODE => $payment,
            AbstractDataAssignObserver::DATA_CODE => new DataObject(['additional_data' => $additionalData]),
        ]);

        (new DataAssignObserver($config))->execute(new Observer(['event' => $event]));

        return $payment;
    }
}
