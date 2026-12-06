<?php

declare(strict_types=1);

namespace AIArmada\Vouchers\Features\Wallet\Api;

interface DeletedVoucherWalletCleanup
{
    public function purgeDeletedVoucher(string $voucherId, string $connectionName): void;
}
