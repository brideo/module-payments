<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Api\Data\CartInterface;
use UpturnStudio\Payments\Api\CheckoutConfigManagementInterface;
use UpturnStudio\Payments\Api\Data\CheckoutConfigInterface;

/**
 * Payment form configuration for an active cart.
 */
class CheckoutConfigManagement implements CheckoutConfigManagementInterface
{
    /**
     * @param CartRepositoryInterface $cartRepository
     * @param ProviderPool $providerPool
     */
    public function __construct(
        private readonly CartRepositoryInterface $cartRepository,
        private readonly ProviderPool $providerPool
    ) {
    }

    /**
     * @inheritdoc
     */
    public function get(int $cartId, string $methodCode): CheckoutConfigInterface
    {
        return $this->getForCart($this->cartRepository->getActive($cartId), $methodCode);
    }

    /**
     * Configuration of a provider's payment form for a loaded cart.
     *
     * @param CartInterface $quote
     * @param string $methodCode
     * @return CheckoutConfigInterface
     * @throws LocalizedException
     */
    public function getForCart(CartInterface $quote, string $methodCode): CheckoutConfigInterface
    {
        $provider = $this->providerPool->getByMethodCode($methodCode);
        if (!$provider->isActive((int) $quote->getStoreId())) {
            throw new LocalizedException(__('The "%1" payment method is not available.', $methodCode));
        }

        return $provider->getCheckoutConfig($quote, $methodCode);
    }
}
