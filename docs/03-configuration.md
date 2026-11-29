---
title: Configuration
---

# Configuration

Configuration lives in `config/vouchers.php`.

## Database

```php
'database' => [
    'table_prefix' => env('VOUCHERS_TABLE_PREFIX', env('COMMERCE_TABLE_PREFIX', '')),
    'tables' => [
        'vouchers' => 'vouchers',
        'voucher_usage' => 'voucher_usage',
        'voucher_wallets' => 'voucher_wallets',
    ],
    'json_column_type' => env('VOUCHERS_JSON_COLUMN_TYPE', 'jsonb'),
],
```

Use `VOUCHERS_TABLE_PREFIX` when you need a package-specific prefix. Migrations resolve
the JSON column type through `commerce_json_column_type('vouchers', 'jsonb')`, which
prefers `VOUCHERS_JSON_COLUMN_TYPE`, then the shared `COMMERCE_JSON_COLUMN_TYPE`, then this
config value.

## Defaults

```php
'default_currency' => 'MYR',

'code' => [
    'prefix' => env('VOUCHERS_CODE_PREFIX', ''),
    'length' => (int) env('VOUCHERS_CODE_LENGTH', 8),
    'auto_uppercase' => true,
],
```

- `default_currency` is the opinionated package default for money-like voucher fields.
- `code.auto_uppercase` is always enabled, so code matching stays case-insensitive.
- Generated codes sample uniformly from `ABCDEFGHJKLMNPQRSTUVWXYZ23456789` with `random_int`, keeping ambiguous characters such as `0`, `O`, `1`, and `I` out of issued codes. `code.length` covers the random suffix after `code.prefix`.

## Stacking Policies

```php
'stacking' => [
    'mode' => env('VOUCHERS_STACKING_MODE', 'sequential'),
    'rules' => [
        ['type' => 'max_vouchers', 'value' => (int) env('VOUCHERS_MAX_PER_CART', 1)],
        ['type' => 'max_discount_percentage', 'value' => 50],
        ['type' => 'type_restriction', 'max_per_type' => [
            'percentage' => 1,
            'fixed' => 2,
            'free_shipping' => 1,
        ]],
    ],
    'auto_optimize' => false,
    'auto_replace' => true,
    'condition_order' => 50,
],
```

`stacking.mode` is the main operator-facing switch. The package also ships default guardrails for count, max discount percentage, and per-type restrictions.

`StackingPolicy::fromConfig()` is the sole policy construction path. The effective shipped default is sequential application, one voucher per cart, a 50% combined-discount cap, and automatic replacement enabled; removed convenience factories must not be used to bypass this configuration.



### Default Registered Rules

The policy builds these rules from `stacking.rules` via `StackingPolicy::fromConfig()`:

| Type key | Class | Purpose |
|----------|-------|---------|
| `max_vouchers` | `MaxVouchersRule` | Limits total vouchers per cart |
| `max_discount_percentage` | `MaxDiscountPercentageRule` | Caps combined discount % |
| `type_restriction` | `TypeRestrictionRule` | Limits per-type counts |
| `value_threshold` | `ValueThresholdRule` | Requires minimum value |
| `mutual_exclusion` | `MutualExclusionRule` | Prevents incompatible pairs |
| `category_exclusion` | `CategoryExclusionRule` | Excludes product categories |
| `campaign_exclusion` | `CampaignExclusionRule` | Excludes campaign groups |

### Registering Custom Rules

```php
use AIArmada\Cart\Cart;
use AIArmada\Vouchers\Conditions\VoucherCondition;
use AIArmada\Vouchers\Stacking\Contracts\StackingRuleInterface;
use AIArmada\Vouchers\Stacking\StackingDecision;
use Illuminate\Support\Collection;

class MyCustomRule implements StackingRuleInterface
{
    public function getType(): string
    {
        return 'my_custom';
    }

    public function getPriority(): int
    {
        return 100;
    }

    public function evaluate(
        VoucherCondition $newVoucher,
        Collection $existingVouchers,
        Cart $cart,
        array $config,
    ): StackingDecision {
        // Your logic here
        return StackingDecision::allow();
    }
}

```

### Provider Binding

