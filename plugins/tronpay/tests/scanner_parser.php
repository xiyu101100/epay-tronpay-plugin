<?php
date_default_timezone_set('Asia/Shanghai');
require __DIR__.'/../inc/Amount.php'; require __DIR__.'/../inc/Repository.php'; require __DIR__.'/../inc/TronGridClient.php'; require __DIR__.'/../inc/Scanner.php';
final class Db { private $p; function __construct(){ $this->p=new PDO('mysql:host=127.0.0.1;port=33077;dbname=tronpay_test;charset=utf8mb4','root','testroot',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]); } function getRow($q,$v=[]){$s=$this->p->prepare($q);$s->execute($v);return $s->fetch(PDO::FETCH_ASSOC)?:false;} function exec($q,$v=[]){$s=$this->p->prepare($q);return $s->execute($v);} function scalar($q){return $this->p->query($q)->fetchColumn();} }
$GLOBALS['notified']=0;
function processNotify($order,$hash){$GLOBALS['notified']++;}
function assertTrue($v,$m){if(!$v){fwrite(STDERR,"FAIL: $m\n");exit(1);}echo "PASS: $m\n";}
function scanner(Db $db,array $cfg){$r=new ReflectionClass(TronPay\Scanner::class);$s=$r->newInstanceWithoutConstructor();foreach(['db'=>$db,'cfg'=>$cfg] as $k=>$v){$p=$r->getProperty($k);$p->setAccessible(true);$p->setValue($s,$v);}return [$s,$r->getMethod('process')];}
$db=new Db(); $db->exec('CREATE TABLE IF NOT EXISTS pre_order (trade_no CHAR(19) PRIMARY KEY,status TINYINT NOT NULL DEFAULT 0) ENGINE=InnoDB'); foreach(['pre_tronpay_order','pre_tronpay_amount_lease','pre_tronpay_transaction','pre_order'] as $t)$db->exec("TRUNCATE TABLE `$t`");
$now=time()*1000; $address='TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t';
$db->exec("INSERT INTO pre_tronpay_order (trade_no,channel_id,currency,network,receive_address,base_amount_atomic,pay_amount_atomic,display_decimals,status,expires_at,grace_ends_at,created_at,updated_at) VALUES ('2026071418000000099',1,'USDT_TRC20','TRON_MAINNET',:a,10000000,10250137,6,'PENDING',DATE_ADD(NOW(),INTERVAL 15 MINUTE),DATE_ADD(NOW(),INTERVAL 25 MINUTE),DATE_SUB(NOW(),INTERVAL 1 MINUTE),NOW())",[':a'=>$address]);
$db->exec("INSERT INTO pre_order (trade_no,status) VALUES ('2026071418000000099',0)");
$cfg=['currency'=>'USDT_TRC20','address'=>$address,'confirmations'=>19,'tolerance_atomic'=>0]; [$scanner,$method]=scanner($db,$cfg);$method->setAccessible(true);
$wrong=['transaction_id'=>str_repeat('a',64),'token_info'=>['address'=>'TWrongContract'],'to'=>$address,'value'=>'10250137','block_number'=>100,'block_timestamp'=>$now];
$method->invoke($scanner,$wrong,110); assertTrue((int)$db->scalar('SELECT COUNT(*) FROM pre_tronpay_transaction')===0,'reject non-official TRC20 contract');
$good=$wrong;$good['transaction_id']=str_repeat('b',64);$good['token_info']['address']=TronPay\TronGridClient::USDT_CONTRACT;
$method->invoke($scanner,$good,110);assertTrue((int)$db->scalar('SELECT COUNT(*) FROM pre_tronpay_transaction')===1,'persist official USDT transfer once');
assertTrue($db->scalar("SELECT status FROM pre_tronpay_order WHERE trade_no='2026071418000000099'")==='CONFIRMING','insufficient confirmations do not complete order');
$method->invoke($scanner,$good,130);assertTrue((int)$db->scalar('SELECT COUNT(*) FROM pre_tronpay_transaction')===1,'transaction hash is idempotent');
assertTrue((int)$db->scalar("SELECT confirmations FROM pre_tronpay_transaction WHERE tx_hash='".str_repeat('b',64)."'")===31,'duplicate scan refreshes confirmations');
assertTrue($db->scalar("SELECT status FROM pre_tronpay_order WHERE trade_no='2026071418000000099'")==='PAID','later confirmations complete the matched order');
assertTrue($GLOBALS['notified']===1,'confirmed transaction invokes epay notification once');
echo "SCANNER PARSER OK\n";
