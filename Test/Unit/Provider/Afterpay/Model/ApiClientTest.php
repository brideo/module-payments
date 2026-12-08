<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Test\Unit\Provider\Afterpay\Model;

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
use UpturnStudio\Payments\Provider\Afterpay\Gateway\Config\Config;
use UpturnStudio\Payments\Provider\Afterpay\Model\ApiClient;
use UpturnStudio\Payments\Provider\Afterpay\Model\ApiException;
use UpturnStudio\Payments\Provider\Afterpay\Model\UserAgentBuilder;

#[CoversClass(ApiClient::class)]
#[CoversClass(ApiException::class)]
class ApiClientTest extends TestCase
{
    private const BASE = 'https://global-api-sandbox.afterpay.com/';
    private const USER_AGENT = 'UpturnStudioPayments/1.0.0 (Mage-OS/2.4.9; PHP/8.4.0; Merchant/41800) https://shop.test/';

    /**
     * @var array<int, array{request: Request, options: array<string, mixed>}>
     */
    private array $history = [];

    public function testSendsJsonWithBasicAuthUserAgentAndTimeouts(): void
    {
        $client = $this->client([new Response(201, [], '{"id":"100101","status":"APPROVED"}')]);

        $result = $client->request('POST', 'v2/payments/auth', ['token' => 'tok_1', 'requestId' => 'r-1'], 1, true);

        $this->assertSame('100101', $result['id']);
        $request = $this->history[0]['request'];
        $this->assertSame(self::BASE . 'v2/payments/auth', (string) $request->getUri());
        $this->assertSame('Basic ' . base64_encode('41800:secret'), $request->getHeaderLine('Authorization'));
        $this->assertSame(self::USER_AGENT, $request->getHeaderLine('User-Agent'));
        $this->assertSame('application/json', $request->getHeaderLine('Content-Type'));
        $this->assertSame('application/json', $request->getHeaderLine('Accept'));
        $this->assertSame(['token' => 'tok_1', 'requestId' => 'r-1'], json_decode((string) $request->getBody(), true));
        $this->assertSame(10, $this->history[0]['options']['connect_timeout']);
        $this->assertSame(30, $this->history[0]['options']['timeout']);
    }

    public function testBackOfficeWritesUseAfterpaysLongerTimeout(): void
    {
        $client = $this->client([new Response(200, [], '{"id":"1","paymentState":"CAPTURED"}')]);

        $client->request('POST', 'v2/payments/100101/capture', ['requestId' => 'r'], null, true);

        $this->assertSame(70, $this->history[0]['options']['timeout']);
    }

    public function testRetriesAShopperPaymentCallOnlyOnce(): void
    {
        $client = $this->client([
            new ConnectException('timeout', new Request('POST', 'v2/payments/auth')),
            new ConnectException('timeout', new Request('POST', 'v2/payments/auth')),
            new Response(201, [], '{"id":"1"}'),
        ]);

        try {
            $client->request('POST', 'v2/payments/auth', ['token' => 't'], null, true);
            $this->fail('Expected a ClientException.');
        } catch (ClientException) {
            $this->assertCount(2, $this->history);
        }
        $this->assertSame(30, $this->history[1]['options']['timeout']);
    }

    public function testReversalByTokenIsAShopperPaymentCall(): void
    {
        $client = $this->client([new Response(204)]);

        $client->request('POST', 'v2/payments/token:abc/reversal', [], null, true);

        $this->assertSame(30, $this->history[0]['options']['timeout']);
    }

    public function testStartsNoRetryThatWouldRunPastTheBudget(): void
    {
        $stack = HandlerStack::create(new MockHandler([new Response(503), new Response(200, [], '{}')]));
        $stack->push(Middleware::history($this->history));
        $client = $this->clientWithStack($stack, 'secret', ['retryBudgetSeconds' => 10]);

        $this->expectException(ApiException::class);
        try {
            $client->request('GET', 'v2/payments/1');
        } finally {
            $this->assertCount(1, $this->history);
        }
    }

    public function testGetsUseTheShorterReadTimeoutAndSendNoBody(): void
    {
        $client = $this->client([new Response(200, [], '{"minimumAmount":{"amount":"1.00"}}')]);

        $client->request('GET', 'v2/configuration?include=publicid');

        $request = $this->history[0]['request'];
        $this->assertSame('include=publicid', $request->getUri()->getQuery());
        $this->assertSame('', (string) $request->getBody());
        $this->assertSame(20, $this->history[0]['options']['timeout']);
    }

    public function testReturnsAnEmptyArrayForNoContent(): void
    {
        $client = $this->client([new Response(204)]);

        $this->assertSame([], $client->request('POST', 'v2/payments/token:abc/reversal', [], null, true));
        $this->assertSame('{}', (string) $this->history[0]['request']->getBody());
    }

