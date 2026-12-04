<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Model\GraphQl;

use UpturnStudio\Payments\Api\Data\CheckoutConfigInterface;
use UpturnStudio\Payments\Api\Data\PaymentStateInterface;

/**
 * Shapes service contract results as the GraphQL output types.
 */
class OutputFormatter
{
    /**
     * UpturnPaymentConfig output.
     *
     * @param CheckoutConfigInterface $config
     * @return array
     */
    public function formatConfig(CheckoutConfigInterface $config): array
    {
        $params = [];
        foreach ($config->getParams() as $param) {
            $params[] = ['key' => $param->getKey(), 'value' => $param->getValue()];
        }

        return [
            'provider_code' => $config->getProviderCode(),
            'method_code' => $config->getMethodCode(),
            'public_key' => $config->getPublicKey(),
            'amount' => $config->getAmount(),
            'amount_minor' => $config->getAmountMinor(),
            'currency' => $config->getCurrency(),
            'params' => $params,
        ];
    }

    /**
     * UpturnPaymentState output.
     *
     * @param PaymentStateInterface $state
     * @return array
     */
    public function formatState(PaymentStateInterface $state): array
    {
        return [
            'order_number' => $state->getOrderNumber(),
            'provider_code' => $state->getProviderCode(),
            'method_code' => $state->getMethodCode(),
            'status' => strtoupper($state->getStatus()),
            'order_state' => $state->getOrderState(),
            'client_secret' => $state->getClientSecret(),
            'redirect_url' => $state->getRedirectUrl(),
            'message' => $state->getMessage(),
            'cart_restored' => $state->getCartRestored(),
        ];
    }
}
