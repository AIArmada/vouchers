<?php

declare(strict_types=1);

namespace AIArmada\Vouchers\Features\Lifecycle\Api;

interface VoucherRevocation
{
    public function handle(string $code): void;
}
