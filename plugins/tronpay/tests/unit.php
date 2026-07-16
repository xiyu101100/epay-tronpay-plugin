<?php
require __DIR__.'/../inc/Amount.php';
require __DIR__.'/../inc/Address.php';

use TronPay\Amount;
use TronPay\Address;

$tests=0;
function same($expected,$actual,$message) { global $tests; $tests++; if ($expected!==$actual) { fwrite(STDERR,"FAIL: $message\nexpected=".var_export($expected,true)." actual=".var_export($actual,true)."\n"); exit(1); } }
function throws($callable,$message) { global $tests; $tests++; try { $callable(); } catch (Throwable $e) { return; } fwrite(STDERR,"FAIL: $message did not throw\n"); exit(1); }

same(10250000,Amount::decimalToAtomic('10.25'),'decimal to atomic');
same(1,Amount::decimalToAtomic('0.000001'),'minimum unit');
same('10.250137',Amount::format(10250137,6),'six decimal formatting');
same(10250137,Amount::candidate(10250000,137,6),'unique suffix addition');
same(10250100,Amount::candidate(10250000,1,4),'configured decimal step');
throws(function(){ Amount::decimalToAtomic('0.0000001'); },'reject overprecision');
throws(function(){ Amount::decimalToAtomic('1e2'); },'reject exponent notation');
throws(function(){ Amount::decimalToAtomic('-1'); },'reject negative amount');

same(true,Address::validate('TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t'),'official USDT contract is valid Base58Check');
same('41A614F803B6FD780986A42C78EC9C7F77E6DED13C',Address::hex('TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t'),'Base58 to TRON hex');
same(false,Address::validate('TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6x'),'reject invalid checksum');
same(false,Address::validate('not-a-tron-address'),'reject invalid alphabet');

echo "OK ($tests assertions)\n";
