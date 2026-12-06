<?php

declare(strict_types=1);

namespace AIArmada\Vouchers\Features\Lifecycle\Persistence;

use AIArmada\CommerceSupport\Support\OwnerScopeConfigFactory;
use AIArmada\CommerceSupport\Support\OwnerWriteGuard;
use AIArmada\Vouchers\Features\Lifecycle\Api\VoucherLookupInvalidation;
use AIArmada\Vouchers\Features\Lifecycle\Models\Voucher;
use AIArmada\Vouchers\Features\Lifecycle\Models\VoucherUsage;
use AIArmada\Vouchers\Features\Wallet\Api\DeletedVoucherWalletCleanup;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use Throwable;

abstract class VoucherDeletionModel extends Model
{
    public function delete(): ?bool
    {
        if (! $this->exists) {
            return null;
        }

        $connection = $this->getConnection();
        $voucherId = $this->getKey();

        if (! is_string($voucherId) || $voucherId !== $this->getRawOriginal($this->getKeyName())) {
            throw new AuthorizationException('Invalid voucher deletion identity.');
        }

        $ownerScoped = OwnerScopeConfigFactory::fromConfig('vouchers.owner')->enabled;

        if ($ownerScoped && $connection !== (new Voucher)->getConnection()) {
            throw new AuthorizationException('Voucher connection differs from the owner write connection.');
        }

        $transactionLevel = $connection->transactionLevel();
        $connection->beginTransaction();

        try {
            $locked = $ownerScoped
                ? OwnerWriteGuard::findOrFailForOwner(Voucher::class, $voucherId, lockForUpdate: true)
                : Voucher::on($this->getConnectionName())->whereKey($voucherId)->lockForUpdate()->first();

            if (! $locked instanceof Voucher) {
                $connection->rollBack();

                return false;
            }

            $deleted = parent::delete();

            if ($deleted !== true) {
                $connection->rollBack();

                return $deleted;
            }

            $connectionName = $connection->getName() ?? throw new LogicException('Voucher requires a named connection.');
            $code = $locked->code;
            $ownerType = $locked->owner_type;
            $ownerId = $locked->owner_id === null ? null : (string) $locked->owner_id;

            $connection->afterCommit(static function () use ($code, $ownerType, $ownerId, $connectionName): void {
                app(VoucherLookupInvalidation::class)->forgetIdentity($code, $ownerType, $ownerId, $connectionName);
            });

            $connection->commit();

            return true;
        } catch (Throwable $exception) {
            if ($connection->transactionLevel() > $transactionLevel) {
                $connection->rollBack();
                $this->exists = true;
            }

            throw $exception;
        }
    }

    protected function performDeleteOnModel(): void
    {
        $voucherId = $this->getRawOriginal($this->getKeyName());

        if (! is_string($voucherId) || $voucherId !== $this->getKey()) {
            throw new AuthorizationException('Invalid voucher deletion identity.');
        }

        $this->setKeysForSaveQuery($this->newModelQuery())->toBase()->delete();

        $this->getConnection()
            ->table((new VoucherUsage)->getTable())
            ->where('voucher_id', $voucherId)
            ->delete();

        app(DeletedVoucherWalletCleanup::class)->purgeDeletedVoucher(
            $voucherId,
            $this->getConnection()->getName() ?? throw new LogicException('Voucher requires a named connection.'),
        );

        $this->exists = false;
    }
}
