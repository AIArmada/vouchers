<?php

declare(strict_types=1);

namespace AIArmada\Vouchers\Features\CartIntegration;

use AIArmada\Cart\Conditions\ConditionProviderRegistry;
use AIArmada\Vouchers\Features\CartIntegration\Actions\ApplyVoucherToCart;
use AIArmada\Vouchers\Features\CartIntegration\Actions\ManageVoucherReservations;
use AIArmada\Vouchers\Features\CartIntegration\Actions\RemoveVoucherFromCart;
use AIArmada\Vouchers\Features\CartIntegration\Api\CartVoucherApplicator;
use AIArmada\Vouchers\Features\CartIntegration\Api\CartVoucherConditions;
use AIArmada\Vouchers\Features\CartIntegration\Api\CartVoucherRemoval;
use AIArmada\Vouchers\Features\CartIntegration\Api\VoucherReservations;
use AIArmada\Vouchers\Features\CartIntegration\Api\VoucherValidation;
use AIArmada\Vouchers\Features\CartIntegration\EntryPoints\Listeners\ValidateVoucherOnCheckout;
use AIArmada\Vouchers\Features\CartIntegration\Extensions\VoucherConditionProvider;
use AIArmada\Vouchers\Features\CartIntegration\Queries\ReadCartVoucherConditions;
use AIArmada\Vouchers\Features\CartIntegration\Queries\VoucherValidator;
use Illuminate\Contracts\Events\Dispatcher;
use Illuminate\Support\ServiceProvider;

final class FeatureServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $app = $this->app;

        $app->singleton(VoucherValidation::class, VoucherValidator::class);
        $app->singleton(VoucherConditionProvider::class);
        $app->bind(VoucherReservations::class, ManageVoucherReservations::class);
        $app->bind(CartVoucherApplicator::class, ApplyVoucherToCart::class);
        $app->bind(CartVoucherConditions::class, ReadCartVoucherConditions::class);
        $app->bind(CartVoucherRemoval::class, RemoveVoucherFromCart::class);
    }

    public function boot(): void
    {
        $app = $this->app;

        if (class_exists(ConditionProviderRegistry::class)) {
            $app->make(ConditionProviderRegistry::class)->register(VoucherConditionProvider::class);
        }

        $event = 'AIArmada\\Checkout\\Events\\CheckoutStarted';

        if (class_exists($event)) {
            $app->make(Dispatcher::class)->listen($event, ValidateVoucherOnCheckout::class);
        }
    }
}
