<?php

declare(strict_types=1);

namespace AIArmada\Vouchers\Support;

use AIArmada\Cart\Cart;
use AIArmada\Cart\Contracts\RulesFactoryInterface;
use AIArmada\Cart\Models\CartItem;
use AIArmada\Vouchers\Facades\Voucher;
use InvalidArgumentException;

/** @implements RulesFactoryInterface<Cart, CartItem> */
final class VoucherRulesFactory implements RulesFactoryInterface
{
    public const FACTORY_KEY = 'voucher';

    /** @param RulesFactoryInterface<Cart, CartItem>|null $fallback */
    public function __construct(private ?RulesFactoryInterface $fallback = null) {}

    public static function attachTo(Cart $cart): Cart
    {
        $factory = $cart->getRulesFactory();

        if (! $factory instanceof self) {
            $cart->withRulesFactory($factory === null ? app(self::class) : new self($factory));
        }

        return $cart;
    }

    public function createRules(string $key, array $metadata = []): array
    {
        if ($key === self::FACTORY_KEY) {
            $context = $this->resolveContext($metadata);
            $code = $context['voucher_code'] ?? null;
            $voucherId = $context['voucher_id'] ?? null;
            $snapshot = $context['voucher_data'] ?? null;

            if (! is_string($code) || $code === '') {
                throw new InvalidArgumentException('Voucher rule requires a voucher_code metadata value.');
            }

            if (! is_string($voucherId) || $voucherId === '') {
                throw new InvalidArgumentException('Voucher rule requires a voucher_id metadata value.');
            }

            if (! is_array($snapshot) || ($snapshot['id'] ?? null) !== $voucherId || ($snapshot['code'] ?? null) !== $code) {
                throw new InvalidArgumentException('Voucher rule requires matching voucher_data metadata.');
            }

            return [
                static function (Cart $cart, ?CartItem $item = null) use ($code, $snapshot): bool {
                    return Voucher::validate($code, $cart)->matchesTerms($snapshot);
                },
            ];
        }

        if ($this->fallback instanceof RulesFactoryInterface) {
            return $this->fallback->createRules($key, $metadata);
        }

        throw new InvalidArgumentException("Unknown rule factory key: {$key}");
    }

    public function canCreateRules(string $key): bool
    {
        if ($key === self::FACTORY_KEY) {
            return true;
        }

        return $this->fallback?->canCreateRules($key) ?? false;
    }

    public function getAvailableKeys(): array
    {
        $keys = $this->fallback?->getAvailableKeys() ?? [];

        if (! in_array(self::FACTORY_KEY, $keys, true)) {
            $keys[] = self::FACTORY_KEY;
        }

        return $keys;
    }

    /** @return RulesFactoryInterface<Cart, CartItem>|null */
    public function getFallback(): ?RulesFactoryInterface
    {
        return $this->fallback;
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    private function resolveContext(array $metadata): array
    {
        if (array_key_exists('context', $metadata) && is_array($metadata['context'])) {
            /** @var array<string, mixed> $context */
            $context = $metadata['context'];

            return $context;
        }

        return $metadata;
    }
}