    public function testRetriesConflictsAndServerErrorsWhenIdempotent(): void
    {
        $client = $this->client([
            new Response(409, [], '{"errorCode":"conflict","httpStatusCode":409}'),
            new ConnectException('timeout', new Request('POST', 'v2/payments/1/refund')),
            new Response(201, [], '{"refundId":"r1"}'),
        ]);

        $result = $client->request('POST', 'v2/payments/1/refund', ['requestId' => 'same'], null, true);

        $this->assertSame('r1', $result['refundId']);
        $this->assertCount(3, $this->history);
        $this->assertSame(
            (string) $this->history[0]['request']->getBody(),
            (string) $this->history[2]['request']->getBody()
        );
    }

    public function testNeverRetriesAWriteThatIsNotIdempotent(): void
    {
        $client = $this->client([new Response(409, [], '{"errorCode":"conflict"}'), new Response(201, [], '{}')]);

        try {
            $client->request('POST', 'v2/checkouts', ['amount' => []]);
            $this->fail('Expected an ApiException.');
        } catch (ApiException $e) {
            $this->assertSame(409, $e->getHttpStatus());
            $this->assertSame('conflict', $e->getErrorCode());
        }
        $this->assertCount(1, $this->history);
    }

    public function testRetriesGetsAndGivesUpAfterTheMaximum(): void
    {
        $client = $this->client([new Response(503), new Response(503), new Response(503, [], '{"errorCode":"x"}')]);

        $this->expectException(ApiException::class);
        try {
            $client->request('GET', 'v2/payments/1');
        } finally {
            $this->assertCount(3, $this->history);
        }
    }

    public function testTurnsErrorsIntoApiExceptionsWithoutAfterpaysText(): void
    {
        $client = $this->client([new Response(422, [], (string) json_encode([
            'errorCode' => 'invalid_object',
            'errorId' => 'e1a2b3',
            'message' => 'merchant secret abc is wrong',
            'httpStatusCode' => 422,
        ]))]);

        try {
            $client->request('POST', 'v2/payments/capture', ['token' => 't'], null, true);
            $this->fail('Expected an ApiException.');
        } catch (ApiException $e) {
            $this->assertSame(422, $e->getHttpStatus());
            $this->assertSame('invalid_object', $e->getErrorCode());
            $this->assertSame('e1a2b3', $e->getErrorId());
            $this->assertStringNotContainsString('secret', $e->getMessage());
        }
    }

    public function testReportsADeclinedPaymentBodyAsDeclined(): void
    {
        $client = $this->client([new Response(402, [], '{"id":"1","status":"DECLINED","paymentState":"AUTH_DECLINED"}')]);

        try {
            $client->request('POST', 'v2/payments/auth', ['token' => 't'], null, true);
            $this->fail('Expected an ApiException.');
        } catch (ApiException $e) {
            $this->assertSame('declined', $e->getErrorCode());
        }
        $this->assertCount(1, $this->history);
    }

    public function testThrowsAClientExceptionWhenAfterpayCannotBeReached(): void
    {
        $client = $this->client([new ConnectException('down', new Request('POST', 'v2/checkouts'))]);

        $this->expectException(ClientException::class);
        $client->request('POST', 'v2/checkouts');
    }

    public function testRefusesToSendWithoutCredentials(): void
    {
        $client = $this->client([], '');

        $this->expectException(LocalizedException::class);
        $client->request('GET', 'v2/payments/1');
    }

    /**
     * @param array<int, Response|\Throwable> $responses
     */
    private function client(array $responses, string $secretKey = 'secret'): ApiClient
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($this->history));

        return $this->clientWithStack($stack, $secretKey);
    }

    /**
     * @param HandlerStack $stack
     * @param string $secretKey
     * @param array<string, int> $limits Named ApiClient timeout and retry arguments.
     */
    private function clientWithStack(HandlerStack $stack, string $secretKey, array $limits = []): ApiClient
    {
        $guzzle = new Client(['handler' => $stack, 'base_uri' => self::BASE]);
        $factory = $this->createStub(ClientFactory::class);
        $factory->method('create')->willReturn($guzzle);
        $config = $this->createConfiguredStub(Config::class, [
            'getMerchantId' => '41800',
            'getSecretKey' => $secretKey,
            'getApiBaseUrl' => self::BASE,
            'isDebug' => false,
        ]);
        $userAgent = $this->createConfiguredStub(UserAgentBuilder::class, ['build' => self::USER_AGENT]);

        return new ApiClient(
            $factory,
            $config,
            new Json(),
            $userAgent,
            new NullLogger(),
            2,
            0,
            ...$limits
        );
    }
}
