<?php

declare(strict_types=1);

namespace AIArmada\Vouchers\Features\Lifecycle\Persistence;

use AIArmada\Vouchers\Features\Lifecycle\Api\VoucherReferenceLock;
use AIArmada\Vouchers\Features\Lifecycle\Models\Voucher;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Str;
use LogicException;

final class VoucherReferenceGuard implements VoucherReferenceLock
{
    public function lockExisting(string $voucherId, string $connectionName): void
    {
        if (! Str::isUuid($voucherId) || $this->referenceQuery($voucherId, $connectionName)->sharedLock()->first(['id']) === null) {
            throw (new ModelNotFoundException)->setModel(Voucher::class, [$voucherId]);
        }
    }

    public function assertAbsent(string $voucherId, string $connectionName): void
    {
        if ($this->referenceQuery($voucherId, $connectionName)->exists()) {
            throw new LogicException('Cannot purge wallet entries for an existing voucher.');
        }
    }

    private function referenceQuery(string $voucherId, string $connectionName): Builder
    {
        $voucher = (new Voucher)->setConnection($connectionName);
        $connection = $voucher->getConnection();

        if ($connection->transactionLevel() < 1) {
            throw new LogicException('Voucher reference operations require an active transaction.');
        }

        return $connection->table($voucher->getTable())->where('id', $voucherId);
    }
}
