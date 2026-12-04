<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Model\GraphQl\Resolver;

use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Psr\Log\LoggerInterface;
use UpturnStudio\Payments\Model\GraphQl\OutputFormatter;
use UpturnStudio\Payments\Model\OrderLocator;
use UpturnStudio\Payments\Model\PaymentStateService;
use UpturnStudio\Payments\Model\ProviderPool;

/**
 * PlaceOrderOutput.upturn_payment: the payment state of the order placeOrder just created, so the storefront
 * learns in the same response whether 3-D Secure is needed. Null for other payment methods, and never an error
 * that would hide the placed order.
 */
class PlaceOrderPaymentState implements ResolverInterface
{
    /**
     * @param OrderLocator $orderLocator
     * @param ProviderPool $providerPool
     * @param PaymentStateService $paymentStateService
     * @param OutputFormatter $outputFormatter
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly OrderLocator $orderLocator,
        private readonly ProviderPool $providerPool,
        private readonly PaymentStateService $paymentStateService,
        private readonly OutputFormatter $outputFormatter,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritdoc
     */
    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null)
    {
        $orderNumber = (string) ($value['order']['order_number'] ?? '');
        $storeId = (int) $context->getExtensionAttributes()->getStore()->getId();
        $order = $this->orderLocator->getByIncrementId($orderNumber, $storeId);
        $methodCode = (string) $order?->getPayment()?->getMethod();
        if ($order === null || $this->providerPool->findByMethodCode($methodCode) === null) {
            return null;
        }
        try {
            return $this->outputFormatter->formatState($this->paymentStateService->resolve($order));
        } catch (\Throwable $e) {
            $this->logger->error('Upturn Payments could not describe a placed order', [
                'order' => $orderNumber,
                'exception' => $e,
            ]);

            return null;
        }
    }
}
