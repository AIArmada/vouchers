<?php

declare(strict_types=1);

namespace AIArmada\Vouchers\Features\CartIntegration\Actions;

use AIArmada\CommerceSupport\Support\OwnerContext;
use AIArmada\CommerceSupport\Support\OwnerScopeConfigFactory;
use AIArmada\CommerceSupport\Support\OwnerScopeKey;
use AIArmada\Vouchers\Exceptions\VoucherNotFoundException;
use AIArmada\Vouchers\Features\CartIntegration\Api\VoucherReservations;
use AIArmada\Vouchers\Features\Lifecycle\Api\VoucherCatalog;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Cache;

final class ManageVoucherReservations implements VoucherReservations
{
    public function __construct(private readonly VoucherCatalog $catalog) {}

    public function reserve(string $code, string $sessionId, ?string $voucherId = null): void
    {
        $id = $this->catalog->resolveId($code, $voucherId);

        if ($id === null) {
            throw VoucherNotFoundException::withCode($code);
        }

        $ownerKey = $this->ownerKey();
        $cacheKey = $this->reservationCacheKey($id, $sessionId, $ownerKey);
        $sessionsKey = $this->reservationSessionsCacheKey($id, $ownerKey);
        $ttl = max(1, (int) config('vouchers.reservation.ttl', 900));

        $this->guardSessionIndex($sessionsKey, function () use ($sessionsKey, $sessionId, $ttl, $cacheKey, $id): void {
            $now = CarbonImmutable::now();

            Cache::put($cacheKey, [
                'voucher_id' => $id,
                'session_id' => $sessionId,
                'reserved_at' => $now->toIso8601String(),
            ], $ttl);

            $sessionIds = $this->sessionIndex($sessionsKey);

            $sessionIds = array_filter(
                $sessionIds,
                static fn (mixed $sessionExpiresAt): bool => is_int($sessionExpiresAt)
                    && $sessionExpiresAt > $now->getTimestamp(),
            );

            $sessionIds[$sessionId] = $now->addSeconds($ttl)->getTimestamp();

            Cache::put($sessionsKey, $sessionIds, $ttl);
        });
    }

    /**
     * Release a voucher reservation.
     *
     * With owner scoping enabled, an unscoped release clears the effective
     * owner's reservation partition only.
     *
     * @param  string|null  $sessionId  When provided, only releases that session's reservation
     */
    public function release(string $code, ?string $sessionId = null, ?string $voucherId = null): void
    {
        $id = $this->catalog->resolveId($code, $voucherId);

        if ($id === null) {
            return;
        }

        $ownerKey = $this->ownerKey();
        $sessionsKey = $this->reservationSessionsCacheKey($id, $ownerKey);

        if ($sessionId !== null) {
            $ttl = max(1, (int) config('vouchers.reservation.ttl', 900));

            $this->guardSessionIndex($sessionsKey, function () use ($sessionsKey, $sessionId, $ttl, $id, $ownerKey): void {
                Cache::forget($this->reservationCacheKey($id, $sessionId, $ownerKey));
                $sessionIds = $this->sessionIndex($sessionsKey);

                unset($sessionIds[$sessionId]);

                if ($sessionIds === []) {
                    Cache::forget($sessionsKey);
                } else {
                    Cache::put($sessionsKey, $sessionIds, $ttl);
                }
            });

            return;
        }

        $this->guardSessionIndex($sessionsKey, function () use ($sessionsKey, $id, $ownerKey): void {
            foreach (array_keys($this->sessionIndex($sessionsKey)) as $sid) {
                if (is_string($sid) && $sid !== '') {
                    Cache::forget($this->reservationCacheKey($id, $sid, $ownerKey));
                }
            }

            Cache::forget($sessionsKey);
        });
    }

    /**
     * @param  Closure(): void  $callback
     */
    private function guardSessionIndex(string $sessionsKey, Closure $callback): void
    {
        $lock = Cache::lock($sessionsKey . ':lock', 10);

        $lock->block(5, $callback);
    }

    /** @return array<string, int> */
    private function sessionIndex(string $sessionsKey): array
    {
        $sessions = Cache::get($sessionsKey, []);

        return is_array($sessions) ? $sessions : [];
    }

    private function ownerKey(): string
    {
        if (! OwnerScopeConfigFactory::fromConfig('vouchers.owner')->enabled) {
            return OwnerScopeKey::GLOBAL;
        }

        return OwnerScopeKey::forOwner(OwnerContext::resolve());
    }

    private function reservationCacheKey(string $voucherId, string $sessionId, string $ownerKey): string
    {
        return $ownerKey === OwnerScopeKey::GLOBAL
            ? "voucher_reservation:{$voucherId}:{$sessionId}"
            : "voucher_reservation:{$ownerKey}:{$voucherId}:{$sessionId}";
    }

    private function reservationSessionsCacheKey(string $voucherId, string $ownerKey): string
    {
        return $ownerKey === OwnerScopeKey::GLOBAL
            ? "voucher_reservation_sessions:{$voucherId}"
            : "voucher_reservation_sessions:{$ownerKey}:{$voucherId}";
    }
}
