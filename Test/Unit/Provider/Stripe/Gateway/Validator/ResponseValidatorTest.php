<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Test\Unit\Provider\Stripe\Gateway\Validator;

use Magento\Payment\Gateway\Validator\Result;
use Magento\Payment\Gateway\Validator\ResultInterfaceFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use UpturnStudio\Payments\Provider\Stripe\Gateway\Validator\ResponseValidator;

#[CoversClass(ResponseValidator::class)]
class ResponseValidatorTest extends TestCase
{
    /**
     * @var ResponseValidator
     */
    private ResponseValidator $validator;

    protected function setUp(): void
    {
        $factory = $this->createStub(ResultInterfaceFactory::class);
        $factory->method('create')->willReturnCallback(static fn (array $args) => new Result(
            $args['isValid'],
            $args['failsDescription'],
            $args['errorCodes']
        ));
        $this->validator = new ResponseValidator($factory, ['succeeded', 'requires_capture', 'requires_action']);
    }

    public function testPassesAnAllowedStatus(): void
    {
        $this->assertTrue($this->validator->validate(['response' => ['status' => 'requires_action']])->isValid());
    }

    public function testFailsAnErrorWithTheDeclineCodeFirst(): void
    {
        $result = $this->validator->validate(['response' => ['error' => [
            'code' => 'card_declined',
            'decline_code' => 'expired_card',
            'message' => 'Your card has expired.',
        ]]]);

        $this->assertFalse($result->isValid());
        $this->assertSame(['expired_card'], $result->getErrorCodes());
    }

    public function testFailsAnUnexpectedStatusWithTheLastPaymentError(): void
    {
        $result = $this->validator->validate(['response' => [
            'status' => 'requires_payment_method',
            'last_payment_error' => ['code' => 'payment_intent_authentication_failure'],
        ]]);

        $this->assertFalse($result->isValid());
        $this->assertSame(['payment_intent_authentication_failure'], $result->getErrorCodes());
    }
}
