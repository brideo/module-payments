<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Model;

use Magento\Customer\Api\CustomerRepositoryInterface;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Config\Config;
use UpturnStudio\Payments\Provider\Stripe\Model\ResourceModel\Customer as CustomerResource;

/**
 * Finds or creates the Stripe customer of a Magento customer, which saved cards are attached to.
 */
class CustomerResolver
{
    /**
     * @param CustomerResource $customerResource
     * @param CustomerRepositoryInterface $customerRepository
     * @param ApiClient $apiClient
     * @param Config $config
     */
    public function __construct(
        private readonly CustomerResource $customerResource,
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly ApiClient $apiClient,
        private readonly Config $config
    ) {
    }

    /**
     * Stripe customer ID of a Magento customer on the store's Stripe account, created on first use.
     *
     * @param int $customerId
     * @param int $storeId
     * @return string
     * @throws \Magento\Framework\Exception\LocalizedException
     * @throws \Magento\Payment\Gateway\Http\ClientException
     */
    public function getStripeCustomerId(int $customerId, int $storeId): string
    {
        $accountKey = $this->config->getAccountKey($storeId);
        $existing = $this->customerResource->findStripeCustomerId($customerId, $accountKey);
        if ($existing !== null) {
            return $existing;
        }
        $customer = $this->customerRepository->getById($customerId);
        $created = $this->apiClient->request(
            'POST',
            'customers',
            [
                'email' => $customer->getEmail(),
                'name' => trim($customer->getFirstname() . ' ' . $customer->getLastname()),
                'metadata' => ['magento_customer_id' => $customerId],
            ],
            $storeId,
            // Deterministic, so two simultaneous checkouts of one customer create one Stripe customer.
            sprintf('upturn-customer-%d-%s', $customerId, substr($accountKey, 0, 12))
        );
        $stripeCustomerId = (string) $created['id'];
        $this->customerResource->save($customerId, $accountKey, $stripeCustomerId);

        return $this->customerResource->findStripeCustomerId($customerId, $accountKey) ?? $stripeCustomerId;
    }
}
