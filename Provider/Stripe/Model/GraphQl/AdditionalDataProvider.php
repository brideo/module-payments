<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Model\GraphQl;

use Magento\QuoteGraphQl\Model\Cart\Payment\AdditionalDataProviderInterface;

/**
 * Passes the Stripe input of setPaymentMethodOnCart (payment_method.upturn_stripe / upturn_stripe_vault) on to
 * the payment method as additional data.
 */
class AdditionalDataProvider implements AdditionalDataProviderInterface
{
    /**
     * @param string $methodCode
     * @param string[] $allowedKeys
     */
    public function __construct(
        private readonly string $methodCode,
        private readonly array $allowedKeys = []
    ) {
    }

    /**
     * @inheritdoc
     */
    public function getData(array $data): array
    {
        $input = (array) ($data[$this->methodCode] ?? []);

        return $this->allowedKeys ? array_intersect_key($input, array_flip($this->allowedKeys)) : $input;
    }
}
