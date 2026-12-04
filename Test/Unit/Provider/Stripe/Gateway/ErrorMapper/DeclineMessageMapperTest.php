<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Test\Unit\Provider\Stripe\Gateway\ErrorMapper;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UpturnStudio\Payments\Provider\Stripe\Gateway\ErrorMapper\DeclineMessageMapper;

#[CoversClass(DeclineMessageMapper::class)]
class DeclineMessageMapperTest extends TestCase
{
    public function testGivesFraudSignalsTheSameMessageAsAGenericDecline(): void
    {
        $mapper = new DeclineMessageMapper();
        $generic = (string) $mapper->getMessage('generic_decline');

        $this->assertSame($generic, (string) $mapper->getMessage('stolen_card'));
        $this->assertSame($generic, (string) $mapper->getMessage('fraudulent'));
        $this->assertNotSame($generic, (string) $mapper->getMessage('insufficient_funds'));
    }

    public function testReturnsNullForAnUnknownCodeSoMagentoUsesItsDefault(): void
    {
        $this->assertNull((new DeclineMessageMapper())->getMessage('something_new'));
    }
}
