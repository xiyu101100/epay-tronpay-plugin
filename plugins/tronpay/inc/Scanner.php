<?php
namespace TronPay;

use Exception;

final class Scanner
{
    private $db; private $client; private $cfg;
    public function __construct($db, TronGridClient $client, array $cfg) { $this->db=$db; $this->client=$client; $this->cfg=$cfg; }
    public function scan()
    {
        $currency=$this->cfg['currency']; $address=$this->cfg['address'];
        $state=$this->db->getRow('SELECT * FROM pre_tronpay_scan_state WHERE channel_id=:c AND currency=:u AND receive_address=:a', [':c'=>$this->cfg['channel_id'],':u'=>$currency,':a'=>$address]);
        $minMs=(time()-max(3600,$this->cfg['scan_lookback_seconds']))*1000;
        try {
            // Always start from the current time window. Persisted pagination
            // fingerprints belong to an older result set and can skip new transfers.
            $page=$this->client->transfers($currency,$address,$minMs,null);
            // transfers() requests only_confirmed=true. TronGrid therefore
            // returns Solidity-confirmed transactions; a separate latest-block
            // POST is unnecessary and is frequently blocked by hosting routes.
            $lastBlock=$state?(int)$state['last_block']:0;
            foreach ($page['data'] as $tx) {
                $lastBlock=max($lastBlock,$this->process($tx));
            }
            $this->saveState($lastBlock,$page['fingerprint'],true,null);
            (new Repository($this->db))->expireLeases();
        } catch (Exception $e) {
            $this->saveState($state?(int)$state['last_block']:0,null,false,substr($e->getMessage(),0,500));
            throw $e;
        }
    }
    private function process(array $tx)
    {
        $currency=$this->cfg['currency'];
        if ($currency==='USDT_TRC20') {
            if (!isset($tx['token_info']['address']) || $tx['token_info']['address']!==TronGridClient::USDT_CONTRACT) return 0;
            if (!isset($tx['to']) || $tx['to']!==$this->cfg['address']) return 0;
            $hash=$tx['transaction_id']; $amount=(int)$tx['value']; $block=(int)$tx['block_number']; $ms=(int)$tx['block_timestamp']; $contract=TronGridClient::USDT_CONTRACT;
        } else {
            if (!isset($tx['raw_data']['contract'][0]['parameter']['value'])) return 0;
            $v=$tx['raw_data']['contract'][0]['parameter']['value'];
            if (!isset($v['to_address'],$v['amount']) || strtolower($v['to_address'])!==strtolower($this->cfg['address_hex'])) return 0;
            if (!isset($tx['ret'][0]['contractRet']) || $tx['ret'][0]['contractRet']!=='SUCCESS') return 0;
            $hash=$tx['txID']; $amount=(int)$v['amount']; $block=(int)$tx['blockNumber'];
            $ms=isset($tx['block_timestamp'])?(int)$tx['block_timestamp']:(isset($tx['raw_data']['timestamp'])?(int)$tx['raw_data']['timestamp']:0);
            if ($ms<=0) return 0;
            $contract=null;
        }
        // The history request is restricted to Solidity-confirmed transfers.
        $confirmations=max(1,(int)$this->cfg['confirmations']); $when=date('Y-m-d H:i:s',intdiv($ms,1000));
        try { $this->db->exec('INSERT INTO pre_tronpay_transaction (tx_hash,currency,network,receive_address,amount_atomic,block_number,block_time,success,contract_address,confirmations,processed_at) VALUES (:h,:c,\'TRON_MAINNET\',:a,:m,:b,:t,1,:x,:n,NOW())', [':h'=>$hash,':c'=>$currency,':a'=>$this->cfg['address'],':m'=>$amount,':b'=>$block,':t'=>$when,':x'=>$contract,':n'=>$confirmations]); }
        catch (Exception $e) { $this->db->exec('UPDATE pre_tronpay_transaction SET confirmations=:n WHERE tx_hash=:h', [':n'=>$confirmations,':h'=>$hash]); }
        $order=$this->db->getRow("SELECT * FROM pre_tronpay_order WHERE currency=:c AND receive_address=:a AND status IN ('PENDING','CONFIRMING') AND :m BETWEEN pay_amount_atomic-:e1 AND pay_amount_atomic+:e2 AND created_at<=:t1 AND grace_ends_at>=:t2 ORDER BY created_at LIMIT 1", [':c'=>$currency,':a'=>$this->cfg['address'],':m'=>$amount,':e1'=>$this->cfg['tolerance_atomic'],':e2'=>$this->cfg['tolerance_atomic'],':t1'=>$when,':t2'=>$when]);
        if (!$order) return $block;
        $status=$confirmations >= $this->cfg['confirmations'] ? 'PAID' : 'CONFIRMING';
        $this->db->exec('UPDATE pre_tronpay_order SET status=:s,tx_hash=:h,tx_block=:b,tx_time=:t,confirmations=:n,updated_at=NOW() WHERE trade_no=:o AND status IN (\'PENDING\',\'CONFIRMING\')', [':s'=>$status,':h'=>$hash,':b'=>$block,':t'=>$when,':n'=>$confirmations,':o'=>$order['trade_no']]);
        $this->db->exec('UPDATE pre_tronpay_transaction SET matched_trade_no=:o WHERE tx_hash=:h', [':o'=>$order['trade_no'],':h'=>$hash]);
        if ($status==='PAID') {
            $main=$this->db->getRow('SELECT * FROM pre_order WHERE trade_no=:t LIMIT 1', [':t'=>$order['trade_no']]);
            if ($main && (int)$main['status']===0) processNotify($main,$hash);
            $this->db->exec("UPDATE pre_tronpay_amount_lease SET status='COOLDOWN' WHERE trade_no=:t", [':t'=>$order['trade_no']]);
        }
        return $block;
    }
    private function saveState($block,$fingerprint,$ok,$error)
    {
        $this->db->exec('INSERT INTO pre_tronpay_scan_state (channel_id,currency,receive_address,last_block,last_scan_at,fingerprint,last_success,last_error) VALUES (:c,:u,:a,:b,NOW(),:f,:s,:e) ON DUPLICATE KEY UPDATE last_block=VALUES(last_block),last_scan_at=NOW(),fingerprint=VALUES(fingerprint),last_success=VALUES(last_success),last_error=VALUES(last_error)', [':c'=>$this->cfg['channel_id'],':u'=>$this->cfg['currency'],':a'=>$this->cfg['address'],':b'=>$block,':f'=>$fingerprint,':s'=>$ok?1:0,':e'=>$error]);
    }
}
