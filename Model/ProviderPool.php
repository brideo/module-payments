<?php
/**
 * UpturnStudio_Payments
 */
declare(strict_types=1);

namespace UpturnStudio\Payments\Model;

use Magento\Framework\Exception\NoSuchEntityException;
use UpturnStudio\Payments\Api\ProviderInterface;

/**
 * The payment providers registered in di.xml, found by provider code or payment method code.
 */
class ProviderPool
{
    /**
     * @param ProviderInterface[] $providers Keyed by provider code.
     */
    public function __construct(
        private readonly array $providers = []
    ) {
    }

    /**
     * Every registered provider.
     *
     * @return ProviderInterface[]
     */
    public function getAll(): array
    {
        return array_filter($this->providers, static fn ($provider) => $provider instanceof ProviderInterface);
    }

    /**
     * Provider by its code.
     *
     * @param string $code
     * @return ProviderInterface
     * @throws NoSuchEntityException
     */
    public function get(string $code): ProviderInterface
    {
        foreach ($this->getAll() as $provider) {
            if ($provider->getCode() === $code) {
                return $provider;
            }
        }
        throw new NoSuchEntityException(__('Payment provider "%1" does not exist.', $code));
    }

    /**
     * Provider owning a payment method code, or null when the method belongs to no provider of this module.
     *
     * @param string $methodCode
     * @return ProviderInterface|null
     */
    public function findByMethodCode(string $methodCode): ?ProviderInterface
    {
        foreach ($this->getAll() as $provider) {
            if (in_array($methodCode, $provider->getMethodCodes(), true)) {
                return $provider;
            }
        }

        return null;
    }

    /**
     * Provider owning a payment method code.
     *
     * @param string $methodCode
     * @return ProviderInterface
     * @throws NoSuchEntityException
     */
    public function getByMethodCode(string $methodCode): ProviderInterface
    {
        return $this->findByMethodCode($methodCode)
            ?? throw new NoSuchEntityException(__('Payment method "%1" is not an Upturn payment method.', $methodCode));
    }

    /**
     * Payment method codes of every provider.
     *
     * @return string[]
     */
    public function getMethodCodes(): array
    {
        $codes = [];
        foreach ($this->getAll() as $provider) {
            array_push($codes, ...$provider->getMethodCodes());
        }

        return $codes;
    }
}