The policy is resolved through the `StackingPolicyInterface` contract binding, so all stacking consumers see the same rule set. If you need to override the built-in policy, rebind the `StackingPolicyInterface` contract in your own service provider.

## Validation

```php
'validation' => [
    'check_user_limit' => true,
    'check_global_limit' => true,
    'check_min_cart_value' => true,
    'check_targeting' => true,
],
```

These checks are on by default. If you relax them, do it deliberately and document the business reason because eligibility behavior changes immediately.

## Tracking

```php
'tracking' => [
    'track_applications' => true,
],
```

Application tracking increments voucher analytics when a code is applied, even before redemption completes.

## Owner Scoping

```php
'owner' => [
    'enabled' => env('VOUCHERS_OWNER_ENABLED', false),
    'include_global' => false,
    'auto_assign_on_create' => true,
],
```

- `enabled` is the only environment-controlled owner toggle.
- `include_global` is intentionally `false` by default, so owner queries do not silently mix in global vouchers.
- `auto_assign_on_create` keeps new vouchers inside the current owner boundary when owner mode is on.

Domain query helpers resolve the current owner from `OwnerContext`. Cross-owner jobs, commands, and administration must wrap each operation in `OwnerContext::withOwner($owner, ...)`; global work must use `OwnerContext::withOwner(null, ...)` explicitly.

## Redemption

```php
'redemption' => [
    'manual_requires_flag' => true,
    'manual_channel' => 'manual',
],
```

Manual redemption is opt-in by default. The package expects manual flows to stay explicit and privileged.

## Reservation

```php
'reservation' => [
    'ttl' => 900,
],
```

Reservation TTL is stored in seconds and defaults to 15 minutes. When owner scoping is enabled, reservation state and locks are partitioned by the effective owner, so different owners can hold independent reservations for the same global voucher.

## Checkout Integration

```php
'checkout' => [
    'block_on_invalid' => false,
],
```

This controls whether checkout should stop immediately when a voucher becomes invalid during checkout orchestration.
When the checkout package is installed, voucher codes are revalidated on its
`CheckoutStarted` event; invalid codes are removed, and this option can block
the checkout with a `VoucherValidationException`.

## Expiry processing

No scheduling is required. Wall-clock expiry is derived: `Voucher::isExpired()`
is the authority, `live()` is the canonical redeemable scope, and
`getEffectiveStatusAttribute()` reports `Expired` for a past-due voucher so the
admin table badge, status filter, and stats tile stay accurate without a sweep.
`VoucherValidator` checks `isExpired()` before it reads status, so a stale
`Active` row can never be redeemed.

To write the terminal `Expired` status for reporting, transition the rows
directly — the transition goes through the voucher state machine, and `Expired`
is terminal, so it is irreversible:

```php
use AIArmada\Vouchers\Features\Lifecycle\Actions\ExpireVoucher;

Voucher::query()
    ->live()
    ->whereNotNull('expires_at')
    ->where('expires_at', '<=', now())
    ->get()
    ->each(fn (Voucher $voucher) => app(ExpireVoucher::class)->handle($voucher->code));
```

## Affiliates Integration

```php
'affiliates' => [
    'enabled' => env('VOUCHERS_AFFILIATES_ENABLED', false),
    'auto_create_voucher' => false,
    'create_on_activation' => true,
    'set_default_voucher_code' => true,
    'code_format' => 'code_only',
    'code_prefix' => 'REF',
    'voucher_defaults' => [
        'type' => 'percentage',
        'value' => 1000,
        'currency' => null,
        'status' => 'active',
    ],
],
```

This block is only relevant when `aiarmada/affiliates` is installed. It controls how affiliate-linked vouchers are seeded and named.

## Lookup Cache

```php
'cache' => [
    'lookup_ttl' => 300,
],
```

`VoucherService::find()` caches positive `VoucherData` lookups for the configured number of seconds. Eloquent voucher creates, updates, code changes, and deletes invalidate their owner-scoped lookup automatically. Providers that update the vouchers table outside Eloquent must call `VoucherService::invalidate($code)` after the write; until then, a cached lookup remains stale by contract. Set `lookup_ttl` to `0` or a negative value to disable the lookup cache.

When owner scoping is enabled, cache keys include the current owner. Global-inclusive lookups bypass this cache because a global fallback can affect multiple owner scopes.
