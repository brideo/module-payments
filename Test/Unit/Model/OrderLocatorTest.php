<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Test\Unit\Model;

use Magento\Framework\Api\SearchCriteria;
use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\Api\SortOrder;
use Magento\Framework\Api\SortOrderBuilder;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\Data\OrderSearchResultInterface;
use Magento\Sales\Api\OrderRepositoryInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UpturnStudio\Payments\Model\OrderLocator;

#[CoversClass(OrderLocator::class)]
class OrderLocatorTest extends TestCase
{
    public function testReturnsTheNewestOrderOfACartReusedAfterAFailedPayment(): void
    {
        $newest = $this->createStub(OrderInterface::class);
        $sortOrderBuilder = $this->createStub(SortOrderBuilder::class);
        $sortOrderBuilder->method('setField')->willReturnSelf();
        $sortOrderBuilder->method('setDirection')->willReturnSelf();
        $sortOrderBuilder->method('create')->willReturnCallback(static fn () => new SortOrder([
            SortOrder::FIELD => OrderInterface::ENTITY_ID,
            SortOrder::DIRECTION => SortOrder::SORT_DESC,
        ]));

        $searchCriteriaBuilder = $this->createMock(SearchCriteriaBuilder::class);
        $searchCriteriaBuilder->method('addFilter')->willReturnSelf();
        $searchCriteriaBuilder->expects($this->once())->method('addSortOrder')
            ->with($this->callback(static fn (SortOrder $sortOrder) => $sortOrder->getField() === 'entity_id'
                && $sortOrder->getDirection() === SortOrder::SORT_DESC))
            ->willReturnSelf();
        $searchCriteriaBuilder->method('setPageSize')->willReturnSelf();
        $searchCriteriaBuilder->method('create')->willReturn(new SearchCriteria());

        $results = $this->createConfiguredStub(OrderSearchResultInterface::class, ['getItems' => [9 => $newest]]);
        $orderRepository = $this->createConfiguredStub(OrderRepositoryInterface::class, ['getList' => $results]);

        $locator = new OrderLocator($orderRepository, $searchCriteriaBuilder, $sortOrderBuilder);

        $this->assertSame($newest, $locator->getByQuoteId(5));
    }

    public function testFindsNothingForAnInvalidQuote(): void
    {
        $locator = new OrderLocator(
            $this->createStub(OrderRepositoryInterface::class),
            $this->createStub(SearchCriteriaBuilder::class),
            $this->createStub(SortOrderBuilder::class)
        );

        $this->assertNull($locator->getByQuoteId(0));
    }
}
