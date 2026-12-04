<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Gateway\Config;

use Magento\Payment\Gateway\Config\ValueHandlerInterface;

/**
 * Reports the method active only when it is switched on and both API keys are set, so a half-configured store
 * never offers it.
 */
class ActiveHandler implements ValueHandlerInterface
{
    /**
     * @param Config $config
     */
    public function __construct(
        private readonly Config $config
    ) {
    }

    /**
     * @inheritdoc
     */
    public function handle(array $subject, $storeId = null)
    {
        return $this->config->isConfigured($storeId === null ? null : (int) $storeId);
    }
}
