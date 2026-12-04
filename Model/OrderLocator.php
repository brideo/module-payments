<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Model;

use Magento\Framework\Api\SearchCriteriaBuilder;
use Magento\Framework\Api\SortOrder;
use Magento\Framework\Api\SortOrderBuilder;
use Magento\Sales\Api\Data\OrderInterface;
use Magento\Sales\Api\OrderRepositoryInterface;

/**
 * Finds orders by the references payment providers and carts carry.
 */
class OrderLocator
{
    /**
     * @param OrderRepositoryInterface $orderRepository
     * @param SearchCriteriaBuilder $searchCriteriaBuilder
     * @param SortOrderBuilder $sortOrderBuilder
     */
    public function __construct(
        private readonly OrderRepositoryInterface $orderRepository,
        private readonly SearchCriteriaBuilder $searchCriteriaBuilder,
        private readonly SortOrderBuilder $sortOrderBuilder
    ) {
    }

    /**
     * Order by increment ID, optionally within one store.
     *
     * @param string $incrementId
     * @param int|null $storeId
     * @return OrderInterface|null
     */
    public function getByIncrementId(string $incrementId, ?int $storeId = null): ?OrderInterface
    {
        if ($incrementId === '') {
            return null;
        }
        $this->searchCriteriaBuilder->addFilter(OrderInterface::INCREMENT_ID, $incrementId);
        if ($storeId !== null) {
            $this->searchCriteriaBuilder->addFilter(OrderInterface::STORE_ID, $storeId);
        }

        return $this->first();
    }

    /**
     * Order placed from a cart.
     *
     * @param int $quoteId
     * @return OrderInterface|null
     */
    public function getByQuoteId(int $quoteId): ?OrderInterface
    {
        if ($quoteId <= 0) {
            return null;
        }
        $this->searchCriteriaBuilder->addFilter(OrderInterface::QUOTE_ID, $quoteId);

        return $this->first();
    }

    /**
     * First order matching the filters added to the builder.
     *
     * @return OrderInterface|null
     */
    private function first(): ?OrderInterface
    {
        // Newest first: a cart restored after a failed payment places a second order with the same quote_id.
        $newestFirst = $this->sortOrderBuilder->setField(OrderInterface::ENTITY_ID)
            ->setDirection(SortOrder::SORT_DESC)
            ->create();
        $criteria = $this->searchCriteriaBuilder->addSortOrder($newestFirst)->setPageSize(1)->create();
        $items = $this->orderRepository->getList($criteria)->getItems();

        return $items ? reset($items) : null;
    }
}
