<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Gateway\Helper;

/**
 * Maps Stripe card brands to Magento's card type codes.
 */
class CardBrand
{
    private const MAP = [
        'visa' => 'VI',
        'mastercard' => 'MC',
        'amex' => 'AE',
        'discover' => 'DI',
        'jcb' => 'JCB',
        'diners' => 'DN',
        'unionpay' => 'UN',
    ];

    /**
     * Magento card type code of a Stripe brand; OT for anything else.
     *
     * @param string $brand
     * @return string
     */
    public static function toMagentoCode(string $brand): string
    {
        return self::MAP[strtolower($brand)] ?? 'OT';
    }
}
