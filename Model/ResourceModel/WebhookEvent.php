<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Adapter\DuplicateException;
use Magento\Framework\DB\Sql\Expression;

/**
 * Record of webhook events received, so a redelivered event is processed once.
 */
class WebhookEvent
{
    public const TABLE = 'upturn_payments_webhook_event';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_PROCESSED = 'processed';
    public const STATUS_FAILED = 'failed';

    /** Minutes after which an event stuck in processing (a crashed request) may be claimed again. */
    private const STALE_MINUTES = 5;

    /**
     * @param ResourceConnection $resource
     */
    public function __construct(
        private readonly ResourceConnection $resource
    ) {
    }

    /**
     * Claim an event for processing; false when it was processed already or is being processed now.
     *
     * @param string $providerCode
     * @param string $eventId
     * @param string $eventType
     * @return bool
     */
    public function claim(string $providerCode, string $eventId, string $eventType): bool
    {
        $connection = $this->connection();
        try {
            $connection->insert($this->table(), [
                'provider_code' => $providerCode,
                'event_id' => $eventId,
                'event_type' => $eventType,
                'status' => self::STATUS_PROCESSING,
            ]);

            return true;
        } catch (DuplicateException) {
            $retryable = sprintf(
                "status = '%s' OR (status = '%s' AND updated_at < DATE_SUB(NOW(), INTERVAL %d MINUTE))",
                self::STATUS_FAILED,
                self::STATUS_PROCESSING,
                self::STALE_MINUTES
            );

            return $connection->update(
                $this->table(),
                ['status' => self::STATUS_PROCESSING, 'attempts' => new Expression('attempts + 1')],
                ['provider_code = ?' => $providerCode, 'event_id = ?' => $eventId, $retryable]
            ) > 0;
        }
    }

    /**
     * Mark a claimed event processed.
     *
     * @param string $providerCode
     * @param string $eventId
     * @return void
     */
    public function markProcessed(string $providerCode, string $eventId): void
    {
        $this->setStatus($providerCode, $eventId, self::STATUS_PROCESSED, null);
    }

    /**
     * Mark a claimed event failed so the provider's redelivery is processed.
     *
     * @param string $providerCode
     * @param string $eventId
     * @param string $error
     * @return void
     */
    public function markFailed(string $providerCode, string $eventId, string $error): void
    {
        $this->setStatus($providerCode, $eventId, self::STATUS_FAILED, mb_substr($error, 0, 2000));
    }

    /**
     * Delete records older than a number of days.
     *
     * @param int $days
     * @return int Rows deleted.
     */
    public function deleteOlderThan(int $days): int
    {
        return $this->connection()->delete(
            $this->table(),
            [sprintf('created_at < DATE_SUB(NOW(), INTERVAL %d DAY)', max(1, $days))]
        );
    }

    /**
     * Update an event's status.
     *
     * @param string $providerCode
     * @param string $eventId
     * @param string $status
     * @param string|null $error
     * @return void
     */
    private function setStatus(string $providerCode, string $eventId, string $status, ?string $error): void
    {
        $this->connection()->update(
            $this->table(),
            ['status' => $status, 'last_error' => $error],
            ['provider_code = ?' => $providerCode, 'event_id = ?' => $eventId]
        );
    }

    /**
     * Event table name with prefix.
     *
     * @return string
     */
    private function table(): string
    {
        return $this->resource->getTableName(self::TABLE);
    }

    /**
     * Write connection.
     *
     * @return AdapterInterface
     */
    private function connection(): AdapterInterface
    {
        return $this->resource->getConnection();
    }
}
