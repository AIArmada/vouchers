<?php

declare(strict_types=1);

namespace AIArmada\Vouchers\Features\Lifecycle\Actions;

use AIArmada\CommerceSupport\Support\OwnerContext;
use AIArmada\CommerceSupport\Support\OwnerScopeConfigFactory;
use AIArmada\Vouchers\Concerns\NormalizesVoucherCodes;
use AIArmada\Vouchers\Data\VoucherData;
use AIArmada\Vouchers\Events\VoucherCreated;
use AIArmada\Vouchers\Features\Lifecycle\Api\VoucherCreator;
use AIArmada\Vouchers\Features\Lifecycle\Models\Voucher as VoucherModel;
use AIArmada\Vouchers\Features\Lifecycle\Queries\VoucherSnapshot;
use AIArmada\Vouchers\Features\Lifecycle\States\Active;
use AIArmada\Vouchers\Features\Lifecycle\Support\VoucherAffiliateOwnershipGuard;
use AIArmada\Vouchers\Features\Lifecycle\Support\VoucherInputValidator;
use AIArmada\Vouchers\Support\VoucherCodeGenerator;
use Illuminate\Database\UniqueConstraintViolationException;
use LogicException;
use Lorisleiva\Actions\Concerns\AsAction;
use RuntimeException;

/**
 * Create a new voucher.
 */
final class CreateVoucher implements VoucherCreator
{
    use AsAction;
    use NormalizesVoucherCodes;

    public function __construct(private readonly VoucherInputValidator $validator) {}

    /**
     * Create a new voucher with the given data.
     *
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data): VoucherData
    {
        $this->validator->validate($data);

        if (isset($data['currency']) && is_string($data['currency']) && $data['currency'] !== '') {
            $data['currency'] = mb_strtoupper($data['currency']);
        }

        $codeProvided = isset($data['code']);
        $attempts = $codeProvided ? 1 : 3;

        for ($attempt = 1; $attempt <= $attempts; $attempt++) {
            try {
                return (new VoucherModel)->getConnection()->transaction(function () use ($data): VoucherData {
                    $code = $data['code'] ?? $this->generateCode();
                    $normalizedCode = $this->normalizeCode($code);

                    $createData = [
                        'code' => $normalizedCode,
                        'name' => $data['name'] ?? $normalizedCode,
                        'type' => $data['type'],
                        'value' => $data['value'],
                        'value_config' => $data['value_config'] ?? null,
                        'credit_destination' => $data['credit_destination'] ?? null,
                        'credit_delay_hours' => $data['credit_delay_hours'] ?? 0,
                        'currency' => $data['currency'] ?? config('vouchers.default_currency', 'MYR'),
                        'description' => $data['description'] ?? null,
                        'status' => $data['status'] ?? Active::class,
                        'usage_limit' => $data['usage_limit'] ?? null,
                        'usage_limit_per_user' => $data['usage_limit_per_user'] ?? null,
                        'min_cart_value' => $data['min_cart_value'] ?? null,
                        'max_discount' => $data['max_discount'] ?? null,
                        'starts_at' => $data['starts_at'] ?? null,
                        'expires_at' => $data['expires_at'] ?? null,
                        'metadata' => $data['metadata'] ?? null,
                        'target_definition' => $data['target_definition'] ?? null,
                        'stacking_rules' => $data['stacking_rules'] ?? null,
                        'exclusion_groups' => $data['exclusion_groups'] ?? null,
                        'stacking_priority' => $data['stacking_priority'] ?? 100,
                        'allows_manual_redemption' => $data['allows_manual_redemption'] ?? false,
                        'promotion_id' => $data['promotion_id'] ?? null,
                        'affiliate_id' => $data['affiliate_id'] ?? null,
                        'affiliate_program_id' => $data['affiliate_program_id'] ?? null,
                        'affiliate_commission_type' => $data['affiliate_commission_type'] ?? null,
                        'affiliate_commission_value' => $data['affiliate_commission_value'] ?? null,
                        'affiliate_upline_levels' => $data['affiliate_upline_levels'] ?? null,
                    ];

                    $createData = VoucherAffiliateOwnershipGuard::sanitize($createData);

                    if (OwnerScopeConfigFactory::fromConfig('vouchers.owner')->enabled) {
                        $owner = OwnerContext::resolveConfigured(VoucherModel::ownerScopeConfig());
                        OwnerContext::assertResolvedOrExplicitGlobal($owner);

                        $createData['owner_type'] = $owner?->getMorphClass();
                        $createData['owner_id'] = $owner?->getKey();
                    } elseif (isset($data['owner_type'], $data['owner_id'])) {
                        $createData['owner_type'] = $data['owner_type'];
                        $createData['owner_id'] = $data['owner_id'];
                    }

                    $voucher = new VoucherModel($createData);

                    if (! $voucher->save()) {
                        throw new RuntimeException('Voucher creation was cancelled.');
                    }

                    $snapshot = VoucherSnapshot::fromModel($voucher);

                    $voucher->getConnection()->afterCommit(static function () use ($snapshot): void {
                        event(new VoucherCreated($snapshot));
                    });

                    return $snapshot;
                });
            } catch (UniqueConstraintViolationException $exception) {
                if ($codeProvided || $attempt === $attempts) {
                    throw $exception;
                }
            }
        }

        throw new LogicException('Unable to generate a unique voucher code.');
    }

    private function generateCode(): string
    {
        /** @var string $prefix */
        $prefix = (string) config('vouchers.code.prefix', '');
        $length = (int) config('vouchers.code.length', 8);

        return $this->normalizeCode($prefix . VoucherCodeGenerator::random(max(1, $length)));
    }
}
