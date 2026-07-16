<?php
namespace TronPay;

use InvalidArgumentException;

final class Amount
{
    const SCALE = 1000000;

    public static function decimalToAtomic($value)
    {
        $value = trim((string)$value);
        if (!preg_match('/^(0|[1-9][0-9]*)(?:\.([0-9]{1,6}))?$/', $value, $m)) {
            throw new InvalidArgumentException('金额必须是非负数且最多包含 6 位小数');
        }
        $fraction = isset($m[2]) ? str_pad($m[2], 6, '0') : '000000';
        $whole = $m[1];
        if (strlen($whole) > 12) throw new InvalidArgumentException('金额过大');
        return ((int)$whole * self::SCALE) + (int)$fraction;
    }

    public static function format($atomic, $decimals = 6)
    {
        $atomic = (int)$atomic;
        $text = intdiv($atomic, self::SCALE).'.'.str_pad((string)($atomic % self::SCALE), 6, '0', STR_PAD_LEFT);
        if ($decimals < 6) $text = substr($text, 0, strlen($text) - (6 - $decimals));
        return $text;
    }

    public static function candidate($baseAtomic, $suffix, $decimals)
    {
        $unit = 10 ** (6 - $decimals);
        return intdiv((int)$baseAtomic, $unit) * $unit + ((int)$suffix * $unit);
    }
}
