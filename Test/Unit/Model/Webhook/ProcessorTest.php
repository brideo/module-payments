<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Test\Unit\Model\Webhook;

use Magento\Framework\Exception\NoSuchEntityException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use UpturnStudio\Payments\Api\ProviderInterface;
use UpturnStudio\Payments\Api\WebhookHandlerInterface;
use UpturnStudio\Payments\Exception\InvalidWebhookException;
use UpturnStudio\Payments\Model\ProviderPool;
use UpturnStudio\Payments\Model\ResourceModel\WebhookEvent;
use UpturnStudio\Payments\Model\Webhook\Event;
use UpturnStudio\Payments\Model\Webhook\Processor;

#[CoversClass(Processor::class)]
#[CoversClass(ProviderPool::class)]
class ProcessorTest extends TestCase
{
    public function testProcessesANewEventAndMarksItProcessed(): void
    {
        $handler = $this->createMock(WebhookHandlerInterface::class);
        $handler->method('parse')->willReturn($this->event());
        $handler->expects($this->once())->method('process');
        $webhookEvent = $this->createMock(WebhookEvent::class);
        $webhookEvent->expects($this->once())->method('claim')
            ->with('stripe', 'evt_1', 'payment_intent.succeeded')->willReturn(true);
        $webhookEvent->expects($this->once())->method('markProcessed')->with('stripe', 'evt_1');

        $this->processor($handler, $webhookEvent)->process('stripe', '{}', [], 1);
    }

    public function testSkipsAnEventAlreadyProcessed(): void
    {
        $handler = $this->createMock(WebhookHandlerInterface::class);
        $handler->method('parse')->willReturn($this->event());
        $handler->expects($this->never())->method('process');
        $webhookEvent = $this->createStub(WebhookEvent::class);
        $webhookEvent->method('claim')->willReturn(false);

        $this->processor($handler, $webhookEvent)->process('stripe', '{}', [], 1);
    }

    public function testMarksAFailedEventAndRethrowsSoTheProviderRetries(): void
    {
        $handler = $this->createStub(WebhookHandlerInterface::class);
        $handler->method('parse')->willReturn($this->event());
        $handler->method('process')->willThrowException(new \RuntimeException('database gone'));
        $webhookEvent = $this->createMock(WebhookEvent::class);
        $webhookEvent->method('claim')->willReturn(true);
        $webhookEvent->expects($this->once())->method('markFailed')->with('stripe', 'evt_1', 'database gone');
        $webhookEvent->expects($this->never())->method('markProcessed');

        $this->expectException(\RuntimeException::class);
        $this->processor($handler, $webhookEvent)->process('stripe', '{}', [], 1);
    }

    public function testRecordsNothingForAnUnverifiedCall(): void
    {
        $handler = $this->createStub(WebhookHandlerInterface::class);
        $handler->method('parse')->willThrowException(new InvalidWebhookException(__('bad signature')));
        $webhookEvent = $this->createMock(WebhookEvent::class);
        $webhookEvent->expects($this->never())->method('claim');

        $this->expectException(InvalidWebhookException::class);
        $this->processor($handler, $webhookEvent)->process('stripe', '{}', [], 1);
    }

    public function testRejectsAnUnknownProvider(): void
    {
        $processor = $this->processor(
            $this->createStub(WebhookHandlerInterface::class),
            $this->createStub(WebhookEvent::class)
        );

        $this->expectException(NoSuchEntityException::class);
        $processor->process('adyen', '{}', [], 1);
    }

    private function processor(WebhookHandlerInterface $handler, WebhookEvent $webhookEvent): Processor
    {
        $provider = $this->createConfiguredStub(ProviderInterface::class, [
            'getCode' => 'stripe',
            'getWebhookHandler' => $handler,
        ]);

        return new Processor(new ProviderPool(['stripe' => $provider]), $webhookEvent, new NullLogger());
    }

    private function event(): Event
    {
        return new Event('evt_1', 'payment_intent.succeeded', 1, []);
    }
}
