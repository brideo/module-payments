<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Cron;

use UpturnStudio\Payments\Model\Config;
use UpturnStudio\Payments\Model\ResourceModel\WebhookEvent;

/**
 * Deletes webhook event records past the retention period.
 */
class CleanWebhookEvents
{
    /**
     * @param WebhookEvent $webhookEvent
     * @param Config $config
     */
    public function __construct(
        private readonly WebhookEvent $webhookEvent,
        private readonly Config $config
    ) {
    }

    /**
     * Run the job.
     *
     * @return void
     */
    public function execute(): void
    {
        $this->webhookEvent->deleteOlderThan($this->config->getWebhookRetentionDays());
    }
}
