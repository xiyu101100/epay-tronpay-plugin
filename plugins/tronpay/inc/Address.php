<?php
namespace TronPay;

use InvalidArgumentException;

final class Address
{
    private const ALPHABET='123456789ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz';
    public static function validate($address)
    {
        $bin=self::decode($address);
        if (strlen($bin)!==25 || ord($bin[0])!==0x41) return false;
        return hash('sha256',hash('sha256',substr($bin,0,21),true),true)!==false && hash_equals(substr($bin,21,4),substr(hash('sha256',hash('sha256',substr($bin,0,21),true),true),0,4));
    }
    public static function hex($address)
    {
        $bin=self::decode($address);
        if (!self::validate($address)) throw new InvalidArgumentException('TRON 收款地址无效');
        return strtoupper(bin2hex(substr($bin,0,21)));
    }
    private static function decode($input)
    {
        $bytes=[0];
        for ($i=0,$n=strlen($input);$i<$n;$i++) {
            $p=strpos(self::ALPHABET,$input[$i]); if ($p===false) return '';
            $carry=$p;
            for ($j=count($bytes)-1;$j>=0;$j--) { $carry += $bytes[$j]*58; $bytes[$j]=$carry&255; $carry >>= 8; }
            while ($carry>0) { array_unshift($bytes,$carry&255); $carry >>=8; }
        }
        for ($i=0;$i<strlen($input)-1 && $input[$i]==='1';$i++) array_unshift($bytes,0);
        return call_user_func_array('pack',array_merge(['C*'],$bytes));
    }
}
