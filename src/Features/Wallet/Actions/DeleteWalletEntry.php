<?php

declare(strict_types=1);

namespace AIArmada\Vouchers\Features\Wallet\Actions;

use AIArmada\CommerceSupport\Support\OwnerScopeConfigFactory;
use AIArmada\CommerceSupport\Support\OwnerWriteGuard;
use AIArmada\Vouchers\Features\Lifecycle\Api\VoucherReferenceLock;
use AIArmada\Vouchers\Features\Wallet\Api\DeletedVoucherWalletCleanup;
use AIArmada\Vouchers\Features\Wallet\Api\WalletEntryDeletion;
use AIArmada\Vouchers\Features\Wallet\Models\VoucherWallet;
use RuntimeException;

final readonly class DeleteWalletEntry implements DeletedVoucherWalletCleanup, WalletEntryDeletion
{
    public function purgeDeletedVoucher(string $voucherId, string $connectionName): void
    {
        app(VoucherReferenceLock::class)->assertAbsent($voucherId, $connectionName);

        $wallet = (new VoucherWallet)->setConnection($connectionName);
        $wallet->getConnection()->table($wallet->getTable())
            ->where('voucher_id', $voucherId)
            ->delete();
    }

    public function handle(string $walletId): bool
    {
        return (new VoucherWallet)->getConnection()->transaction(fn (): bool => $this->deleteLocked($walletId));
    }

    /** @param list<string> $walletIds */
    public function handleMany(array $walletIds): void
    {
        if ($walletIds === []) {
            return;
        }

        $walletIds = array_values(array_unique($walletIds));
        sort($walletIds, SORT_STRING);

        (new VoucherWallet)->getConnection()->transaction(function () use ($walletIds): void {
            foreach ($walletIds as $walletId) {
                if (! $this->deleteLocked($walletId)) {
                    throw new RuntimeException('Unable to delete entry in the selected batch.');
                }
            }
        });
    }

    private function deleteLocked(string $walletId): bool
    {
        $locked = OwnerScopeConfigFactory::fromConfig('vouchers.owner')->enabled
            ? OwnerWriteGuard::findOrFailForOwner(VoucherWallet::class, $walletId, lockForUpdate: true)
            : VoucherWallet::query()->whereKey($walletId)->lockForUpdate()->first();

        return $locked instanceof VoucherWallet && $locked->delete() === true;
    }
}
