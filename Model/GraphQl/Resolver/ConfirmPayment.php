<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Model\GraphQl\Resolver;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Exception\GraphQlInputException;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;
use UpturnStudio\Payments\Model\GraphQl\CartOrderProvider;
use UpturnStudio\Payments\Model\GraphQl\OutputFormatter;
use UpturnStudio\Payments\Model\PaymentStateService;

/**
 * Mutation.upturnConfirmPayment(input: {cart_id})
 */
class ConfirmPayment implements ResolverInterface
{
    /**
     * @param CartOrderProvider $cartOrderProvider
     * @param PaymentStateService $paymentStateService
     * @param OutputFormatter $outputFormatter
     */
    public function __construct(
        private readonly CartOrderProvider $cartOrderProvider,
        private readonly PaymentStateService $paymentStateService,
        private readonly OutputFormatter $outputFormatter
    ) {
    }

    /**
     * @inheritdoc
     */
    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null)
    {
        $cartId = trim((string) ($args['input']['cart_id'] ?? ''));
        if ($cartId === '') {
            throw new GraphQlInputException(__('"cart_id" is required.'));
        }
        $order = $this->cartOrderProvider->get($cartId, $context);
        try {
            $state = $this->paymentStateService->confirm($order);

            return ['payment_state' => $this->outputFormatter->formatState($state)];
        } catch (LocalizedException $e) {
            throw new GraphQlInputException(__($e->getMessage()), $e);
        }
    }
}
