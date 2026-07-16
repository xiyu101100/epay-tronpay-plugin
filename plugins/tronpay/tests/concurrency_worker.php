<?php
require __DIR__.'/../inc/Amount.php'; require __DIR__.'/../inc/Repository.php';
final class Db { private $p; function __construct(){ $this->p=new PDO('mysql:host=127.0.0.1;port=33077;dbname=tronpay_test;charset=utf8mb4','root','testroot',[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]); } function getRow($q,$v=[]){$s=$this->p->prepare($q);$s->execute($v);return $s->fetch(PDO::FETCH_ASSOC)?:false;} function exec($q,$v=[]){$s=$this->p->prepare($q);return $s->execute($v);} function beginTransaction(){return $this->p->beginTransaction();} function commit(){return $this->p->commit();} function rollBack(){return $this->p->inTransaction()?$this->p->rollBack():false;} }
$id=(int)$argv[1]; $trade='20260714'.str_pad((string)$id,11,'0',STR_PAD_LEFT);
$cfg=['currency'=>'TRX','address'=>'TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t','decimals'=>6,'suffix_min'=>1,'suffix_max'=>99999,'cooldown_seconds'=>3600,'expire_seconds'=>900,'grace_seconds'=>600];
try { $row=(new TronPay\Repository(new Db()))->allocate(['trade_no'=>$trade,'channel'=>1,'realmoney'=>'10.25'],$cfg); echo $row['pay_amount_atomic']; } catch(Throwable $e) { fwrite(STDERR,$e->getMessage()); exit(1); }
