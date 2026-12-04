<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Model\GraphQl\Resolver;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Exception\GraphQlNoSuchEntityException;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use Magento\QuoteGraphQl\Model\Cart\GetCartForUser;
use UpturnStudio\Payments\Model\CheckoutConfigManagement;
use UpturnStudio\Payments\Model\GraphQl\OutputFormatter;

/**
 * Query.upturnPaymentConfig(cart_id, payment_method_code)
 */
class PaymentConfig implements ResolverInterface
{
    /**
     * @param GetCartForUser $getCartForUser
     * @param CheckoutConfigManagement $checkoutConfigManagement
     * @param OutputFormatter $outputFormatter
     */
    public function __construct(
        private readonly GetCartForUser $getCartForUser,
        private readonly CheckoutConfigManagement $checkoutConfigManagement,
        private readonly OutputFormatter $outputFormatter
    ) {
    }

    /**
     * @inheritdoc
     */
    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null)
    {
        $cartId = trim((string) ($args['cart_id'] ?? ''));
        $methodCode = trim((string) ($args['payment_method_code'] ?? ''));
        if ($cartId === '' || $methodCode === '') {
            throw new GraphQlInputException(__('"cart_id" and "payment_method_code" are required.'));
        }
        $cart = $this->getCartForUser->execute(
            $cartId,
            $context->getUserId(),
            (int) $context->getExtensionAttributes()->getStore()->getId()
        );
        try {
            return $this->outputFormatter->formatConfig(
                $this->checkoutConfigManagement->getForCart($cart, $methodCode)
            );
        } catch (NoSuchEntityException $e) {
            throw new GraphQlNoSuchEntityException(__($e->getMessage()), $e);
        } catch (LocalizedException $e) {
            throw new GraphQlInputException(__($e->getMessage()), $e);
        }
    }
}
