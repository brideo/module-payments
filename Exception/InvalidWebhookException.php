<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Exception;

use Magento\Framework\Exception\LocalizedException;

/**
 * A webhook call that cannot be trusted or read: bad signature, stale timestamp or malformed body.
 */
class InvalidWebhookException extends LocalizedException
{
}
