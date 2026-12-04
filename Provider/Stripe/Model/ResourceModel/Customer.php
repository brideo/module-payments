<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Model\ResourceModel;

use Magento\Framework\App\ResourceConnection;

/**
 * Stripe customer ID of each Magento customer, per Stripe account.
 */
class Customer
{
    public const TABLE = 'upturn_payments_stripe_customer';

    /**
     * @param ResourceConnection $resource
     */
    public function __construct(
        private readonly ResourceConnection $resource
    ) {
    }

    /**
     * Stripe customer ID of a Magento customer on an account, or null.
     *
     * @param int $customerId
     * @param string $accountKey
     * @return string|null
     */
    public function findStripeCustomerId(int $customerId, string $accountKey): ?string
    {
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->resource->getTableName(self::TABLE), ['stripe_customer_id'])
            ->where('customer_id = ?', $customerId)
            ->where('account_key = ?', $accountKey)
            ->limit(1);
        $value = $connection->fetchOne($select);

        return $value === false || $value === null ? null : (string) $value;
    }

    /**
     * Remember a Magento customer's Stripe customer ID; an existing link is kept.
     *
     * @param int $customerId
     * @param string $accountKey
     * @param string $stripeCustomerId
     * @return void
     */
    public function save(int $customerId, string $accountKey, string $stripeCustomerId): void
    {
        $this->resource->getConnection()->insertOnDuplicate(
            $this->resource->getTableName(self::TABLE),
            ['customer_id' => $customerId, 'account_key' => $accountKey, 'stripe_customer_id' => $stripeCustomerId],
            []
        );
    }
}
