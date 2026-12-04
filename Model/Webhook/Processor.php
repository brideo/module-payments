<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Model\Webhook;

use Magento\Framework\Exception\NoSuchEntityException;
use Psr\Log\LoggerInterface;
use UpturnStudio\Payments\Model\ProviderPool;
use UpturnStudio\Payments\Model\ResourceModel\WebhookEvent;

/**
 * Verifies a webhook with its provider, processes each event once, and lets failures propagate so the provider
 * redelivers.
 */
class Processor
{
    /**
     * @param ProviderPool $providerPool
     * @param WebhookEvent $webhookEvent
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly ProviderPool $providerPool,
        private readonly WebhookEvent $webhookEvent,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Process one webhook call.
     *
     * @param string $providerCode
     * @param string $payload Raw request body.
     * @param array<string,string> $headers Lower-case header names.
     * @param int $storeId
     * @return void
     * @throws NoSuchEntityException When the provider is unknown or receives no webhooks.
     * @throws \UpturnStudio\Payments\Exception\InvalidWebhookException When the call cannot be verified.
     * @throws \Throwable When processing fails; the provider should retry.
     */
    public function process(string $providerCode, string $payload, array $headers, int $storeId): void
    {
        $handler = $this->providerPool->get($providerCode)->getWebhookHandler()
            ?? throw new NoSuchEntityException(__('Payment provider "%1" receives no webhooks.', $providerCode));

        $event = $handler->parse($payload, $headers, $storeId);
        if (!$this->webhookEvent->claim($providerCode, $event->getId(), $event->getType())) {
            return;
        }
        try {
            $handler->process($event);
            $this->webhookEvent->markProcessed($providerCode, $event->getId());
        } catch (\Throwable $e) {
            $this->webhookEvent->markFailed($providerCode, $event->getId(), $e->getMessage());
            $this->logger->error('Upturn Payments webhook failed', [
                'provider' => $providerCode,
                'event' => $event->getId(),
                'type' => $event->getType(),
                'exception' => $e,
            ]);
            throw $e;
        }
    }
}
