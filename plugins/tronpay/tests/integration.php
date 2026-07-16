<?php
require __DIR__.'/../inc/Amount.php';
require __DIR__.'/../inc/Repository.php';

use TronPay\Repository;

final class TestDb {
    private $pdo;
    function __construct() { $this->pdo=new PDO('mysql:host=127.0.0.1;port=33077;dbname=tronpay_test;charset=utf8mb4','root','testroot',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]); }
    function getRow($sql,$params=[]) { $s=$this->pdo->prepare($sql); $s->execute($params); $r=$s->fetch(PDO::FETCH_ASSOC); return $r?:false; }
    function exec($sql,$params=[]) { $s=$this->pdo->prepare($sql); return $s->execute($params); }
    function beginTransaction(){ return $this->pdo->beginTransaction(); }
    function commit(){ return $this->pdo->commit(); }
    function rollBack(){ return $this->pdo->inTransaction()?$this->pdo->rollBack():false; }
    function scalar($sql){ return $this->pdo->query($sql)->fetchColumn(); }
}
function ok($condition,$message) { if (!$condition) { fwrite(STDERR,"FAIL: $message\n"); exit(1); } echo "PASS: $message\n"; }

$db=new TestDb();
$db->exec('SET FOREIGN_KEY_CHECKS=0');
foreach (['pre_tronpay_order','pre_tronpay_amount_lease','pre_tronpay_transaction','pre_tronpay_scan_state'] as $table) $db->exec("TRUNCATE TABLE `$table`");
$repo=new Repository($db);
$base=['address'=>'TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t','decimals'=>6,'suffix_min'=>137,'suffix_max'=>137,'cooldown_seconds'=>3600,'expire_seconds'=>900,'grace_seconds'=>600];
$order=['trade_no'=>'2026071418000000001','channel'=>1,'realmoney'=>'10.25'];

$trx=$repo->allocate($order,$base+['currency'=>'TRX']);
ok((int)$trx['pay_amount_atomic']===10250137,'atomic unique amount allocated exactly');
$again=$repo->allocate($order,$base+['currency'=>'TRX']);
ok($again['pay_amount_atomic']===$trx['pay_amount_atomic'],'same order is idempotent');

$usdtOrder=['trade_no'=>'2026071418000000002','channel'=>2,'realmoney'=>'10.25'];
$usdt=$repo->allocate($usdtOrder,$base+['currency'=>'USDT_TRC20']);
ok($usdt['pay_amount_atomic']===$trx['pay_amount_atomic'],'TRX and USDT pools are independent');

$conflict=false;
try { $repo->allocate(['trade_no'=>'2026071418000000003','channel'=>1,'realmoney'=>'10.25'],$base+['currency'=>'TRX']); } catch (Throwable $e) { $conflict=$e->getMessage()==='当前支付订单较多，请稍后重试'; }
ok($conflict,'finite retries return capacity error');
ok((int)$db->scalar("SELECT COUNT(*) FROM pre_tronpay_amount_lease WHERE currency='TRX'")===1,'conflict does not leak leases');

$db->exec("UPDATE pre_tronpay_amount_lease SET status='RELEASED',cooldown_until=DATE_SUB(NOW(),INTERVAL 1 SECOND) WHERE trade_no=:t",[':t'=>$order['trade_no']]);
$replacement=$repo->allocate(['trade_no'=>'2026071418000000004','channel'=>1,'realmoney'=>'10.25'],$base+['currency'=>'TRX']);
ok((int)$replacement['pay_amount_atomic']===10250137,'amount becomes reusable only after release and cooldown');
ok((int)$db->scalar('SELECT COUNT(*) FROM pre_tronpay_order')===3,'historical orders remain after lease reuse');

echo "INTEGRATION OK\n";
