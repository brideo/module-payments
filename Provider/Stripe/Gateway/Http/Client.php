<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Gateway\Http;

use Magento\Payment\Gateway\Http\ClientInterface;
use Magento\Payment\Gateway\Http\TransferInterface;
use UpturnStudio\Payments\Provider\Stripe\Model\ApiClient;
use UpturnStudio\Payments\Provider\Stripe\Model\ApiException;

/**
 * Gateway client: sends a transfer to Stripe. Error answers come back as ['error' => ...] for the validator to
 * classify; unreachable Stripe is thrown, because the outcome is unknown.
 */
class Client implements ClientInterface
{
    /**
     * @param ApiClient $apiClient
     */
    public function __construct(
        private readonly ApiClient $apiClient
    ) {
    }

    /**
     * @inheritdoc
     */
    public function placeRequest(TransferInterface $transferObject)
    {
        $storeId = $transferObject->getClientConfig()['store_id'] ?? null;
        try {
            return $this->apiClient->request(
                $transferObject->getMethod(),
                $transferObject->getUri(),
                (array) $transferObject->getBody(),
                $storeId === null ? null : (int) $storeId,
                $transferObject->getHeaders()['Idempotency-Key'] ?? null
            );
        } catch (ApiException $e) {
            return ['error' => $e->getError() + ['http_status' => $e->getHttpStatus()]];
        }
    }
}
