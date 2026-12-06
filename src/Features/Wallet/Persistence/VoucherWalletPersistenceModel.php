<?php

declare(strict_types=1);

namespace AIArmada\Vouchers\Features\Wallet\Persistence;

use AIArmada\Vouchers\Features\Lifecycle\Api\VoucherReferenceLock;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use LogicException;

abstract class VoucherWalletPersistenceModel extends Model
{
    /** @param array<string, mixed> $options */
    public function save(array $options = []): bool
    {
        $voucherId = $this->getAttribute('voucher_id');

        if (! is_string($voucherId) || $voucherId === '') {
            throw new InvalidArgumentException('Voucher wallet entry requires a voucher identity.');
        }

        if ($this->exists && $this->isDirty('voucher_id')) {
            throw new InvalidArgumentException('Voucher wallet entry cannot change its voucher identity.');
        }

        if ($this->exists) {
            return parent::save($options);
        }

        return $this->getConnection()->transaction(function () use ($options, $voucherId): bool {
            app(VoucherReferenceLock::class)->lockExisting(
                $voucherId,
                $this->getConnection()->getName() ?? throw new LogicException('Voucher wallet entry requires a named connection.'),
            );

            return parent::save($options);
        });
    }
}
