<?php

declare(strict_types=1);

namespace AIArmada\Vouchers\Support;

use AIArmada\Cart\Cart;
use AIArmada\Cart\Collections\CartConditionCollection;
use AIArmada\Cart\Conditions\CartCondition;
use AIArmada\Cart\Conditions\ConditionTarget;
use AIArmada\Cart\Conditions\Enums\ConditionPhase;
use AIArmada\Cart\Conditions\Enums\ConditionScope;
use AIArmada\Cart\Models\CartItem;
use AIArmada\Vouchers\Conditions\VoucherCondition;

final class VoucherDiscountBase
{
    public static function forCart(Cart $cart, ConditionTarget $target, int $order = 100): int
    {
        return self::fromConditions(
            $cart,
            $target,
            $order,
            self::conditionsForEvaluation($cart),
        );
    }

    public static function conditionsForEvaluation(Cart $cart): CartConditionCollection
    {
        $items = $cart->getItems();
        $conditions = $cart->getStoredConditions();

        foreach ($cart->getDynamicConditions() as $name => $condition) {
            if (in_array($condition->getType(), ['voucher', 'shipping'], true)
                && ! $conditions->has($name)
                && $condition->getTargetDefinition()->scope !== ConditionScope::ITEMS
                && ! $items->contains(static fn (CartItem $item): bool => $item->hasCondition($condition->getName()))
                && $condition->shouldApply($cart)) {
                $conditions->put($name, $condition->withoutRules());
            }
        }

        return $conditions;
    }

    public static function fromConditions(
        Cart $cart,
        ConditionTarget $target,
        int $order,
        CartConditionCollection $conditions,
    ): int {
        $filtered = $conditions->filter(
            static function (CartCondition $condition) use ($target, $order): bool {
                $phase = $condition->getTargetDefinition()->phase;

                return $phase->order() < $target->phase->order()
                    || ($phase === $target->phase && ($condition->getOrder() <= $order
                        || ($phase === ConditionPhase::SHIPPING && $condition->isCharge())));
            },
        );

        $initialAmount = (int) $cart->getItems()->sum(
            static fn (CartItem $item): int => $item->getRawSubtotal(),
        );

        $result = $cart->evaluateConditionPipeline(
            conditions: $filtered,
            initialAmount: $initialAmount,
        );

        return $target->phase === ConditionPhase::SHIPPING
            ? $result->shippingTotal()
            : max(0, $result->finalAmount);
    }

    public static function forAmounts(
        ConditionTarget $target,
        int $subtotal,
        int $shipping = 0,
        int $tax = 0,
        ?int $grandTotal = null,
    ): int {
        $subtotal = max(0, $subtotal);
        $shipping = max(0, $shipping);
        $tax = max(0, $tax);
        $grandTotal = max(0, $grandTotal ?? $subtotal + $shipping + $tax);

        return match ($target->phase) {
            ConditionPhase::PRE_ITEM,
            ConditionPhase::ITEM_DISCOUNT,
            ConditionPhase::ITEM_POST,
            ConditionPhase::CART_SUBTOTAL,
            ConditionPhase::TAXABLE => $subtotal,
            ConditionPhase::SHIPPING => $shipping,
            ConditionPhase::TAX => $tax,
            ConditionPhase::PAYMENT,
            ConditionPhase::GRAND_TOTAL,
            ConditionPhase::CUSTOM => $grandTotal,
        };
    }

    /**
     * @return array<string, VoucherCondition>
     */
    public static function appliedVouchers(Cart $cart, ?CartConditionCollection $conditions = null): array
    {
        $conditions ??= self::conditionsForEvaluation($cart);
        $vouchers = [];

        foreach ($conditions as $condition) {
            if ($condition->getType() !== 'voucher') {
                continue;
            }

            $voucher = VoucherCondition::fromCartCondition($condition);

            if ($voucher === null) {
                continue;
            }

            $vouchers[$voucher->getVoucherCode()] = $voucher;
        }

        foreach ($cart->getItems() as $item) {
            foreach ($item->getConditions()->byType('voucher') as $condition) {
                $voucher = VoucherCondition::fromCartCondition($condition);

                if ($voucher !== null) {
                    $vouchers[$voucher->getVoucherCode()] = $voucher;
                }
            }
        }

        return $vouchers;
    }
}
