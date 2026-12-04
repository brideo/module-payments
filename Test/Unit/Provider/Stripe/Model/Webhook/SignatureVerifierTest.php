<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Test\Unit\Provider\Stripe\Model\Webhook;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UpturnStudio\Payments\Exception\InvalidWebhookException;
use UpturnStudio\Payments\Provider\Stripe\Model\Webhook\SignatureVerifier;

#[CoversClass(SignatureVerifier::class)]
class SignatureVerifierTest extends TestCase
{
    private const SECRET = 'whsec_test_secret';
    private const PAYLOAD = '{"id":"evt_1","type":"payment_intent.succeeded"}';
    private const NOW = 1_800_000_000;

    public function testAcceptsAValidSignature(): void
    {
        (new SignatureVerifier())->verify(self::PAYLOAD, $this->header(self::NOW), self::SECRET, self::NOW + 10);

        $this->addToAssertionCount(1);
    }

    public function testAcceptsWhenAnyOfSeveralSignaturesMatches(): void
    {
        $header = 't=' . self::NOW . ',v1=deadbeef,' . explode(',', $this->header(self::NOW))[1];

        (new SignatureVerifier())->verify(self::PAYLOAD, $header, self::SECRET, self::NOW);

        $this->addToAssertionCount(1);
    }

    public function testRejectsATamperedPayload(): void
    {
        $this->expectException(InvalidWebhookException::class);

        (new SignatureVerifier())->verify(
            str_replace('succeeded', 'canceled', self::PAYLOAD),
            $this->header(self::NOW),
            self::SECRET,
            self::NOW
        );
    }

    public function testRejectsAReplayOutsideTheTolerance(): void
    {
        $this->expectException(InvalidWebhookException::class);

        (new SignatureVerifier(300))->verify(self::PAYLOAD, $this->header(self::NOW), self::SECRET, self::NOW + 301);
    }

    public function testRejectsAMissingSecretOrHeader(): void
    {
        $verifier = new SignatureVerifier();
        foreach ([['', $this->header(self::NOW)], [self::SECRET, ''], [self::SECRET, 'v1=abc']] as [$secret, $header]) {
            try {
                $verifier->verify(self::PAYLOAD, $header, $secret, self::NOW);
                $this->fail('Expected the webhook to be rejected.');
            } catch (InvalidWebhookException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    private function header(int $timestamp): string
    {
        return sprintf('t=%d,v1=%s', $timestamp, hash_hmac('sha256', $timestamp . '.' . self::PAYLOAD, self::SECRET));
    }
}
