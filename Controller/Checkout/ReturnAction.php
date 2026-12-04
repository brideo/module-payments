<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Controller\Checkout;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Message\ManagerInterface as MessageManagerInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use Psr\Log\LoggerInterface;
use UpturnStudio\Payments\Api\Data\PaymentStateInterface;
use UpturnStudio\Payments\Model\PaymentStateService;
use UpturnStudio\Payments\Model\ProviderPool;

/**
 * Where redirect-based payment methods (iDEAL, Klarna, bank redirects) send the shopper back to in the
 * Luma checkout: upturnpayments/checkout/return.
 *
 * The order comes from the checkout session, never from the query string, so a shopper can only
 * settle their own last order. Stripe's ?payment_intent= parameters are ignored: the payment
 * state is re-read from Stripe.
 */
class ReturnAction implements HttpGetActionInterface
{
    private const SETTLED = [
        PaymentStateInterface::STATUS_SUCCEEDED,
        PaymentStateInterface::STATUS_AUTHORIZED,
        PaymentStateInterface::STATUS_PROCESSING,
    ];

    /**
     * @param CheckoutSession $checkoutSession
     * @param OrderRepositoryInterface $orderRepository
     * @param ProviderPool $providerPool
     * @param PaymentStateService $paymentStateService
     * @param RedirectFactory $redirectFactory
     * @param MessageManagerInterface $messageManager
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly CheckoutSession $checkoutSession,
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly ProviderPool $providerPool,
        private readonly PaymentStateService $paymentStateService,
        private readonly RedirectFactory $redirectFactory,
        private readonly MessageManagerInterface $messageManager,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Settle the session's last order and send the shopper to the success page or back to the cart.
     *
     * @return Redirect
     */
    public function execute(): Redirect
    {
        $redirect = $this->redirectFactory->create();
        $orderId = (int) $this->checkoutSession->getLastOrderId();
        if ($orderId <= 0) {
            return $redirect->setPath('checkout/cart');
        }

        try {
            $order = $this->orderRepository->get($orderId);
            if ($this->providerPool->findByMethodCode((string) $order->getPayment()?->getMethod()) === null) {
                return $redirect->setPath('checkout/cart');
            }
            $state = $this->paymentStateService->confirm($order);
        } catch (\Throwable $e) {
            $this->logger->error('Upturn Payments could not settle a returning shopper\'s order', [
                'order_id' => $orderId,
                'exception' => $e,
            ]);
            $this->messageManager->addErrorMessage(
                __('We could not confirm your payment. Please check your email or contact us before trying again.')
            );
            return $redirect->setPath('checkout/cart');
        }

        if (in_array($state->getStatus(), self::SETTLED, true)) {
            return $redirect->setPath('checkout/onepage/success');
        }

        $this->messageManager->addErrorMessage(
            $state->getMessage()
                ?: __('The payment was not completed. Please try again or use a different payment method.')
        );

        return $redirect->setPath('checkout/cart');
    }
}
