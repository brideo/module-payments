<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * Typed accessors for the provider-independent settings.
 */
class Config
{
    private const XML_PATH_ABANDON_AFTER = 'upturnstudio_payments/pending/abandon_after';
    private const XML_PATH_WEBHOOK_RETENTION_DAYS = 'upturnstudio_payments/webhook/retention_days';

    /**
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * Minutes an order may wait for a customer action before it is cancelled; at least 15.
     *
     * @return int
     */
    public function getAbandonAfterMinutes(): int
    {
        return max(15, (int) $this->scopeConfig->getValue(self::XML_PATH_ABANDON_AFTER));
    }

    /**
     * Days webhook event records are kept for de-duplication; at least 7.
     *
     * @return int
     */
    public function getWebhookRetentionDays(): int
    {
        return max(7, (int) $this->scopeConfig->getValue(self::XML_PATH_WEBHOOK_RETENTION_DAYS));
    }
}
