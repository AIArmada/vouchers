<?php

declare(strict_types=1);

namespace AIArmada\Vouchers\Features\Lifecycle\Actions;

use AIArmada\Affiliates\Features\Identity\Api\AffiliateLifecycleRecord;
use AIArmada\Affiliates\Features\Identity\Api\AffiliateVoucherIssuer;
use AIArmada\Vouchers\Features\Lifecycle\Models\Voucher;
use Illuminate\Database\UniqueConstraintViolationException;
use LogicException;

final class IssueAffiliateVoucher implements AffiliateVoucherIssuer
{
    public function connectionName(): string
    {
        return (string) (new Voucher)->getConnection()->getName();
    }

    public function issue(AffiliateLifecycleRecord $affiliate): ?string
    {
        $connection = (new Voucher)->getConnection();

        if ($connection->transactionLevel() === 0) {
            throw new LogicException('Affiliate voucher issuance requires the affiliate provisioning transaction.');
        }

        $reference = $affiliate->reference;
        $existing = Voucher::query()->withoutOwnerScope()
            ->where('affiliate_id', $reference->id)
            ->where('owner_type', $reference->ownerType)
            ->where('owner_id', $reference->ownerId);

        if ((clone $existing)->exists()) {
            return null;
        }

        $defaults = (array) config('vouchers.affiliates.voucher_defaults', []);

        try {
            return $connection->transaction(function () use ($affiliate, $reference, $defaults): string {
                $voucher = new Voucher([
                    'code' => $this->code($affiliate->code),
                    'name' => sprintf('%s Referral Discount', $affiliate->name),
                    'description' => sprintf('Referral discount code for affiliate %s', $affiliate->code),
                    'type' => $defaults['type'] ?? 'percentage',
                    'value' => $defaults['value'] ?? 1000,
                    'currency' => $defaults['currency'] ?? config('vouchers.default_currency', 'MYR'),
                    'status' => $defaults['status'] ?? 'active',
                    'affiliate_id' => $reference->id,
                    'owner_type' => $reference->ownerType,
                    'owner_id' => $reference->ownerId,
                ]);

                $voucher->forceFill(['auto_generated' => true]);

                if (! $voucher->save()) {
                    throw new LogicException('Affiliate voucher issuance was cancelled.');
                }

                return $voucher->code;
            });
        } catch (UniqueConstraintViolationException $exception) {
            if ((clone $existing)->where('auto_generated', true)->exists()) {
                return null;
            }

            throw $exception;
        }
    }

    private function code(string $affiliateCode): string
    {
        $prefix = (string) config('vouchers.affiliates.code_prefix', 'REF');

        return match (config('vouchers.affiliates.code_format', 'prefix_code')) {
            'code_only' => mb_strtoupper($affiliateCode),
            'prefix_random' => mb_strtoupper($prefix . bin2hex(random_bytes(4))),
            default => mb_strtoupper($prefix . $affiliateCode),
        };
    }
}
