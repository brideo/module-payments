<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Model\Webhook;

/**
 * A verified provider webhook event.
 */
class Event
{
    /**
     * @param string $id Provider's event ID, used for de-duplication.
     * @param string $type Provider's event type, e.g. payment_intent.succeeded.
     * @param int $storeId Store the webhook was received for.
     * @param array $payload Decoded event body.
     */
    public function __construct(
        private readonly string $id,
        private readonly string $type,
        private readonly int $storeId,
        private readonly array $payload
    ) {
    }

    /**
     * Provider's event ID.
     *
     * @return string
     */
    public function getId(): string
    {
        return $this->id;
    }

    /**
     * Provider's event type.
     *
     * @return string
     */
    public function getType(): string
    {
        return $this->type;
    }

    /**
     * Store the webhook was received for.
     *
     * @return int
     */
    public function getStoreId(): int
    {
        return $this->storeId;
    }

    /**
     * Decoded event body.
     *
     * @return array
     */
    public function getPayload(): array
    {
        return $this->payload;
    }
}
