<?php

declare(strict_types=1);

use AIArmada\CommerceSupport\Support\ConnectionDriver;
use AIArmada\Vouchers\Features\Lifecycle\States\Active;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        /** @var array<string, string> $tables */
        $tables = config('vouchers.database.tables', []);
        $prefix = (string) config('vouchers.database.table_prefix', '');
        $tableName = $tables['vouchers'] ?? $prefix . 'vouchers';

        Schema::create($tableName, function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->nullableUuidMorphs('owner');
            $table->string('code');
            $table->string('global_code_key')->nullable()->storedAs('CASE WHEN owner_type IS NULL AND owner_id IS NULL THEN code ELSE NULL END');
            $table->string('name');
            $table->text('description')->nullable();

            $table->string('type'); // percentage, fixed, free_shipping
            $table->bigInteger('value'); // For percentage: store as basis points (e.g., 10.50% = 1050). For fixed: store as cents
            $jsonType = commerce_json_column_type('vouchers', 'jsonb');
            $table->{$jsonType}('value_config')->nullable();
            $table->string('credit_destination', 50)->nullable();
            $table->integer('credit_delay_hours')->default(0);
            $table->string('currency', 3)->default('MYR');

            // Constraints (in cents)
            $table->bigInteger('min_cart_value')->nullable();
            $table->bigInteger('max_discount')->nullable();

            // Usage limits
            $table->integer('usage_limit')->nullable();
            $table->integer('usage_limit_per_user')->nullable();
            $table->unsignedBigInteger('applied_count')->default(0);
            $table->boolean('allows_manual_redemption')->default(false);

            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->string('status')->default(Active::getMorphClass()); // active, paused, expired, depleted

            $table->{$jsonType}('target_definition')->nullable();
            $table->{$jsonType}('metadata')->nullable();
            $table->{$jsonType}('stacking_rules')->nullable();
            $table->{$jsonType}('exclusion_groups')->nullable();
            $table->integer('stacking_priority')->default(100);
            $table->foreignUuid('promotion_id')->nullable();
            $table->foreignUuid('affiliate_id')->nullable();
            $table->boolean('auto_generated')->default(false);
            $table->uuid('auto_affiliate_id')->nullable()->storedAs('CASE WHEN auto_generated THEN affiliate_id ELSE NULL END');
            $table->unique('auto_affiliate_id', 'vouchers_auto_affiliate_unique');
            $table->foreignUuid('affiliate_program_id')->nullable();

            // Affiliate commission override
            $table->string('affiliate_commission_type')->nullable(); // percentage, fixed, null = use default
            $table->integer('affiliate_commission_value')->nullable(); // basis points or cents
            $table->{$jsonType}('affiliate_upline_levels')->nullable(); // [{"level":1,"share":0.05}]

            $table->timestampTz('paused_at')->nullable();
            $table->timestampTz('depleted_at')->nullable();
            $table->timestampTz('last_activated_at')->nullable();

            $table->timestampsTz();

            $table->index(['starts_at', 'expires_at']);
            // Codes are unique per owner so tenants can reuse names like WELCOME10.
            $table->unique(['owner_type', 'owner_id', 'code'], 'vouchers_owner_code_unique');
            // Note: nullableUuidMorphs('owner') already creates index on ['owner_type', 'owner_id']
            $table->index('code');
            $table->index('type'); // For filtering by voucher type
            $table->index('expires_at'); // For expiration checks
            $table->index(['status', 'starts_at', 'expires_at'], 'vouchers_active_lookup_idx');
            $table->unique('global_code_key', 'vouchers_global_code_unique');
            $table->index('currency');
            $table->index('stacking_priority');
            $table->index('promotion_id');
            $table->index('affiliate_id');
            $table->index('affiliate_program_id');
            $table->index('paused_at');
            $table->index('depleted_at');
            $table->index('last_activated_at');
        });

        // Optional: create GIN indexes when using jsonb on PostgreSQL
        $jsonColumnType = commerce_json_column_type('vouchers', 'jsonb');

        if (
            $jsonColumnType === 'jsonb'
            && ConnectionDriver::name(Schema::getConnection()) === 'pgsql'
        ) {
            DB::statement("CREATE INDEX vouchers_metadata_gin_index ON \"{$tableName}\" USING GIN (\"metadata\")");
            DB::statement("CREATE INDEX vouchers_target_definition_gin_index ON \"{$tableName}\" USING GIN (\"target_definition\")");
            DB::statement("CREATE INDEX vouchers_stacking_rules_gin_index ON \"{$tableName}\" USING GIN (\"stacking_rules\")");
            DB::statement("CREATE INDEX vouchers_exclusion_groups_gin_index ON \"{$tableName}\" USING GIN (\"exclusion_groups\")");
        }
    }
};
