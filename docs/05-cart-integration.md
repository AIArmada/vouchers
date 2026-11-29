---
title: Cart Integration
---

# Cart Integration

This deep dive covers how vouchers enter, stay in, and get revalidated inside the cart pipeline.

The vouchers service provider decorates the cart manager with voucher operations owned by the `CartIntegration` feature. The Cart facade exposes these operations automatically when the package is registered.

To work directly with an existing cart instance, construct `AIArmada\Vouchers\Features\CartIntegration\EntryPoints\CartWithVouchers` around that instance. This entry point also accepts a custom stacking policy through `setStackingPolicy()`.

## Applying Vouchers

### Via Cart Facade

```php
use AIArmada\Cart\Facades\Cart;

try {
    Cart::applyVoucher('SUMMER2024');
} catch (\AIArmada\Vouchers\Exceptions\InvalidVoucherException $e) {
    // Handle invalid voucher
    echo $e->getMessage();
}
```

#### With Custom Order

The order parameter determines when the voucher is calculated relative to other cart conditions:

```php
// Apply voucher with order 50 (default is 100)
Cart::applyVoucher('SUMMER2024', 50);
```

Lower order = applied earlier in the calculation chain.

### Via ApplyVoucherToCart Action

```php
use AIArmada\Vouchers\Features\CartIntegration\Actions\ApplyVoucherToCart;
use AIArmada\Cart\Facades\Cart;
use AIArmada\Vouchers\Exceptions\InvalidVoucherException;

try {
    $condition = ApplyVoucherToCart::run(
        cart: Cart::getCartInstance('default', $cartIdentifier),
        code: 'SUMMER2024',
    );

    // $condition is a VoucherCondition with full access to
    // discount calculation, targeting, and stacking state
    $calculatedValue = $condition->getCalculatedValue($subtotal);
} catch (InvalidVoucherException $e) {
    // Voucher was rejected by validation or stacking policy
}
```

The Action is the canonical entrypoint. It delegates to `ValidateVoucherCode::run()` for eligibility, runs the `StackingPolicy` to enforce stacking policy, and auto-replaces conflicting vouchers when `stacking.auto_replace` is enabled.

Codes read from cart metadata are revalidated on every cart read by `VoucherConditionProvider`. The provider seeds stacking with vouchers already applied directly to the cart, evaluates the same `StackingPolicy` sequentially, honors an explicit `target_definition` for monetary vouchers, and emits truthful percentage or fixed values. A voucher `max_discount` is carried as the cart condition's `maxDiscount` cap, so percentage discounts recalculate against the current cart base while never exceeding the voucher-wide maximum. A metadata code denied by stacking is never materialized as a cart condition.

Free shipping vouchers use the cart's `free-shipping` condition application at the shipping phase instead of storing a shipping amount. The cart waives the shipping charge calculated in that same calculation, so adding, changing, or removing shipping after voucher application keeps the waiver correct and never discounts merchandise. `getCalculatedValue()` returns `0` for a free shipping voucher because the waiver is not a monetary line discount; checkout still records it as a non-monetary free-shipping commitment.

## Removing Vouchers

### Via Cart Facade

```php
// Remove specific voucher
Cart::removeVoucher('SUMMER2024');

// Remove all vouchers
Cart::clearVouchers();
```

### Via RemoveVoucherFromCart Action

```php
use AIArmada\Vouchers\Features\CartIntegration\Actions\RemoveVoucherFromCart;
use AIArmada\Cart\Facades\Cart;

RemoveVoucherFromCart::run(
    cart: Cart::getCartInstance('default', $cartIdentifier),
    code: 'SUMMER2024',
);
```

The Action handles dynamic and static conditions and dispatches `VoucherRemoved` automatically.

## Checking Vouchers

```php
// Check if any voucher is applied
if (Cart::hasVoucher()) {
    echo "Cart has vouchers";
}

// Check for specific voucher
if (Cart::hasVoucher('SUMMER2024')) {
    echo "SUMMER2024 is applied";
}

// Get applied voucher codes
$codes = Cart::getAppliedVoucherCodes();
// ['SUMMER2024', 'FREESHIP']

// Get voucher conditions
$vouchers = Cart::getAppliedVouchers();
foreach ($vouchers as $voucherCondition) {
    echo $voucherCondition->getVoucherCode();
    echo $voucherCondition->getCalculatedValue($subtotal);
}
```

## Getting Voucher Discount

`getVoucherDiscount()` returns the discount in minor units (cents) for the cart currency:

```php
use AIArmada\CommerceSupport\Support\MoneyFormatter;

// Get total discount from all vouchers
$discount = Cart::getVoucherDiscount(); // 3000 minor units

echo "You save: " . MoneyFormatter::formatMinor((int) $discount, 'MYR');
```

## Voucher Limits

