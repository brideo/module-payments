<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Test\Unit\Controller\Express;

use Magento\Checkout\Model\Session as CheckoutSession;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\QuoteIdMask;
use Magento\Quote\Model\QuoteIdMaskFactory;
use Magento\Quote\Model\QuoteIdToMaskedQuoteIdInterface;
use Magento\Quote\Model\ResourceModel\Quote\QuoteIdMask as QuoteIdMaskResource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use UpturnStudio\Payments\Api\Data\CheckoutConfigInterface;
use UpturnStudio\Payments\Controller\Express\Cart;
use UpturnStudio\Payments\Model\CheckoutConfigManagement;

#[CoversClass(Cart::class)]
class CartTest extends TestCase
{
    /** @var array<string, mixed> */
    private array $data = [];

    /** @var int */
    private int $status = 200;

    /** @var array<string, string> */
    private array $headers = [];

    public function testDescribesAGuestCartWithItsMaskedId(): void
    {
        $masks = $this->createStub(QuoteIdToMaskedQuoteIdInterface::class);
        $masks->method('execute')->willReturn('masked123');

        $this->controller($this->quote(7, 2, false, 0), $masks)->execute();

        $this->assertSame([
            'items_count' => 2,
            'is_virtual' => false,
            'logged_in' => false,
            'cart_id' => 'masked123',
            'amount_minor' => 3900,
            'currency' => 'usd',
        ], $this->data);
        $this->assertStringContainsString('no-store', $this->headers['Cache-Control']);
    }

    public function testUsesMineForALoggedInCustomer(): void
    {
        $masks = $this->createMock(QuoteIdToMaskedQuoteIdInterface::class);
        $masks->expects($this->never())->method('execute');

        $this->controller($this->quote(7, 1, true, 5), $masks)->execute();

        $this->assertTrue($this->data['logged_in']);
        $this->assertNull($this->data['cart_id']);
        $this->assertTrue($this->data['is_virtual']);
    }

    public function testCreatesTheMaskedIdWhenTheGuestCartHasNone(): void
    {
        $masks = $this->createStub(QuoteIdToMaskedQuoteIdInterface::class);
        $masks->method('execute')->willReturn('');
        $mask = new class extends QuoteIdMask {
            /** @var int */
            public int $quoteId = 0;

            // phpcs:ignore Generic.CodeAnalysis.UselessOverridingMethod -- test double without dependencies
            public function __construct()
            {
            }

            /**
             * @param int $quoteId
             * @return $this
             */
            public function setQuoteId($quoteId)
            {
                $this->quoteId = (int) $quoteId;

                return $this;
            }

            /**
             * @return string
             */
            public function getMaskedId()
            {
                return 'fresh-mask';
            }
        };
        $factory = $this->createStub(QuoteIdMaskFactory::class);
        $factory->method('create')->willReturn($mask);
        $resource = $this->createMock(QuoteIdMaskResource::class);
        $resource->expects($this->once())->method('save')->with($mask);

        $this->controller($this->quote(7, 1, false, 0), $masks, $factory, $resource)->execute();

        $this->assertSame('fresh-mask', $this->data['cart_id']);
        $this->assertSame(7, $mask->quoteId);
    }

    public function testReportsAnEmptyCart(): void
    {
        $management = $this->createMock(CheckoutConfigManagement::class);
        $management->expects($this->never())->method('getForCart');

        $this->controller($this->quote(0, 0, false, 0), null, null, null, $management)->execute();

        $this->assertSame(['items_count' => 0], $this->data);
    }

    public function testReturnsMagentosMessageWhenTheCartCannotBePaid(): void
    {
        $management = $this->createStub(CheckoutConfigManagement::class);
        $management->method('getForCart')->willThrowException(new LocalizedException(__('Cart is not payable.')));

        $this->controller($this->quote(7, 1, false, 0), null, null, null, $management)->execute();

        $this->assertSame(409, $this->status);
        $this->assertSame('Cart is not payable.', $this->data['message']);
    }

    public function testHidesUnexpectedErrors(): void
    {
        $management = $this->createStub(CheckoutConfigManagement::class);
        $management->method('getForCart')->willThrowException(new \RuntimeException('SQLSTATE secret detail'));

        $this->controller($this->quote(7, 1, false, 0), null, null, null, $management)->execute();

        $this->assertSame(500, $this->status);
        $this->assertStringNotContainsString('SQLSTATE', $this->data['message']);
    }

    private function quote(int $id, int $itemsCount, bool $virtual, int $customerId): Quote
    {
        return new class ($id, $itemsCount, $virtual, $customerId) extends Quote {
            // phpcs:ignore Magento2.CodeAnalysis.EmptyBlock -- test double without dependencies
            public function __construct(
                private readonly int $quoteId,
                private readonly int $count,
                private readonly bool $virtual,
                private readonly int $customer
            ) {
            }

            /**
             * @return int
             */
            public function getId()
            {
                return $this->quoteId;
            }

            /**
             * @return int
             */
            public function getItemsCount()
            {
                return $this->count;
            }

            /**
             * @return bool
             */
            public function getIsVirtual()
            {
                return $this->virtual;
            }

            /**
             * @return int
             */
            public function getCustomerId()
            {
                return $this->customer;
            }
        };
    }

    private function controller(
        Quote $quote,
        ?QuoteIdToMaskedQuoteIdInterface $masks = null,
        ?QuoteIdMaskFactory $factory = null,
        ?QuoteIdMaskResource $resource = null,
        ?CheckoutConfigManagement $management = null
    ): Cart {
        $session = $this->createStub(CheckoutSession::class);
        $session->method('getQuote')->willReturn($quote);

        if ($management === null) {
            $config = $this->createStub(CheckoutConfigInterface::class);
            $config->method('getAmountMinor')->willReturn(3900);
            $config->method('getCurrency')->willReturn('usd');
            $management = $this->createStub(CheckoutConfigManagement::class);
            $management->method('getForCart')->willReturn($config);
        }

        $result = $this->createStub(Json::class);
        $result->method('setHeader')->willReturnCallback(function (string $name, string $value) use ($result) {
            $this->headers[$name] = $value;

            return $result;
        });
        $result->method('setData')->willReturnCallback(function (array $data) use ($result) {
            $this->data = $data;

            return $result;
        });
        $result->method('setHttpResponseCode')->willReturnCallback(function (int $status) use ($result) {
            $this->status = $status;

            return $result;
        });
        $jsonFactory = $this->createStub(JsonFactory::class);
        $jsonFactory->method('create')->willReturn($result);

        return new Cart(
            $session,
            $management,
            $masks ?? $this->createStub(QuoteIdToMaskedQuoteIdInterface::class),
            $factory ?? $this->createStub(QuoteIdMaskFactory::class),
            $resource ?? $this->createStub(QuoteIdMaskResource::class),
            $jsonFactory,
            new NullLogger()
        );
    }
}
