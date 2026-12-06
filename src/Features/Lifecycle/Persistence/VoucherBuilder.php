<?php

declare(strict_types=1);

namespace AIArmada\Vouchers\Features\Lifecycle\Persistence;

use AIArmada\Vouchers\Features\Lifecycle\Models\Voucher;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

/** @extends Builder<Voucher> */
final class VoucherBuilder extends Builder
{
    public function delete(): never
    {
        throw new LogicException('Delete vouchers through DeleteVoucher or model deletion.');
    }

    public function forceDelete(): never
    {
        throw new LogicException('Delete vouchers through DeleteVoucher or model deletion.');
    }

    public function truncate(): never
    {
        throw new LogicException('Voucher truncation bypasses dependent cleanup.');
    }
}
