<?php

declare(strict_types=1);

namespace AIArmada\Vouchers\Stacking;

use AIArmada\Cart\Cart;

final readonly class StackingContext
{
    public readonly int $rawSubtotal;

    public function __construct(int $rawSubtotal)
    {
        $this->rawSubtotal = max(0, $rawSubtotal);
    }

    public static function fromCart(Cart $cart): self
    {
        return new self($cart->getRawSubtotalWithoutConditions());
    }

    public static function fromSubtotal(int $subtotal): self
    {
        return new self($subtotal);
    }
}
