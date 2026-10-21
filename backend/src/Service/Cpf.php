<?php

declare(strict_types=1);

namespace App\Service;

final class Cpf
{
    public static function normalize(string $value): string
    {
        $value = trim($value);
        if (!preg_match('/^(?:[0-9]{11}|[0-9]{3}\.[0-9]{3}\.[0-9]{3}-[0-9]{2})$/D', $value)) {
            throw new \InvalidArgumentException('Informe um CPF válido.');
        }
        $digits = str_replace(['.', '-'], '', $value);
        if (preg_match('/^([0-9])\1{10}$/D', $digits)) {
            throw new \InvalidArgumentException('Informe um CPF válido.');
        }
        for ($length = 9; $length <= 10; ++$length) {
            $sum = 0;
            for ($i = 0; $i < $length; ++$i) {
                $sum += (int)$digits[$i] * ($length + 1 - $i);
            }
            $digit = ($sum * 10) % 11;
            if ((int)$digits[$length] !== ($digit === 10 ? 0 : $digit)) {
                throw new \InvalidArgumentException('Informe um CPF válido.');
            }
        }
        return $digits;
    }
}
