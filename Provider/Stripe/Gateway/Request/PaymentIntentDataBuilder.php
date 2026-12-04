<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Gateway\Request;

use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Payment\Gateway\Request\BuilderInterface;
use Magento\Sales\Model\Order\Payment;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Config\Config;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Http\TransferFactory;
use UpturnStudio\Payments\Provider\Stripe\Model\AmountConverter;

/**
 * Creates and confirms a PaymentIntent for the order. The amount always comes from the order, never from the
 * storefront, so a tampered client cannot change what is charged.
 */
class PaymentIntentDataBuilder implements BuilderInterface
{
    /**
     * @param AmountConverter $amountConverter
     * @param Config $config
     * @param string $captureMethod "automatic" for sales, "manual" for authorisations.
     */
    public function __construct(
        private readonly AmountConverter $amountConverter,
        private readonly Config $config,
        private readonly string $captureMethod = 'automatic'
    ) {
    }

    /**
     * @inheritdoc
     */
    public function build(array $buildSubject)
    {
        $paymentDO = SubjectReader::readPayment($buildSubject);
        $order = $paymentDO->getOrder();
        $storeId = (int) $order->getStoreId();
        $currency = (string) $order->getCurrencyCode();
        $payment = $paymentDO->getPayment();
        $quoteId = $payment instanceof Payment ? (int) $payment->getOrder()->getQuoteId() : 0;

        $request = [
            TransferFactory::METHOD => 'POST',
            TransferFactory::PATH => 'payment_intents',
            TransferFactory::STORE_ID => $storeId,
            'amount' => $this->amountConverter->toMinor((float) SubjectReader::readAmount($buildSubject), $currency),
            'currency' => strtolower($currency),
            'capture_method' => $this->captureMethod,
            'confirm' => true,
            'description' => (string) __('Order #%1', $order->getOrderIncrementId()),
            'metadata' => [
                'order_increment_id' => $order->getOrderIncrementId(),
                'quote_id' => $quoteId ?: null,
                'store_id' => $storeId,
                'magento_customer_id' => $order->getCustomerId() ?: null,
            ],
            'expand' => ['payment_method', 'latest_charge'],
        ];
        $suffix = $this->config->getStatementDescriptorSuffix($storeId);
        if ($suffix !== '') {
            $request['statement_descriptor_suffix'] = $suffix;
        }
        $shipping = $this->buildShipping($order->getShippingAddress());
        if ($shipping !== null) {
            $request['shipping'] = $shipping;
        }

        return $request;
    }

    /**
     * Shipping details, which Stripe Radar uses for fraud scoring.
     *
     * @param \Magento\Payment\Gateway\Data\AddressAdapterInterface|null $address
     * @return array|null
     */
    private function buildShipping($address): ?array
    {
        if ($address === null || (string) $address->getCountryId() === '') {
            return null;
        }

        return [
            'name' => trim($address->getFirstname() . ' ' . $address->getLastname()),
            'phone' => $address->getTelephone() ?: null,
            'address' => [
                'line1' => $address->getStreetLine1() ?: null,
                'line2' => $address->getStreetLine2() ?: null,
                'city' => $address->getCity() ?: null,
                'state' => $address->getRegionCode() ?: null,
                'postal_code' => $address->getPostcode() ?: null,
                'country' => $address->getCountryId(),
            ],
        ];
    }
}
