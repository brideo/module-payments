<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Api;

use UpturnStudio\Payments\Model\Webhook\Event;

/**
 * Verifies and processes a provider's webhook calls (service provider interface).
 *
 * The module de-duplicates events by ID before process() is called, and reports failure to the provider (so it
 * retries) when process() throws.
 *
 * @api
 */
interface WebhookHandlerInterface
{
    /**
     * Verify the call came from the provider and parse it.
     *
     * @param string $payload Raw request body, exactly as received.
     * @param array<string,string> $headers Request headers with lower-case names.
     * @param int $storeId Store the webhook URL belongs to.
     * @return Event
     * @throws \UpturnStudio\Payments\Exception\InvalidWebhookException
     */
    public function parse(string $payload, array $headers, int $storeId): Event;

    /**
     * Act on a verified event. Must be idempotent: providers deliver events at least once.
     *
     * @param Event $event
     * @return void
     * @throws \Exception
     */
    public function process(Event $event): void;
}
