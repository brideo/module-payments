<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Controller\Webhook;

use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;
use UpturnStudio\Payments\Exception\InvalidWebhookException;
use UpturnStudio\Payments\Model\Webhook\Processor;

/**
 * Webhook endpoint of every provider: POST /upturnpayments/webhook/receive/provider/{code}.
 *
 * Providers authenticate with signatures instead of form keys, so CSRF validation is skipped; the provider
 * verifies the signature before anything is processed.
 */
class Receive implements HttpPostActionInterface, CsrfAwareActionInterface
{
    /**
     * @param RequestInterface $request
     * @param RawFactory $rawFactory
     * @param Processor $processor
     * @param StoreManagerInterface $storeManager
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly RequestInterface $request,
        private readonly RawFactory $rawFactory,
        private readonly Processor $processor,
        private readonly StoreManagerInterface $storeManager,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * @inheritdoc
     */
    public function execute(): Raw
    {
        $result = $this->rawFactory->create();
        $result->setHeader('Content-Type', 'text/plain', true);
        if (!$this->request instanceof HttpRequest) {
            return $result->setHttpResponseCode(400)->setContents('Bad request');
        }
        try {
            $this->processor->process(
                (string) $this->request->getParam('provider'),
                (string) $this->request->getContent(),
                $this->readHeaders($this->request),
                (int) $this->storeManager->getStore()->getId()
            );

            return $result->setHttpResponseCode(200)->setContents('OK');
        } catch (NoSuchEntityException) {
            return $result->setHttpResponseCode(404)->setContents('Unknown provider');
        } catch (InvalidWebhookException $e) {
            $this->logger->warning('Upturn Payments rejected a webhook', ['reason' => $e->getMessage()]);

            return $result->setHttpResponseCode(400)->setContents('Invalid webhook');
        } catch (\Throwable) {
            return $result->setHttpResponseCode(500)->setContents('Error');
        }
    }

    /**
     * @inheritdoc
     */
    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    /**
     * @inheritdoc
     */
    public function validateForCsrf(RequestInterface $request): ?bool
    {
        return true;
    }

    /**
     * Request headers keyed by lower-case name.
     *
     * @param HttpRequest $request
     * @return array<string, string>
     */
    private function readHeaders(HttpRequest $request): array
    {
        $headers = [];
        foreach ($request->getHeaders()->toArray() as $name => $value) {
            $headers[strtolower((string) $name)] = is_array($value) ? implode(',', $value) : (string) $value;
        }

        return $headers;
    }
}
