<?php

declare(strict_types=1);

namespace AIArmada\Vouchers\Features\Lifecycle\Api;

interface VoucherReferenceLock
{
    public function lockExisting(string $voucherId, string $connectionName): void;

    public function assertAbsent(string $voucherId, string $connectionName): void;
}
