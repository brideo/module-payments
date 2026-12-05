<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Controller\Express;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\QuoteIdMaskFactory;
use Magento\Quote\Model\QuoteIdToMaskedQuoteIdInterface;
use Magento\Quote\Model\ResourceModel\Quote\QuoteIdMask as QuoteIdMaskResource;
use Psr\Log\LoggerInterface;
use UpturnStudio\Payments\Model\CheckoutConfigManagement;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Config\Config;

/**
 * The session cart as the Express Checkout buttons need it: upturnpayments/express/cart.
 *
 * Product and cart pages are full-page cached and have no window.checkoutConfig, so the buttons ask here, when
 * the shopper clicks, which cart to pay for: a guest's masked cart ID (the same one the Luma checkout uses) or
 * "mine" for a logged-in customer, plus the amount in Stripe's minor units. Only the session's own cart is read.
 */
class Cart implements HttpGetActionInterface
{
    /**
     * @param CheckoutSession $checkoutSession
     * @param CheckoutConfigManagement $checkoutConfigManagement
     * @param QuoteIdToMaskedQuoteIdInterface $quoteIdToMaskedQuoteId
     * @param QuoteIdMaskFactory $quoteIdMaskFactory
     * @param QuoteIdMaskResource $quoteIdMaskResource
     * @param JsonFactory $jsonFactory
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly CheckoutSession $checkoutSession,
        private readonly CheckoutConfigManagement $checkoutConfigManagement,
        private readonly QuoteIdToMaskedQuoteIdInterface $quoteIdToMaskedQuoteId,
        private readonly QuoteIdMaskFactory $quoteIdMaskFactory,
        private readonly QuoteIdMaskResource $quoteIdMaskResource,
        private readonly JsonFactory $jsonFactory,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Describe the session cart.
     *
     * @return Json
     */
    public function execute(): Json
    {
        $result = $this->jsonFactory->create();
        $result->setHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0', true);

        try {
            $quote = $this->checkoutSession->getQuote();
            $quoteId = (int) $quote->getId();
            if ($quoteId <= 0 || (int) $quote->getItemsCount() === 0) {
                return $result->setData(['items_count' => 0]);
            }

            $config = $this->checkoutConfigManagement->getForCart($quote, Config::CODE);
            $isCustomer = (int) $quote->getCustomerId() > 0;

            return $result->setData([
                'items_count' => (int) $quote->getItemsCount(),
                'is_virtual' => (bool) $quote->getIsVirtual(),
                'logged_in' => $isCustomer,
                'cart_id' => $isCustomer ? null : $this->getMaskedId($quoteId),
                'amount_minor' => $config->getAmountMinor(),
                'currency' => $config->getCurrency(),
            ]);
        } catch (LocalizedException $e) {
            return $result->setHttpResponseCode(409)->setData(['message' => $e->getMessage()]);
        } catch (\Throwable $e) {
            $this->logger->error(
                'Upturn Payments could not describe the cart for Express Checkout',
                ['exception' => $e]
            );

            return $result->setHttpResponseCode(500)
                ->setData(['message' => (string) __('Express checkout is not available right now.')]);
        }
    }

    /**
     * The guest cart's masked ID, created the way Magento's guest cart API creates it when missing.
     *
     * @param int $quoteId
     * @return string
     */
    private function getMaskedId(int $quoteId): string
    {
        $maskedId = $this->quoteIdToMaskedQuoteId->execute($quoteId);
        if ($maskedId !== '') {
            return $maskedId;
        }
        $quoteIdMask = $this->quoteIdMaskFactory->create();
        $quoteIdMask->setQuoteId($quoteId);
        $this->quoteIdMaskResource->save($quoteIdMask);

        return (string) $quoteIdMask->getMaskedId();
    }
}
