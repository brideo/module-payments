<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Afterpay\Model;

use GuzzleHttp\ClientFactory;
use GuzzleHttp\Exception\GuzzleException;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Payment\Gateway\Http\ClientException;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;
use UpturnStudio\Payments\Provider\Afterpay\Gateway\Config\Config;

/**
 * Afterpay Online API v2 client: JSON bodies, HTTP Basic auth (merchant ID and secret key), the User-Agent
 * Afterpay requires, and timeouts: 10 s to connect, 20 s for a GET, 70 s (Afterpay's documented maximum) for a
 * back-office write such as a capture, refund or void, and a shorter 30 s for the payment calls a shopper waits on
 * at order placement (auth, immediate capture and reversal by token).
 *
 * Network failures, 409 conflict ("resource is locked") and 5xx answers are retried with exponential backoff, but
 * only when repeating the request is safe: GETs, and writes Afterpay de-duplicates (by token or requestId). Shopper
 * payment calls are retried at most once, and no retry starts that could run past the retry budget, so a request
 * stays within web server and PHP time limits.
 */
class ApiClient
{
    /** Payment calls made while the shopper waits for the order to be placed. */
    private const INTERACTIVE_PATH_PATTERN = '#^v2/payments/(auth|capture|token:[^/]+/reversal)$#';

    /**
     * @param ClientFactory $clientFactory
     * @param Config $config
     * @param Json $json
     * @param UserAgentBuilder $userAgentBuilder
     * @param LoggerInterface $logger
     * @param int $maxNetworkRetries Retries of a GET or back-office write.
     * @param int $retryDelayMs Base delay before a retry; doubled each time.
     * @param int $connectTimeout Seconds to connect.
     * @param int $getTimeout Seconds for a whole GET.
     * @param int $writeTimeout Seconds for a whole back-office write (capture, refund, void).
     * @param int $paymentTimeout Seconds for a whole shopper payment call (auth, immediate capture, reversal).
     * @param int $paymentMaxRetries Retries of a shopper payment call.
     * @param int $retryBudgetSeconds No retry starts unless it can finish within this many seconds of the first try.
     */
    public function __construct(
        private readonly ClientFactory $clientFactory,
        private readonly Config $config,
        private readonly Json $json,
        private readonly UserAgentBuilder $userAgentBuilder,
        private readonly LoggerInterface $logger,
        private readonly int $maxNetworkRetries = 2,
        private readonly int $retryDelayMs = 500,
        private readonly int $connectTimeout = 10,
        private readonly int $getTimeout = 20,
        private readonly int $writeTimeout = 70,
        private readonly int $paymentTimeout = 30,
        private readonly int $paymentMaxRetries = 1,
        private readonly int $retryBudgetSeconds = 150
    ) {
    }

