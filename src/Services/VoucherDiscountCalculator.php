<?php

declare(strict_types=1);

namespace AIArmada\Vouchers\Services;

use AIArmada\Cart\Cart;
use AIArmada\Cart\Conditions\Enums\ConditionApplication;
use AIArmada\Cart\Conditions\Enums\ConditionScope;
use AIArmada\Cart\Models\CartItem;
use AIArmada\Vouchers\Compound\Conditions\CompoundVoucherCondition;
use AIArmada\Vouchers\Conditions\VoucherCondition;
use AIArmada\Vouchers\Data\VoucherData;

final class VoucherDiscountCalculator
{
    public function calculate(VoucherData $voucher, int $subtotal, ?Cart $cart = null): int
    {
        if (! $voucher->type->appliesAtCheckout()) {
            return 0;
        }

        if ($voucher->isCompound()) {
            if (! $cart instanceof Cart) {
                return 0;
            }

            $condition = CompoundVoucherCondition::create($voucher, dynamic: false);

            if ($condition === null) {
                return 0;
            }

            return max(0, $condition->calculateDiscount($cart));
        }

        $condition = new VoucherCondition($voucher, order: 100, dynamic: false);
        $target = $condition->getTargetDefinition();

        if ($cart instanceof Cart && ! $condition->isFreeShipping()
            && ($target->scope === ConditionScope::ITEMS || $target->selector !== null
                || in_array($target->application, [ConditionApplication::PER_ITEM, ConditionApplication::PER_UNIT, ConditionApplication::PER_GROUP], true))) {
            $candidate = $condition->toCartCondition();
            $conditions = $cart->getConditions();

            if (! $conditions->has($candidate->getName())) {
                $attached = $cart->getItems()->contains(static fn (CartItem $item): bool => $item->hasCondition($candidate->getName()));

                if (! $attached) {
                    $conditions->put($candidate->getName(), $candidate);
                }
            }

            $result = $cart->evaluateConditionPipeline(conditions: $conditions);

            return max(0, -$result->conditionDelta($candidate->getName()));
        }

        return abs($condition->getCalculatedValue($subtotal));
    }
}
