<?php

declare(strict_types=1);

namespace AIArmada\Vouchers\Features\Lifecycle\Actions;

use AIArmada\CommerceSupport\Support\OwnerScopeConfigFactory;
use AIArmada\CommerceSupport\Support\OwnerWriteGuard;
use AIArmada\Vouchers\Exceptions\InvalidVoucherException;
use AIArmada\Vouchers\Exceptions\VoucherNotFoundException;
use AIArmada\Vouchers\Features\Lifecycle\Api\VoucherRevocation;
use AIArmada\Vouchers\Features\Lifecycle\Concerns\QueriesVouchers;
use AIArmada\Vouchers\Features\Lifecycle\Models\Voucher;
use AIArmada\Vouchers\Features\Lifecycle\Models\VoucherUsage;
use Lorisleiva\Actions\Concerns\AsAction;

/**
 * Revoke an unused voucher.
 *
 * The voucher row is the serialization point for both usage and revocation:
 * RecordVoucherUsage locks the same row before writing a usage, so a revoke
 * either observes the usage and refuses, or expires the voucher first and
 * the concurrent usage is refused. Expiry is idempotent for replay.
 */
final class RevokeVoucher implements VoucherRevocation
{
    use AsAction;
    use QueriesVouchers;

    public function handle(string $code): void
    {
        (new Voucher)->getConnection()->transaction(function () use ($code): void {
            $voucher = $this->voucherQuery()
                ->where('code', $this->normalizeCode($code))
                ->lockForUpdate()
                ->first();

            if (! $voucher) {
                throw VoucherNotFoundException::withCode($code);
            }

            if (OwnerScopeConfigFactory::fromConfig('vouchers.owner')->enabled) {
                OwnerWriteGuard::findOrFailForOwner(Voucher::class, $voucher->getKey());
            }

            if (VoucherUsage::query()->where('voucher_id', $voucher->getKey())->exists()) {
                throw InvalidVoucherException::alreadyUsed($voucher->code);
            }

            app(ExpireVoucher::class)->handle($voucher->code);
        });
    }
}
