<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Test\Unit\Model;

use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UpturnStudio\Payments\Model\PaymentStateManagement;
use UpturnStudio\Payments\Model\PaymentStateService;

#[CoversClass(PaymentStateManagement::class)]
class PaymentStateManagementTest extends TestCase
{
    public function testAnswersTheSameForAMissingOrderAndSomeoneElsesOrder(): void
    {
        $orderRepository = $this->createStub(OrderRepositoryInterface::class);
        $orderRepository->method('get')->willReturnCallback(function (int $id) {
            if ($id === 404) {
                throw new NoSuchEntityException(__('The entity that was requested doesn\'t exist.'));
            }

            return $this->createConfiguredStub(OrderInterface::class, ['getCustomerId' => 2]);
        });
        $service = new PaymentStateManagement($orderRepository, $this->createStub(PaymentStateService::class));

        $messages = [];
        foreach ([404, 7] as $orderId) {
            try {
                $service->get(1, $orderId);
                $this->fail('Expected the order to be refused.');
            } catch (NoSuchEntityException $e) {
                $messages[] = $e->getMessage();
            }
        }

        $this->assertSame($messages[0], $messages[1]);
    }
}
