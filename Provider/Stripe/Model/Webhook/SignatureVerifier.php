<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Model\Webhook;

use UpturnStudio\Payments\Exception\InvalidWebhookException;

/**
 * Verifies the Stripe-Signature header: an HMAC-SHA256 of "timestamp.payload" with the endpoint's signing
 * secret, and a timestamp within the tolerance to stop replays.
 *
 * @see https://docs.stripe.com/webhooks#verify-manually
 */
class SignatureVerifier
{
    /**
     * @param int $toleranceSeconds
     */
    public function __construct(
        private readonly int $toleranceSeconds = 300
    ) {
    }

    /**
     * Verify a payload against its signature header.
     *
     * @param string $payload
     * @param string $header Stripe-Signature header value.
     * @param string $secret whsec_... signing secret.
     * @param int|null $now Current Unix time; for tests.
     * @return void
     * @throws InvalidWebhookException
     */
    public function verify(string $payload, string $header, string $secret, ?int $now = null): void
    {
        if ($secret === '') {
            throw new InvalidWebhookException(__('The Stripe webhook signing secret is not configured.'));
        }
        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($key === 't' && ctype_digit($value)) {
                $timestamp = (int) $value;
            } elseif ($key === 'v1' && $value !== '') {
                $signatures[] = $value;
            }
        }
        if ($timestamp === null || !$signatures) {
            throw new InvalidWebhookException(__('The Stripe-Signature header is missing or malformed.'));
        }
        if (abs(($now ?? time()) - $timestamp) > $this->toleranceSeconds) {
            throw new InvalidWebhookException(__('The Stripe webhook timestamp is outside the tolerance.'));
        }
        $expected = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
        foreach ($signatures as $signature) {
            if (hash_equals($expected, $signature)) {
                return;
            }
        }
        throw new InvalidWebhookException(__('The Stripe webhook signature does not match.'));
    }
}
