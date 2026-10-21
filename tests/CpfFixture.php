<?php

declare(strict_types=1);

namespace App\Tests;

final class CpfFixture
{
    public static function forEmail(string $email): string
    {
        $digits = str_pad((string)(hexdec(substr(hash('sha256', strtolower($email)), 0, 7)) % 900000000 + 100000000), 9, '0', STR_PAD_LEFT);
        for ($length = 9; $length <= 10; ++$length) {
            $sum = 0;
            for ($i = 0; $i < $length; ++$i) {
                $sum += (int)$digits[$i] * ($length + 1 - $i);
            }
            $digit = ($sum * 10) % 11;
            $digits .= (string)($digit === 10 ? 0 : $digit);
        }
        return $digits;
    }
}
