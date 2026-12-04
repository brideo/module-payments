<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Gateway\Http;

use Magento\Payment\Gateway\Http\TransferBuilder;
use Magento\Payment\Gateway\Http\TransferFactoryInterface;
use Magento\Payment\Gateway\Http\TransferInterface;

/**
 * Turns a built request into a transfer. Builders put the HTTP method, path, store and idempotency key under the
 * reserved keys below; everything else is the request body.
 */
class TransferFactory implements TransferFactoryInterface
{
    public const METHOD = '__method';
    public const PATH = '__path';
    public const STORE_ID = '__store_id';
    public const IDEMPOTENCY_KEY = '__idempotency_key';

    /**
     * @param TransferBuilder $transferBuilder
     */
    public function __construct(
        private readonly TransferBuilder $transferBuilder
    ) {
    }

    /**
     * @inheritdoc
     */
    public function create(array $request): TransferInterface
    {
        $method = (string) ($request[self::METHOD] ?? 'POST');
        $path = (string) ($request[self::PATH] ?? '');
        $storeId = isset($request[self::STORE_ID]) ? (int) $request[self::STORE_ID] : null;
        $idempotencyKey = $request[self::IDEMPOTENCY_KEY] ?? null;
        unset($request[self::METHOD], $request[self::PATH], $request[self::STORE_ID], $request[self::IDEMPOTENCY_KEY]);

        return $this->transferBuilder
            ->setMethod($method)
            ->setUri($path)
            ->setBody($request)
            ->setHeaders($idempotencyKey === null ? [] : ['Idempotency-Key' => (string) $idempotencyKey])
            ->setClientConfig(['store_id' => $storeId])
            ->build();
    }
}
