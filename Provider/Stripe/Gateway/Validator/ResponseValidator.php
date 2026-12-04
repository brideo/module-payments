<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Provider\Stripe\Gateway\Validator;

use Magento\Payment\Gateway\Helper\SubjectReader;
use Magento\Payment\Gateway\Validator\AbstractValidator;
use Magento\Payment\Gateway\Validator\ResultInterfaceFactory;

/**
 * Fails a Stripe response that is an error or whose object is not in one of the statuses the command expects.
 * Error codes (decline codes first) go to the error message mapper; Stripe's own text is only logged.
 */
class ResponseValidator extends AbstractValidator
{
    /**
     * @param ResultInterfaceFactory $resultFactory
     * @param string[] $allowedStatuses Empty accepts any status.
     */
    public function __construct(
        ResultInterfaceFactory $resultFactory,
        private readonly array $allowedStatuses = []
    ) {
        parent::__construct($resultFactory);
    }

    /**
     * @inheritdoc
     */
    public function validate(array $validationSubject)
    {
        $response = SubjectReader::readResponse($validationSubject);

        if (isset($response['error']) && is_array($response['error'])) {
            $error = $response['error'];

            return $this->createResult(
                false,
                [(string) ($error['message'] ?? 'Stripe error')],
                [(string) ($error['decline_code'] ?? $error['code'] ?? $error['type'] ?? 'stripe_error')]
            );
        }

        $status = (string) ($response['status'] ?? '');
        if ($this->allowedStatuses && !in_array($status, $this->allowedStatuses, true)) {
            $lastError = (array) ($response['last_payment_error'] ?? []);

            return $this->createResult(
                false,
                [sprintf('Unexpected Stripe status "%s"', $status)],
                [(string) ($lastError['decline_code'] ?? $lastError['code'] ?? 'unexpected_status')]
            );
        }

        return $this->createResult(true);
    }
}
