<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Test\Unit\Provider\Stripe\Model;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UpturnStudio\Payments\Provider\Stripe\Model\AmountConverter;

#[CoversClass(AmountConverter::class)]
class AmountConverterTest extends TestCase
{
    /**
     * @return array<string, array{float, string, int}>
     */
    public static function minorUnitCases(): array
    {
        return [
            'two-decimal' => [19.99, 'gbp', 1999],
            'float noise is rounded' => [0.1 + 0.2, 'EUR', 30],
            'zero-decimal' => [1500.0, 'JPY', 1500],
            'zero-decimal lower case' => [1500.4, 'krw', 1500],
            'three-decimal ends in zero' => [12.345, 'KWD', 12350],
        ];
    }

    #[DataProvider('minorUnitCases')]
    public function testConvertsToMinorUnitsPerCurrency(float $amount, string $currency, int $expected): void
    {
        $this->assertSame($expected, (new AmountConverter())->toMinor($amount, $currency));
    }

    public function testConvertsBackToMajorUnits(): void
    {
        $converter = new AmountConverter();

        $this->assertSame(19.99, $converter->toMajor(1999, 'usd'));
        $this->assertSame(1500.0, $converter->toMajor(1500, 'JPY'));
        $this->assertSame(12.35, $converter->toMajor(12350, 'KWD'));
    }
}