```php
// Check if cart can accept more vouchers
if (Cart::canAddVoucher()) {
    // Show voucher input
}

// Get remaining slots from the configured stacking rule
$maxVouchers = collect(config('vouchers.stacking.rules', []))
    ->firstWhere('type', 'max_vouchers')['value'] ?? 3;
$currentCount = count(Cart::getAppliedVouchers());
$remaining = $maxVouchers - $currentCount;
```

## Validating Applied Vouchers

After modifying the cart, validate that vouchers are still applicable:

```php
// Remove items from cart
Cart::remove($itemId);

// Validate vouchers (removes invalid ones)
$removedVouchers = Cart::validateAppliedVouchers();

if (count($removedVouchers) > 0) {
    echo "Some vouchers were removed: " . implode(', ', $removedVouchers);
}
```

## Multiple Vouchers

### Configuration

```php
// config/vouchers.php
'stacking' => [
    'mode' => 'sequential',
    'rules' => [
        ['type' => 'max_vouchers', 'value' => 1],
        ['type' => 'max_discount_percentage', 'value' => 50],
        ['type' => 'type_restriction', 'max_per_type' => [
            'percentage' => 1,
            'fixed' => 2,
            'free_shipping' => 1,
        ]],
    ],
    'auto_replace' => true, // Replace conflicting vouchers instead of throwing
],
```

### Stacking Behavior

When `stacking.mode` is `sequential`, vouchers are applied one after another:

```php
// Cart subtotal: RM100.00

// Apply 20% discount first
Cart::applyVoucher('SAVE20'); // -RM20.00, subtotal now RM80.00

// Apply RM10 discount next
Cart::applyVoucher('FLAT10'); // -RM10.00, subtotal now RM70.00

// Total discount: RM30.00
```

## Condition Order

Control when vouchers are calculated:

```php
// config/vouchers.php
'stacking' => [
    'condition_order' => 50, // Vouchers calculate after order 50
],
```

Example calculation chain:
1. Fee (order 25) — +RM5.00
2. Voucher (order 50) — -20%
3. Shipping (order 75) — +RM10.00
4. Tax (order 100) — +6%

## Events

Listen for voucher events:

```php
use AIArmada\Vouchers\Events\VoucherApplied;
use AIArmada\Vouchers\Events\VoucherRemoved;

Event::listen(VoucherApplied::class, function ($event) {
    $cart = $event->cart;
    $voucherData = $event->voucher;
    
    // Log or track application
    Log::info("Voucher {$voucherData->code} applied to cart");
});

Event::listen(VoucherRemoved::class, function ($event) {
    $cart = $event->cart;
    $voucherData = $event->voucher;
    
    Log::info("Voucher {$voucherData->code} removed from cart");
});
```

## Exception Handling

```php
use AIArmada\Vouchers\Exceptions\InvalidVoucherException;
use AIArmada\Vouchers\Exceptions\VoucherNotFoundException;
use AIArmada\Vouchers\Exceptions\VoucherExpiredException;
use AIArmada\Vouchers\Exceptions\VoucherUsageLimitException;

try {
    Cart::applyVoucher($code);
    
    return response()->json([
        'success' => true,
        'discount' => Cart::getVoucherDiscount(),
    ]);
} catch (VoucherNotFoundException $e) {
    return response()->json([
        'error' => 'Voucher not found',
    ], 404);
} catch (VoucherExpiredException $e) {
    return response()->json([
        'error' => 'Voucher has expired',
    ], 422);
} catch (VoucherUsageLimitException $e) {
    return response()->json([
        'error' => 'Voucher usage limit reached',
    ], 422);
} catch (InvalidVoucherException $e) {
    return response()->json([
        'error' => $e->getMessage(),
    ], 422);
}
```

## Cart Totals with Vouchers

```php
// Get totals
$subtotal = Cart::subtotal();       // \Akaunting\Money\Money, before conditions
$total = Cart::total();             // \Akaunting\Money\Money, after all conditions
$voucherDiscount = Cart::getVoucherDiscount(); // minor units

// Display
echo "Subtotal: " . $subtotal->format();
echo "Discount: -" . MoneyFormatter::formatMinor((int) $voucherDiscount, $total->getCurrency()->getCurrency());
echo "Total: " . $total->format();
```

## Persistence

Applied vouchers are stored in the cart session and persist across page loads. When the cart is restored from the session, voucher conditions are automatically restored.

```php
// Vouchers persist with cart
Cart::applyVoucher('SUMMER2024');

// ... user navigates away and returns ...

// Voucher is still applied
Cart::hasVoucher('SUMMER2024'); // true
```

## Affiliates Integration

When `aiarmada/affiliates` is installed, the vouchers package can auto-create vouchers for
affiliates and attach affiliate data from voucher metadata.

```php
// config/vouchers.php
'affiliates' => [
    'enabled' => true,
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
