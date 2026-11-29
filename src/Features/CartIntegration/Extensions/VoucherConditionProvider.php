<?php

declare(strict_types=1);

namespace AIArmada\Vouchers\Features\CartIntegration\Extensions;

use AIArmada\Cart\Cart;
use AIArmada\Cart\Collections\CartConditionCollection;
use AIArmada\Cart\Conditions\CartCondition;
use AIArmada\Cart\Runtime\ConditionProviderInterface;
use AIArmada\Vouchers\Concerns\NormalizesVoucherCodes;
use AIArmada\Vouchers\Conditions\VoucherCondition;
use AIArmada\Vouchers\Data\VoucherData;
use AIArmada\Vouchers\Data\VoucherType;
use AIArmada\Vouchers\Features\CartIntegration\Api\VoucherValidation;
use AIArmada\Vouchers\Stacking\Contracts\StackingPolicyInterface;
use AIArmada\Vouchers\Stacking\StackingContext;
use AIArmada\Vouchers\Support\VoucherCartMetadata;
use AIArmada\Vouchers\Support\VoucherDiscountBase;

/**
 * Provides voucher-based cart conditions.
 *
 * This class bridges the Voucher package with the Cart package,
 * converting applied vouchers into CartCondition objects.
 */
final readonly class VoucherConditionProvider implements ConditionProviderInterface
{
    use NormalizesVoucherCodes;

    private const string CONDITION_TYPE = 'voucher';

    private const int PRIORITY = 100;

    public function __construct(
        private VoucherValidation $validator
    ) {}

    /**
     * Get voucher conditions applicable to the cart.
     *
     * Reads voucher codes from cart metadata and creates conditions
     * for each valid voucher.
     *
     * @return array<CartCondition>
     */
    public function getConditionsFor(Cart $cart): array
    {
        $conditions = [];
        $evaluationConditions = VoucherDiscountBase::conditionsForEvaluation($cart);
        $existing = VoucherDiscountBase::appliedVouchers($cart, $evaluationConditions);
        $providerOwned = $this->providerOwnedCodes($evaluationConditions);
        $direct = array_diff_key($existing, $providerOwned);
        $accepted = $existing;
        $policy = app(StackingPolicyInterface::class);
        $stackingContext = StackingContext::fromCart($cart);

        foreach ($this->metadataCodes($cart) as $code) {
            if (isset($direct[$code])) {
                continue;
            }

            $validationResult = $this->validator->validate($code, $cart);
            $snapshot = $validationResult->getDetail('voucher');

            if (! $validationResult->isValid || ! is_array($snapshot)
                || ! is_string($snapshot['id'] ?? null) || $snapshot['id'] === '') {
                continue;
            }

            $voucher = VoucherData::fromArray($snapshot);
            $voucherCondition = new VoucherCondition($voucher, self::PRIORITY);

            if (! isset($providerOwned[$code])
                && $policy->canAdd($voucherCondition, collect(array_values($accepted)), $stackingContext)->isDenied()) {
                continue;
            }

            if (isset($providerOwned[$code], $existing[$code])) {
                $evaluationConditions->forget($existing[$code]->getName());
            }

            $condition = $this->createConditionFromVoucher(
                $voucher,
                $voucherCondition,
            );

            if ($condition === null) {
                continue;
            }

            $accepted[$code] = $voucherCondition;
            $conditions[] = $condition;
            $evaluationConditions->put($condition->getName(), $condition);
        }

        return $conditions;
    }

    /**
     * Validate that a condition is still applicable.
     *
     * Called during checkout to ensure vouchers are still valid.
     */
    public function validate(CartCondition $condition, Cart $cart): bool
    {
        if ($condition->getType() !== self::CONDITION_TYPE) {
            return true;
        }

        $code = $condition->getAttribute('voucher_code');
        $voucherId = $condition->getAttribute('voucher_id');

        if (! is_string($code) || ! is_string($voucherId) || $voucherId === ''
            || ! in_array($this->normalizeCode($code), $this->metadataCodes($cart), true)
            || $this->hasDirectCondition($cart, $this->normalizeCode($code))) {
            return false;
        }

        $validationResult = $this->validator->validate($code, $cart);

        return $validationResult->matchesVoucher($voucherId)
            && $validationResult->matchesTerms($condition->getAttribute('voucher_data'));
    }

    /** @return list<string> */
    private function metadataCodes(Cart $cart): array
    {
        $raw = $cart->getMetadata(VoucherCartMetadata::VOUCHER_CODES, []);
        $codes = [];

        if (is_array($raw)) {
            foreach ($raw as $code) {
                if (is_string($code) && mb_trim($code) !== '') {
                    $codes[] = $this->normalizeCode($code);
                }
            }
        }

        return array_values(array_unique($codes));
    }

    /**
     * @return array<string, true>
     */
    private function providerOwnedCodes(CartConditionCollection $conditions): array
    {
        $codes = [];

        foreach ($conditions as $condition) {
            $code = $condition->getAttribute('voucher_code');
            $provider = $condition->getAttribute('__provider');

            if ($condition->getType() === self::CONDITION_TYPE
                && is_string($code)
                && is_string($provider)
                && $provider !== '') {
                $codes[$this->normalizeCode($code)] = true;
            }
        }

        return $codes;
    }

    private function hasDirectCondition(Cart $cart, string $code): bool
    {
        foreach ($cart->getDynamicConditions() as $condition) {
            $candidate = $condition->getAttribute('voucher_code');

            if ($condition->getType() === self::CONDITION_TYPE && is_string($candidate)
                && $this->normalizeCode($candidate) === $code) {
                return true;
            }
        }

        return false;
    }

    /**
     * Get the condition type identifier.
     */
    public function getType(): string
    {
        return self::CONDITION_TYPE;
    }

    /**
     * Get the priority for condition application.
     * Vouchers are applied after shipping (50-99) but before tax (150-199).
     */
    public function getPriority(): int
    {
        return self::PRIORITY;
    }

    /**
     * Create a CartCondition from voucher data.
     */
    private function createConditionFromVoucher(
        VoucherData $voucher,
        VoucherCondition $voucherCondition,
    ): ?CartCondition {
        if (! in_array($voucher->type, [VoucherType::Percentage, VoucherType::Fixed, VoucherType::FreeShipping], true)) {
            return null;
        }

        return new CartCondition(
            name: 'voucher_' . $voucher->code,
            type: self::CONDITION_TYPE,
            target: $voucherCondition->getTargetDefinition(),
            value: $voucherCondition->getValue(),
            attributes: $this->buildAttributes($voucher),
            order: self::PRIORITY,
            maxDiscount: $voucherCondition->getMaxDiscount(),
        );
    }

    /**
     * Build condition attributes from voucher data.
     *
     * @return array<string, mixed>
     */
    private function buildAttributes(VoucherData $voucher): array
    {
        return [
            'voucher_id' => $voucher->id,
            'voucher_data' => $voucher->toArray(),
            'voucher_code' => $voucher->code,
            'voucher_type' => $voucher->type->value,
            'description' => $voucher->description,
            'min_cart_value' => $voucher->minCartValue,
            'max_discount' => $voucher->maxDiscount,
            'currency' => $voucher->currency,
        ];
    }
}
