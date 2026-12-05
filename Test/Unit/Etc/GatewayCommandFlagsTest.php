<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Test\Unit\Etc;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * Magento\Payment\Model\Method\Adapter runs a gateway command only when the method's config sets can_<command>;
 * otherwise it skips the command and still reports success. Every command the adapter gates and the Stripe command
 * pool defines must therefore have its flag in etc/config.xml.
 */
#[CoversNothing]
class GatewayCommandFlagsTest extends TestCase
{
    /**
     * Commands Adapter::executeCommand() runs, each gated by can_<command>.
     */
    private const ADAPTER_GATED_COMMANDS = [
        'authorize', 'capture', 'refund', 'void', 'cancel',
        'fetch_transaction_information', 'accept_payment', 'deny_payment',
    ];

    public function testEveryPooledCommandTheAdapterGatesIsSwitchedOn(): void
    {
        $di = simplexml_load_file(__DIR__ . '/../../../etc/di.xml');
        $config = simplexml_load_file(__DIR__ . '/../../../etc/config.xml');
        $pool = $di->xpath('//virtualType[@name="UpturnStripeCommandPool"]//argument[@name="commands"]/item/@name');
        $pooled = array_map('strval', $pool ?: []);
        $method = $config->xpath('//default/payment/upturn_stripe')[0] ?? null;

        $this->assertNotEmpty($pooled);
        $this->assertNotNull($method);
        foreach (array_intersect(self::ADAPTER_GATED_COMMANDS, $pooled) as $command) {
            $this->assertSame(
                '1',
                (string) $method->{'can_' . $command},
                sprintf('payment/upturn_stripe/can_%1$s must be 1, or Magento never runs the %1$s command.', $command)
            );
        }
    }
}
