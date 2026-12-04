<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Test\Unit\Provider\Stripe\Model;

use GuzzleHttp\Client;
use GuzzleHttp\ClientFactory;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Payment\Gateway\Http\ClientException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Config\Config;
use UpturnStudio\Payments\Provider\Stripe\Model\ApiClient;
use UpturnStudio\Payments\Provider\Stripe\Model\ApiException;

#[CoversClass(ApiClient::class)]
class ApiClientTest extends TestCase
{
    /**
     * @var array<int, array{request: Request}>
     */
    private array $history = [];

    public function testPostsFormEncodedParametersPinnedToTheApiVersion(): void
    {
        $client = $this->client([new Response(200, [], '{"id":"pi_1","status":"succeeded"}')]);

        $result = $client->request(
            'POST',
            'payment_intents',
            ['amount' => 1999, 'confirm' => true, 'expand' => ['payment_method'], 'customer' => null],
            1,
            'key-1'
        );

        $this->assertSame('pi_1', $result['id']);
        $request = $this->history[0]['request'];
        $this->assertSame('https://api.stripe.com/v1/payment_intents', (string) $request->getUri());
        $this->assertSame('Bearer rk_test_123', $request->getHeaderLine('Authorization'));
        $this->assertSame(Config::API_VERSION, $request->getHeaderLine('Stripe-Version'));
        $this->assertSame('key-1', $request->getHeaderLine('Idempotency-Key'));
        parse_str((string) $request->getBody(), $body);
        $this->assertSame(['amount' => '1999', 'confirm' => 'true', 'expand' => ['payment_method']], $body);
    }

    public function testSendsGetParametersInTheQueryString(): void
    {
        $client = $this->client([new Response(200, [], '{"id":"pi_1"}')]);

        $client->request('GET', 'payment_intents/pi_1', ['expand' => ['latest_charge']]);

        $this->assertSame('expand%5B0%5D=latest_charge', $this->history[0]['request']->getUri()->getQuery());
        $this->assertSame('', $this->history[0]['request']->getHeaderLine('Idempotency-Key'));
    }

    public function testRetriesServerErrorsWhenTheRequestHasAnIdempotencyKey(): void
    {
        $client = $this->client([
            new Response(500, [], '{"error":{"type":"api_error"}}'),
            new ConnectException('timeout', new Request('POST', 'refunds')),
            new Response(200, [], '{"id":"re_1"}'),
        ]);

        $this->assertSame('re_1', $client->request('POST', 'refunds', [], null, 'key-2')['id']);
        $this->assertCount(3, $this->history);
        $this->assertSame('key-2', $this->history[2]['request']->getHeaderLine('Idempotency-Key'));
    }

    public function testNeverRetriesAPostWithoutAnIdempotencyKey(): void
    {
        $client = $this->client([new Response(503, [], '{}'), new Response(200, [], '{"id":"x"}')]);

        $this->expectException(ApiException::class);
        try {
            $client->request('POST', 'customers');
        } finally {
            $this->assertCount(1, $this->history);
        }
    }

    public function testHonoursStripeShouldRetryFalse(): void
    {
        $client = $this->client([new Response(409, ['Stripe-Should-Retry' => 'false'], '{"error":{"code":"lock_timeout"}}')]);

        $this->expectException(ApiException::class);
        $client->request('POST', 'payment_intents', [], null, 'key-3');
    }

    public function testTurnsCardErrorsIntoApiExceptionsWithTheDeclineCode(): void
    {
        $client = $this->client([new Response(402, [], (string) json_encode(['error' => [
            'type' => 'card_error',
            'code' => 'card_declined',
            'decline_code' => 'insufficient_funds',
            'message' => 'Your card has insufficient funds.',
        ]]))]);

        try {
            $client->request('POST', 'payment_intents', [], null, 'key-4');
            $this->fail('Expected an ApiException.');
        } catch (ApiException $e) {
            $this->assertSame(402, $e->getHttpStatus());
            $this->assertSame('card_error', $e->getErrorType());
            $this->assertSame('insufficient_funds', $e->getErrorCode());
        }
    }

    public function testNeverPutsStripesErrorTextInTheCustomerFacingMessage(): void
    {
        $client = $this->client([new Response(401, [], (string) json_encode(['error' => [
            'type' => 'invalid_request_error',
            'message' => 'Invalid API Key provided: rk_test_****1234',
        ]]))]);

        try {
            $client->request('GET', 'payment_intents/pi_1');
            $this->fail('Expected an ApiException.');
        } catch (ApiException $e) {
            $this->assertStringNotContainsString('rk_test', $e->getMessage());
            $this->assertStringNotContainsString('Invalid API Key', $e->getMessage());
            $this->assertSame('invalid_request_error', $e->getErrorType());
        }
    }

    public function testThrowsAClientExceptionWhenStripeCannotBeReached(): void
    {
        $client = $this->client([new ConnectException('down', new Request('POST', 'payment_intents'))]);

        $this->expectException(ClientException::class);
        $client->request('POST', 'payment_intents');
    }

    public function testRefusesToSendWithoutAnApiKey(): void
    {
        $client = $this->client([], '');

        $this->expectException(LocalizedException::class);
        $client->request('GET', 'payment_intents/pi_1');
    }

    /**
     * @param array<int, Response|\Throwable> $responses
     */
    private function client(array $responses, string $secretKey = 'rk_test_123'): ApiClient
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));
        $guzzle = new Client(['handler' => $stack, 'base_uri' => 'https://api.stripe.com/v1/']);
        $factory = $this->createStub(ClientFactory::class);
        $factory->method('create')->willReturn($guzzle);
        $config = $this->createConfiguredStub(Config::class, ['getSecretKey' => $secretKey, 'isDebug' => false]);

        return new ApiClient($factory, $config, new Json(), new NullLogger(), 2, 0);
    }
}
