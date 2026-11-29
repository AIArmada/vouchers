<?php

declare(strict_types=1);

namespace AIArmada\Vouchers;

use AIArmada\Cart\Facades\Cart as CartFacade;
use AIArmada\Cart\Runtime\CartManagerInterface;
use AIArmada\Cart\Services\CartConditionResolver;
use AIArmada\Vouchers\Conditions\VoucherCondition;
use AIArmada\Vouchers\Data\VoucherData;
use AIArmada\Vouchers\Facades\Voucher;
use AIArmada\Vouchers\Features\CartIntegration\Api\VoucherValidation;
use AIArmada\Vouchers\Features\CartIntegration\EntryPoints\CartManagerWithVouchers;
use AIArmada\Vouchers\Features\Lifecycle\Support\OrdersTableAvailability;
use AIArmada\Vouchers\Platform\ExtensionRegistry;
use AIArmada\Vouchers\Platform\FeatureCatalog;
use AIArmada\Vouchers\Platform\FeatureModule;
use AIArmada\Vouchers\Runtime\VoucherServiceInterface;
use AIArmada\Vouchers\Services\VoucherService;
use AIArmada\Vouchers\Stacking\Contracts\StackingPolicyInterface;
use AIArmada\Vouchers\Stacking\StackingPolicy;
use AIArmada\Vouchers\Support\VoucherRulesFactory;
use RuntimeException;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

final class VoucherServiceProvider extends PackageServiceProvider
{
    /** @var list<FeatureModule> */
    private array $modules = [];

    public function configurePackage(Package $package): void
    {
        $package
            ->name('vouchers')
            ->hasConfigFile()
            ->runsMigrations()
            ->discoversMigrations();
    }

    public function packageRegistered(): void
    {
        $this->registerFeatures();

        $this->app->singleton(VoucherService::class);
        $this->app->scoped(OrdersTableAvailability::class);
        $this->app->singleton(Services\VoucherDiscountCalculator::class);
        $this->app->singleton(VoucherRulesFactory::class, static fn () => new VoucherRulesFactory);

        // Bind interface for checkout package integration
        $this->app->bind(VoucherServiceInterface::class, VoucherService::class);
        $this->app->bind(StackingPolicyInterface::class, static fn (): StackingPolicy => StackingPolicy::fromConfig(
            (array) config('vouchers.stacking', [])
        ));

        $this->app->resolving(CartConditionResolver::class, function (CartConditionResolver $resolver): void {
            $resolver->register(function (mixed $payload) {
                if ($payload instanceof VoucherCondition) {
                    $cartCondition = $payload->toCartCondition();

                    return $payload->isDynamic() ? $cartCondition->withoutRules() : $cartCondition;
                }

                if ($payload instanceof VoucherData) {
                    return (new VoucherCondition($payload, dynamic: false))
                        ->toCartCondition();
                }

                if (is_array($payload)) {
                    $code = $payload['voucher_code'] ?? $payload['code'] ?? null;

                    if (is_string($code) && $code !== '' && ($voucherData = Voucher::find($code))) {
                        /** @var int $conditionOrder */
                        $conditionOrder = config('vouchers.stacking.condition_order', 50);
                        $order = isset($payload['order']) && is_int($payload['order'])
                            ? $payload['order']
                            : $conditionOrder;

                        return (new VoucherCondition($voucherData, $order, dynamic: false))
                            ->toCartCondition();
                    }
                }

                if (is_string($payload) && str_starts_with($payload, 'voucher:')) {
                    $code = mb_substr($payload, 8);

                    if ($code !== '' && ($voucherData = Voucher::find($code))) {
                        return (new VoucherCondition($voucherData, dynamic: false))
                            ->toCartCondition();
                    }
                }

                return null;
            }, 100);
        });

        $this->app->bind('voucher', VoucherService::class);
    }

    public function packageBooted(): void
    {
        foreach ($this->modules as $module) {
            $module->boot($this->app);
        }

        $this->app->extend('cart', function (CartManagerInterface $manager): CartManagerInterface {
            if ($manager instanceof CartManagerWithVouchers) {
                return $manager;
            }

            $proxy = CartManagerWithVouchers::fromCartManager($manager);

            CartFacade::clearResolvedInstance('cart');

            return $proxy;
        });
    }

    private function registerFeatures(): void
    {
        $catalog = FeatureCatalog::load(dirname(__DIR__), __NAMESPACE__);
        $this->app->singleton(ExtensionRegistry::class, fn ($app): ExtensionRegistry => new ExtensionRegistry($app, $catalog['extensions']));

        foreach (array_keys($catalog['features']) as $feature) {
            $module = $this->app->make(__NAMESPACE__ . '\\Features\\' . $feature . '\\FeatureModule');

            if (! $module instanceof FeatureModule) {
                throw new RuntimeException('Invalid voucher feature module: ' . $feature);
            }

            $module->register($this->app);
            $this->modules[] = $module;
        }
    }

    /**
     * @return array<string>
     */
    public function provides(): array
    {
        return [
            VoucherService::class,
            VoucherServiceInterface::class,
            VoucherValidation::class,
            StackingPolicyInterface::class,
            Services\VoucherDiscountCalculator::class,
            VoucherRulesFactory::class,
            'voucher',
        ];
    }
}
