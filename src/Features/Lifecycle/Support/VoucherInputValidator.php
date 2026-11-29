<?php

declare(strict_types=1);

namespace AIArmada\Vouchers\Features\Lifecycle\Support;

use AIArmada\Vouchers\Data\VoucherType;
use AIArmada\Vouchers\Features\Lifecycle\States\VoucherStatus;
use Akaunting\Money\Currency;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Throwable;

final readonly class VoucherInputValidator
{
    /**
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    public function validate(array $data): void
    {
        /** @var array<string, string> $errors */
        $errors = [];

        foreach (array_keys($data) as $key) {
            if (is_string($key) && (preg_match('/[A-Z]/', $key) || in_array($key, ['max_uses', 'max_uses_per_user', 'min_order_value', 'max_discount_value'], true))) {
                $errors[$key] = 'Use the canonical snake_case voucher field.';
            }
        }

        if (array_key_exists('code', $data) && (! is_string($data['code']) || mb_trim($data['code']) === '')) {
            $errors['code'] = 'The voucher code must be a non-empty string.';
        }

        $type = $data['type'] ?? null;

        if ($type instanceof VoucherType) {
            $voucherType = $type;
        } elseif (is_string($type) && VoucherType::tryFrom($type) !== null) {
            $voucherType = VoucherType::from($type);
        } else {
            $voucherType = null;
            $errors['type'] = 'A valid voucher type is required.';
        }

        $value = $this->coercedInt($data['value'] ?? null);

        if ($value === null) {
            $errors['value'] = 'A voucher value is required.';
        } elseif ($value < 0) {
            $errors['value'] = 'The voucher value cannot be negative.';
        } elseif ($voucherType === VoucherType::Percentage && $value > 10000) {
            $errors['value'] = 'Percentage values are basis points and cannot exceed 10000.';
        }

        if (array_key_exists('currency', $data) && $data['currency'] !== null) {
            $currency = is_string($data['currency']) ? mb_strtoupper(mb_trim($data['currency'])) : '';

            if (! preg_match('/^[A-Z]{3}$/', $currency) || ! array_key_exists($currency, Currency::getCurrencies())) {
                $errors['currency'] = 'The currency must be a supported 3-letter code.';
            }
        }

        if (array_key_exists('status', $data) && $data['status'] !== null) {
            $status = $data['status'];
            $valid = $status instanceof VoucherStatus;

            if (! $valid && is_string($status)) {
                $normalized = mb_trim($status);
                $valid = $normalized !== '' && (
                    (class_exists($normalized) && is_subclass_of($normalized, VoucherStatus::class))
                    || in_array($normalized, VoucherStatus::all()->map(static fn (string $state): string => VoucherStatus::normalize($state))->all(), true)
                );
            }

            if (! $valid) {
                $errors['status'] = 'The status must be a valid voucher status.';
            }
        }

        foreach (['usage_limit', 'usage_limit_per_user'] as $key) {
            if (! array_key_exists($key, $data) || $data[$key] === null) {
                continue;
            }

            $limit = $this->coercedInt($data[$key]);

            if ($limit === null || $limit < 0) {
                $errors[$key] = 'Usage limits must be zero or a positive integer.';
            }
        }

        foreach (['min_cart_value', 'max_discount', 'credit_delay_hours'] as $key) {
            if (! array_key_exists($key, $data) || $data[$key] === null) {
                continue;
            }

            $amount = $this->coercedInt($data[$key]);

            if ($amount === null || $amount < 0) {
                $errors[$key] = 'Amount and delay values must be zero or a positive integer.';
            }
        }

        $startsAt = $this->parsedDate($data['starts_at'] ?? null);
        $expiresAt = $this->parsedDate($data['expires_at'] ?? null);

        if (array_key_exists('starts_at', $data) && $data['starts_at'] !== null && $startsAt === null) {
            $errors['starts_at'] = 'The start date is not a valid date.';
        }

        if (array_key_exists('expires_at', $data) && $data['expires_at'] !== null && $expiresAt === null) {
            $errors['expires_at'] = 'The expiry date is not a valid date.';
        }

        if ($startsAt !== null && $expiresAt !== null && $startsAt->greaterThanOrEqualTo($expiresAt)) {
            $errors['expires_at'] = 'The expiry date must be after the start date.';
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    private function coercedInt(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value) && preg_match('/^-?\d+$/', mb_trim($value))) {
            $parsed = filter_var($value, FILTER_VALIDATE_INT);

            return $parsed === false ? null : $parsed;
        }

        return null;
    }

    private function parsedDate(mixed $value): ?CarbonImmutable
    {
        if ($value === null) {
            return null;
        }

        if ($value instanceof CarbonImmutable) {
            return $value;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