    /**
     * Send a request and return the decoded response ([] for 204 No Content).
     *
     * @param string $method GET or POST.
     * @param string $path Path below the API host, e.g. v2/payments/auth or v2/configuration?include=publicid.
     * @param array<string,mixed> $body JSON body of a write.
     * @param int|null $storeId Store whose credentials are used.
     * @param bool $idempotent Whether Afterpay de-duplicates this write, so it is safe to retry.
     * @return array<string, mixed>
     * @throws ApiException When Afterpay answers with an error or a decline.
     * @throws ClientException When Afterpay cannot be reached; the outcome of a write is then unknown.
     * @throws LocalizedException When the credentials are missing.
     */
    public function request(
        string $method,
        string $path,
        array $body = [],
        ?int $storeId = null,
        bool $idempotent = false
    ): array {
        $merchantId = $this->config->getMerchantId($storeId);
        $secretKey = $this->config->getSecretKey($storeId);
        if ($merchantId === '' || $secretKey === '') {
            throw new LocalizedException(__('Afterpay is not configured: the merchant ID or secret key is missing.'));
        }
        $method = strtoupper($method);
        $path = ltrim($path, '/');
        $interactive = $method !== 'GET' && preg_match(self::INTERACTIVE_PATH_PATTERN, $path) === 1;
        $timeout = match (true) {
            $method === 'GET' => $this->getTimeout,
            $interactive => $this->paymentTimeout,
            default => $this->writeTimeout,
        };
        $maxRetries = $method === 'GET' || $idempotent
            ? ($interactive ? min($this->paymentMaxRetries, $this->maxNetworkRetries) : $this->maxNetworkRetries)
            : 0;
        $options = $this->buildOptions($method, $body, $merchantId, $secretKey, $storeId, $timeout);
        $client = $this->clientFactory->create(['config' => ['base_uri' => $this->config->getApiBaseUrl($storeId)]]);
        $started = microtime(true);

        for ($attempt = 0;; $attempt++) {
            try {
                $response = $client->request($method, $path, $options);
            } catch (GuzzleException $e) {
                if ($this->canRetry($attempt, $maxRetries, $started, $timeout)) {
                    $this->pause($attempt);
                    continue;
                }
                $this->logger->error('Afterpay request failed', [
                    'method' => $method,
                    'path' => $path,
                    'exception' => $e->getMessage(),
                ]);
                throw new ClientException(
                    __('Could not reach Afterpay. Please try again.'),
                    $e instanceof \Exception ? $e : null
                );
            }
            if ($this->shouldRetry($response) && $this->canRetry($attempt, $maxRetries, $started, $timeout)) {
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
     * @param array<string,mixed> $body
     * @param string $merchantId
     * @param string $secretKey
     * @param int|null $storeId
     * @param int $timeout Seconds for the whole request.
     * @return array<string, mixed>
     */
    private function buildOptions(
        string $method,
        array $body,
        #[\SensitiveParameter] string $merchantId,
        #[\SensitiveParameter] string $secretKey,
        ?int $storeId,
        int $timeout
    ): array {
        $options = [
            'auth' => [$merchantId, $secretKey],
            'headers' => [
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
                'User-Agent' => $this->userAgentBuilder->build($storeId),
            ],
            'http_errors' => false,
            'connect_timeout' => $this->connectTimeout,
            'timeout' => $timeout,
        ];
        if ($method !== 'GET') {
            $options['body'] = $body === [] ? '{}' : $this->json->serialize($body);
        }

        return $options;
    }

    /**
     * Whether another attempt is allowed and could finish within the retry budget.
     *
     * @param int $attempt Zero-based number of the attempt that just failed.
     * @param int $maxRetries
     * @param float $started When the first attempt started (microtime).
     * @param int $timeout Seconds the next attempt may take.
     * @return bool
     */
    private function canRetry(int $attempt, int $maxRetries, float $started, int $timeout): bool
    {
        return $attempt < $maxRetries && microtime(true) - $started + $timeout <= $this->retryBudgetSeconds;
    }

    /**
     * Whether an answer is worth retrying: 409 (another write holds the order's lock) or a server error.
     *
     * @param ResponseInterface $response
     * @return bool
     */
    private function shouldRetry(ResponseInterface $response): bool
    {
        $status = $response->getStatusCode();

        return $status === 409 || $status >= 500;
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
     * Decode an answer, turning Afterpay errors and declines into exceptions.
     *
     * @param ResponseInterface $response
     * @param string $method
     * @param string $path
     * @param int|null $storeId
     * @return array<string, mixed>
     * @throws ApiException
     */
    private function decode(ResponseInterface $response, string $method, string $path, ?int $storeId): array
    {
        $status = $response->getStatusCode();
        $raw = (string) $response->getBody();
        try {
            $body = $raw === '' ? [] : (array) $this->json->unserialize($raw);
        } catch (\InvalidArgumentException) {
            $body = [];
        }
        if ($this->config->isDebug($storeId)) {
            // Path and status only: bodies carry the shopper's name, address and contact details.
            $this->logger->debug('Afterpay request', ['method' => $method, 'path' => $path, 'status' => $status]);
        }
        if ($status >= 400) {
            $exception = new ApiException(
                __('The payment could not be processed. Please try again or use a different payment method.'),
                $status,
                $body
            );
            $this->logger->error('Afterpay returned an error', [
                'method' => $method,
                'path' => $path,
                'status' => $status,
                'error_code' => $exception->getErrorCode(),
                'error_id' => $exception->getErrorId(),
            ]);
            throw $exception;
        }

        return $body;
    }
}
