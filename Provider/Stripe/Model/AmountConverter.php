<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Model;

/**
 * Converts amounts to and from the integer units Stripe charges in, which depend on the currency.
 *
 * @see https://docs.stripe.com/currencies#zero-decimal
 */
class AmountConverter
{
    private const ZERO_DECIMAL = [
        'BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF',
    ];
    private const THREE_DECIMAL = ['BHD', 'JOD', 'KWD', 'OMR', 'TND'];

    /**
     * Amount in Stripe's minor units.
     *
     * @param float $amount
     * @param string $currency ISO code, any case.
     * @return int
     */
    public function toMinor(float $amount, string $currency): int
    {
        $currency = strtoupper($currency);
        if (in_array($currency, self::THREE_DECIMAL, true)) {
            // Stripe requires three-decimal amounts to end in 0.
            return (int) (round($amount * 100) * 10);
        }

        return (int) round($amount * $this->multiplier($currency));
    }

    /**
     * Amount in major units from Stripe's minor units.
     *
     * @param int $amount
     * @param string $currency ISO code, any case.
     * @return float
     */
    public function toMajor(int $amount, string $currency): float
    {
        return $amount / $this->multiplier(strtoupper($currency));
    }

    /**
     * Minor units per major unit.
     *
     * @param string $currency Upper-case ISO code.
     * @return int
     */
    private function multiplier(string $currency): int
    {
        return match (true) {
            in_array($currency, self::ZERO_DECIMAL, true) => 1,
            in_array($currency, self::THREE_DECIMAL, true) => 1000,
            default => 100,
        };
    }
}
