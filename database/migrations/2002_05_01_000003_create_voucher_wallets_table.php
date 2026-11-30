<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /** @var array<string, string> $tables */
        $tables = config('vouchers.database.tables', []);
        $prefix = (string) config('vouchers.database.table_prefix', '');
        $tableName = $tables['voucher_wallets'] ?? $prefix . 'voucher_wallets';

        $voucherTable = $tables['vouchers'] ?? $prefix . 'vouchers';

        Schema::create($tableName, function (Blueprint $table) use ($voucherTable): void {
            $jsonType = commerce_json_column_type('vouchers', 'jsonb');

            $table->uuid('id')->primary();
            $table->foreignUuid('voucher_id')->constrained($voucherTable)->cascadeOnDelete();
            $table->nullableUuidMorphs('owner');
            $table->nullableUuidMorphs('holder');
            $table->timestampTz('claimed_at')->nullable();
            $table->timestampTz('redeemed_at')->nullable();
            $table->unsignedTinyInteger('active_owner_guard')->nullable()->storedAs('CASE WHEN redeemed_at IS NULL AND owner_type IS NOT NULL AND owner_id IS NOT NULL THEN 1 ELSE NULL END');
            $table->unsignedTinyInteger('active_global_guard')->nullable()->storedAs('CASE WHEN redeemed_at IS NULL AND owner_type IS NULL AND owner_id IS NULL THEN 1 ELSE NULL END');
            $table->{$jsonType}('metadata')->nullable();
            $table->timestampsTz();

            // Indexes for common queries
            // Note: nullableUuidMorphs('owner') already creates index on ['owner_type', 'owner_id']
            // Note: nullableUuidMorphs('holder') already creates index on ['holder_type', 'holder_id']
            $table->index('claimed_at'); // For sorting by claim date
            $table->index('redeemed_at'); // For sorting by redemption date
            $table->index(['voucher_id', 'claimed_at', 'redeemed_at'], 'voucher_wallets_available_idx');
            $table->unique(['owner_type', 'owner_id', 'voucher_id', 'holder_type', 'holder_id', 'active_owner_guard'], 'voucher_wallets_one_active_per_owner_holder');
            $table->unique(['voucher_id', 'holder_type', 'holder_id', 'active_global_guard'], 'voucher_wallets_one_active_per_global_holder');
        });
    }
};
