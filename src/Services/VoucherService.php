<?php

declare(strict_types=1);

namespace AIArmada\Vouchers\Services;

use AIArmada\CommerceSupport\Support\EloquentRecordReference;
use AIArmada\Vouchers\Concerns\NormalizesVoucherCodes;
use AIArmada\Vouchers\Data\VoucherData;
use AIArmada\Vouchers\Data\VoucherUsageData;
use AIArmada\Vouchers\Data\VoucherValidationResult;
use AIArmada\Vouchers\Data\WalletClaimData;
use AIArmada\Vouchers\Exceptions\VoucherNotFoundException;
use AIArmada\Vouchers\Features\CartIntegration\Api\VoucherReservations;
use AIArmada\Vouchers\Features\CartIntegration\Api\VoucherValidation;
use AIArmada\Vouchers\Features\Lifecycle\Api\VoucherCatalog;
use AIArmada\Vouchers\Features\Lifecycle\Api\VoucherCreator;
use AIArmada\Vouchers\Features\Lifecycle\Api\VoucherDeletion;
use AIArmada\Vouchers\Features\Lifecycle\Api\VoucherRedemption;
use AIArmada\Vouchers\Features\Lifecycle\Api\VoucherUpdater;
use AIArmada\Vouchers\Features\Lifecycle\Api\VoucherUsageHistory;
use AIArmada\Vouchers\Features\Lifecycle\Api\VoucherUsageRecorder;
use AIArmada\Vouchers\Features\Wallet\Api\WalletClaim;
use AIArmada\Vouchers\Features\Wallet\Api\WalletRemoval;
use AIArmada\Vouchers\Runtime\VoucherServiceInterface;
use Akaunting\Money\Money;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

class VoucherService implements VoucherServiceInterface
{
    use NormalizesVoucherCodes;

    public function __construct(
        protected VoucherValidation $validator,
        private readonly VoucherCatalog $catalog,
    ) {}

    public function find(string $code, ?string $voucherId = null): ?VoucherData
    {
        return $this->catalog->find($code, $voucherId);
    }

    public function findOrFail(string $code): VoucherData
    {
        $voucher = $this->find($code);

        if (! $voucher) {
            throw VoucherNotFoundException::withCode($code);
        }

        return $voucher;
    }

    public function invalidate(string $code): void
    {
        $this->catalog->invalidate($code);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): VoucherData
    {
        if (isset($data['code']) && is_string($data['code'])) {
            $data['code'] = $this->normalizeCode($data['code']);
        }

        $data['status'] ??= 'active';

        return app(VoucherCreator::class)->handle($data);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(string $code, array $data): VoucherData
    {
        $voucherId = $this->catalog->resolveId($code);

        if ($voucherId === null) {
            throw VoucherNotFoundException::withCode($code);
        }

        return app(VoucherUpdater::class)->handle($voucherId, $data);
    }

    public function delete(string $code): bool
    {
        $voucherId = $this->catalog->resolveId($code);

        return $voucherId !== null && app(VoucherDeletion::class)->handle($voucherId);
    }

    public function validate(string $code, mixed $cart): VoucherValidationResult
    {
        return $this->validator->validate($code, $cart);
    }

    public function getRemainingUses(string $code): int
    {
        return $this->catalog->getRemainingUses($code);
    }

    /**
     * @param  array<string, mixed>|null  $metadata
     */
    public function recordUsage(
        string $code,
        Money $discountAmount,
        ?string $channel = null,
        ?array $metadata = null,
        ?Model $redeemedBy = null,
        ?string $notes = null,
        ?string $voucherId = null
    ): void {
        app(VoucherUsageRecorder::class)->handle(
            code: $code,
            discountAmount: $discountAmount,
            channel: $channel,
            metadata: $metadata,
            redeemedBy: EloquentRecordReference::fromModel($redeemedBy),
            notes: $notes,
            voucherId: $voucherId,
        );
    }

    /**
     * @param  array<string, mixed>|null  $metadata
     */
    public function redeemManually(
        string $code,
        Money $discountAmount,
        ?string $reference = null,
        ?array $metadata = null,
        ?Model $redeemedBy = null,
        ?string $notes = null
    ): void {
        app(VoucherRedemption::class)->redeemManually($code, $discountAmount, $reference, $metadata, EloquentRecordReference::fromModel($redeemedBy), $notes);
    }

    /**
     * @return list<VoucherUsageData>
     */
    public function getUsageHistory(string $code, int $limit = 100): array
    {
        return app(VoucherUsageHistory::class)->handle($code, $limit);
    }

    /**
     * Add a voucher to the owner's wallet.
     *
     * @param  array<string, mixed>|null  $metadata
     */
    public function addToWallet(string $code, Model $holder, ?array $metadata = null): WalletClaimData
    {
        return app(WalletClaim::class)->handle($code, EloquentRecordReference::fromModel($holder) ?? throw new InvalidArgumentException('Wallet holder must be persisted.'), $metadata);
    }

    /**
     * Remove a voucher from the owner's wallet (if not redeemed).
     */
    public function removeFromWallet(string $code, Model $holder): bool
    {
        return app(WalletRemoval::class)->handle(
            $code,
            $holder->getMorphClass(),
            $holder->exists ? (string) $holder->getKey() : '',
        );
    }

    /**
     * Reserve a voucher for a checkout session.
     *
     * Reservations track checkout intent; the locked redemption operation
     * enforces usage limits and records committed usage.
     */
    public function reserve(string $code, string $sessionId, ?string $voucherId = null): void
    {
        app(VoucherReservations::class)->reserve($code, $sessionId, $voucherId);
    }

    public function release(string $code, ?string $sessionId = null, ?string $voucherId = null): void
    {
        app(VoucherReservations::class)->release($code, $sessionId, $voucherId);
    }

    public function redeem(
        string $code,
        string $orderId,
        ?int $discountAmount = null,
        ?string $currency = null,
        ?string $voucherId = null,
    ): void {
        app(VoucherRedemption::class)->redeem($code, $orderId, $discountAmount, $currency, $voucherId);
    }
}
