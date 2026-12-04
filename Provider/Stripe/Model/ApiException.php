<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;

/**
 * An error response from the Stripe API. The message is Stripe's and meant for logs, not customers.
 */
class ApiException extends LocalizedException
{
    /**
     * @param Phrase $phrase
     * @param int $httpStatus
     * @param array $error Stripe's "error" object.
     */
    public function __construct(
        Phrase $phrase,
        private readonly int $httpStatus = 0,
        private readonly array $error = []
    ) {
        parent::__construct($phrase);
    }

    /**
     * HTTP status Stripe answered with.
     *
     * @return int
     */
    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }

    /**
     * Error type, e.g. card_error or invalid_request_error.
     *
     * @return string
     */
    public function getErrorType(): string
    {
        return (string) ($this->error['type'] ?? '');
    }

    /**
     * Most specific error code: the decline code when there is one, else the error code.
     *
     * @return string
     */
    public function getErrorCode(): string
    {
        return (string) ($this->error['decline_code'] ?? $this->error['code'] ?? '');
    }

    /**
     * Stripe's error object as received.
     *
     * @return array
     */
    public function getError(): array
    {
        return $this->error;
    }
}
