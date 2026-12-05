<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Test\Unit\Provider\Stripe\Plugin;

use Magento\Checkout\Block\Cart\Sidebar;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UpturnStudio\Payments\Provider\Stripe\Plugin\AddExpressCheckoutToMinicart;
use UpturnStudio\Payments\Provider\Stripe\ViewModel\ExpressCheckout;

#[CoversClass(AddExpressCheckoutToMinicart::class)]
class AddExpressCheckoutToMinicartTest extends TestCase
{
    public function testAddsTheMinicartSettingsWhenSwitchedOn(): void
    {
        $viewModel = $this->createMock(ExpressCheckout::class);
        $viewModel->method('isEnabled')->with('minicart')->willReturn(true);
        $viewModel->expects($this->once())->method('getJsConfig')->with('minicart')
            ->willReturn(['location' => 'minicart']);

        $result = (new AddExpressCheckoutToMinicart($viewModel))
            ->afterGetConfig($this->createStub(Sidebar::class), ['checkoutUrl' => '/checkout']);

        $this->assertSame(
            ['checkoutUrl' => '/checkout', 'upturnExpressCheckout' => ['location' => 'minicart']],
            $result
        );
    }

    public function testLeavesTheMinicartAloneWhenSwitchedOff(): void
    {
        $viewModel = $this->createMock(ExpressCheckout::class);
        $viewModel->method('isEnabled')->willReturn(false);
        $viewModel->expects($this->never())->method('getJsConfig');

        $result = (new AddExpressCheckoutToMinicart($viewModel))
            ->afterGetConfig($this->createStub(Sidebar::class), ['checkoutUrl' => '/checkout']);

        $this->assertSame(['checkoutUrl' => '/checkout'], $result);
    }
}
