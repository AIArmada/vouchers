<?php

declare(strict_types=1);

namespace AIArmada\Vouchers\Support;

use InvalidArgumentException;

final class VoucherCodeGenerator
{
    public const string ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public static function random(int $length): string
    {
        if ($length < 1) {
            throw new InvalidArgumentException('Voucher code length must be at least one character.');
        }

        $maxIndex = mb_strlen(self::ALPHABET) - 1;
        $code = '';

        for ($position = 0; $position < $length; $position++) {
            $code .= self::ALPHABET[random_int(0, $maxIndex)];
        }

        return $code;
    }
}
