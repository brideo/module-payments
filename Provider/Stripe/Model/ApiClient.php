<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Model;

use GuzzleHttp\ClientFactory;
use GuzzleHttp\Exception\GuzzleException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Payment\Gateway\Http\ClientException;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Config\Config;

/**
 * Minimal Stripe REST client: form-encoded requests pinned to one API version, idempotency keys, and retries
 * of network failures, 409, 429 and 5xx responses that are safe to repeat (GET, or POST with an idempotency key),
 * the same rules as Stripe's own SDKs.
 */
class ApiClient
{
    private const BASE_URI = 'https://api.stripe.com/v1/';
    private const USER_AGENT = 'UpturnStudio-Payments/1.0 (Magento)';

    /**
     * @param ClientFactory $clientFactory
     * @param Config $config
     * @param Json $json
     * @param LoggerInterface $logger
     * @param int $maxNetworkRetries
     * @param int $retryDelayMs Base delay before a retry; doubled each time.
     */
    public function __construct(
        private readonly ClientFactory $clientFactory,
        private readonly Config $config,
        private readonly Json $json,
        private readonly LoggerInterface $logger,
        private readonly int $maxNetworkRetries = 2,
        private readonly int $retryDelayMs = 500
    ) {
    }

    /**
     * Send a request and return the decoded response.
     *
     * @param string $method GET or POST.
     * @param string $path Path below /v1/, e.g. payment_intents.
     * @param array $params Request parameters; nested arrays are encoded the way Stripe expects.
     * @param int|null $storeId Store whose API key is used.
     * @param string|null $idempotencyKey Makes a POST safe to retry.
     * @return array
     * @throws ApiException When Stripe answers with an error.
     * @throws ClientException When Stripe cannot be reached; the outcome of a POST is then unknown.
     * @throws LocalizedException When no API key is configured.
     */
    public function request(
        string $method,
        string $path,
        array $params = [],
        ?int $storeId = null,
        ?string $idempotencyKey = null
    ): array {
        $secretKey = $this->config->getSecretKey($storeId);
        if ($secretKey === '') {
            throw new LocalizedException(__('Stripe is not configured: the API key is missing.'));
        }
        $method = strtoupper($method);
        $options = $this->buildOptions($method, $params, $secretKey, $idempotencyKey);
        $retriable = $method === 'GET' || $idempotencyKey !== null;
        $client = $this->clientFactory->create(['config' => ['base_uri' => self::BASE_URI]]);

        for ($attempt = 0;; $attempt++) {
            $canRetry = $retriable && $attempt < $this->maxNetworkRetries;
            try {
                $response = $client->request($method, ltrim($path, '/'), $options);
            } catch (GuzzleException $e) {
                if ($canRetry) {
                    $this->pause($attempt);
                    continue;
                }
                $this->logger->error('Stripe request failed', ['path' => $path, 'exception' => $e]);
                throw new ClientException(
                    __('Could not reach Stripe. Please try again.'),
                    $e instanceof \Exception ? $e : null
                );
            }
            if ($canRetry && $this->shouldRetry($response)) {
                $this->pause($attempt);
                continue;
            }

            return $this->decode($response, $method, $path, $storeId);
        }
    }

    /**
     * Guzzle request options.
     *
     * @param string $method
     * @param array $params
     * @param string $secretKey
     * @param string|null $idempotencyKey
     * @return array
     */
    private function buildOptions(string $method, array $params, string $secretKey, ?string $idempotencyKey): array
    {
        $headers = [
            'Authorization' => 'Bearer ' . $secretKey,
            'Stripe-Version' => Config::API_VERSION,
            'User-Agent' => self::USER_AGENT,
        ];
        if ($idempotencyKey !== null && $method !== 'GET') {
            $headers['Idempotency-Key'] = $idempotencyKey;
        }
        $options = ['headers' => $headers, 'http_errors' => false, 'timeout' => 40, 'connect_timeout' => 10];
        $encoded = $this->encode($params);
        if ($method === 'GET') {
            $options['query'] = $encoded;
        } else {
            $options['headers']['Content-Type'] = 'application/x-www-form-urlencoded';
            $options['body'] = $encoded;
        }

        return $options;
    }

    /**
     * Form-encode parameters: booleans as true/false, nulls dropped, lists as key[0]=...
     *
     * @param array $params
     * @return string
     */
    private function encode(array $params): string
    {
        return http_build_query($this->normalise($params), '', '&', PHP_QUERY_RFC1738);
    }

    /**
     * Convert values to what Stripe's form encoding expects.
     *
     * @param array $params
     * @return array
     */
    private function normalise(array $params): array
    {
        $normalised = [];
        foreach ($params as $key => $value) {
            if ($value === null) {
                continue;
            }
            $normalised[$key] = match (true) {
                is_array($value) => $this->normalise($value),
                is_bool($value) => $value ? 'true' : 'false',
                default => $value,
            };
        }

        return $normalised;
    }

    /**
     * Whether a response is worth retrying, honouring Stripe's Stripe-Should-Retry header.
     *
     * @param ResponseInterface $response
     * @return bool
     */
    private function shouldRetry(ResponseInterface $response): bool
    {
        $hint = $response->getHeaderLine('Stripe-Should-Retry');
        if ($hint !== '') {
            return $hint === 'true';
        }
        $status = $response->getStatusCode();

        return $status === 409 || $status === 429 || $status >= 500;
    }

    /**
     * Wait before the next attempt.
     *
     * @param int $attempt
     * @return void
     */
    private function pause(int $attempt): void
    {
        if ($this->retryDelayMs > 0) {
            usleep(min(4000, $this->retryDelayMs * (2 ** $attempt)) * 1000);
        }
    }

    /**
     * Decode a response, turning Stripe errors into exceptions.
     *
     * @param ResponseInterface $response
     * @param string $method
     * @param string $path
     * @param int|null $storeId
     * @return array
     * @throws ApiException
     */
    private function decode(ResponseInterface $response, string $method, string $path, ?int $storeId): array
    {
        $status = $response->getStatusCode();
        try {
            $body = (array) $this->json->unserialize((string) $response->getBody());
        } catch (\InvalidArgumentException) {
            $body = [];
        }
        if ($this->config->isDebug($storeId)) {
            $this->logger->debug('Stripe request', [
                'method' => $method,
                'path' => $path,
                'status' => $status,
                'request_id' => $response->getHeaderLine('Request-Id'),
            ]);
        }
        if ($status >= 400 || isset($body['error'])) {
            $error = (array) ($body['error'] ?? []);
            // Stripe's message can name the API key or internal objects: log it, never show it.
            $this->logger->error('Stripe returned an error', [
                'method' => $method,
                'path' => $path,
                'status' => $status,
                'type' => $error['type'] ?? null,
                'code' => $error['code'] ?? null,
                'decline_code' => $error['decline_code'] ?? null,
                'message' => $error['message'] ?? null,
                'request_id' => $response->getHeaderLine('Request-Id'),
            ]);
            throw new ApiException(
                __('The payment could not be processed. Please try again or use a different payment method.'),
                $status,
                $error
            );
        }

        return $body;
    }
}
