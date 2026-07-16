<?php
namespace TronPay;

use Exception;

final class Repository
{
    private $db;
    public function __construct($db) { $this->db = $db; }

    private function execute($sql, array $params = null)
    {
        $result = $this->db->exec($sql, $params);
        if ($result === false) {
            $error = $this->db->error();
            $message = is_array($error) ? implode(' | ', array_filter($error)) : (string)$error;
            throw new Exception('TRON支付数据库操作失败：'.$message);
        }
        return $result;
    }

    public function getOrder($tradeNo)
    {
        return $this->db->getRow('SELECT * FROM pre_tronpay_order WHERE trade_no=:trade_no LIMIT 1', [':trade_no'=>$tradeNo]);
    }

    public function allocate($order, array $cfg)
    {
        $existing = $this->getOrder($order['trade_no']);
        if ($existing) return $existing;
        $currency = $cfg['currency'];
        $base = Amount::decimalToAtomic($order['realmoney']);
        $min = (int)$cfg['suffix_min']; $max = (int)$cfg['suffix_max'];
        if ($min < 0 || $max < $min || $max >= (10 ** $cfg['decimals'])) throw new Exception('唯一尾数配置无效');

        for ($attempt=0; $attempt<20; $attempt++) {
            $suffix = random_int($min, $max);
            $pay = Amount::candidate($base, $suffix, $cfg['decimals']);
            $this->db->beginTransaction();
            try {
            $this->execute("DELETE FROM pre_tronpay_amount_lease WHERE status='RELEASED' AND cooldown_until<NOW()");
                $locked = $this->db->getRow('SELECT * FROM pre_tronpay_order WHERE trade_no=:trade_no FOR UPDATE', [':trade_no'=>$order['trade_no']]);
                if ($locked) { $this->db->commit(); return $locked; }
                $now = date('Y-m-d H:i:s');
                $expires = date('Y-m-d H:i:s', time()+$cfg['expire_seconds']);
                $grace = date('Y-m-d H:i:s', strtotime($expires)+$cfg['grace_seconds']);
                $cooldown = date('Y-m-d H:i:s', strtotime($grace)+$cfg['cooldown_seconds']);
                $this->execute('INSERT INTO pre_tronpay_amount_lease (trade_no,currency,network,receive_address,pay_amount_atomic,suffix_atomic,status,occupied_at,release_at,cooldown_until) VALUES (:t,:c,\'TRON_MAINNET\',:a,:p,:s,\'OCCUPIED\',:n,:r,:d)', [':t'=>$order['trade_no'],':c'=>$currency,':a'=>$cfg['address'],':p'=>$pay,':s'=>$suffix,':n'=>$now,':r'=>$grace,':d'=>$cooldown]);
                $this->execute('INSERT INTO pre_tronpay_order (trade_no,channel_id,currency,network,receive_address,base_amount_atomic,pay_amount_atomic,display_decimals,status,expires_at,grace_ends_at,created_at,updated_at) VALUES (:t,:ch,:c,\'TRON_MAINNET\',:a,:b,:p,:d,\'PENDING\',:e,:g,:n1,:n2)', [':t'=>$order['trade_no'],':ch'=>$order['channel'],':c'=>$currency,':a'=>$cfg['address'],':b'=>$base,':p'=>$pay,':d'=>$cfg['decimals'],':e'=>$expires,':g'=>$grace,':n1'=>$now,':n2'=>$now]);
                $this->db->commit();
                return $this->getOrder($order['trade_no']);
            } catch (Exception $e) {
                $this->db->rollBack();
                if (strpos($e->getMessage(), 'Duplicate') === false && strpos($e->getMessage(), '1062') === false) throw $e;
            }
        }
        throw new Exception('当前支付订单较多，请稍后重试');
    }

    public function expireLeases()
    {
        $this->execute("UPDATE pre_tronpay_order SET status='EXPIRED',updated_at=NOW() WHERE status='PENDING' AND grace_ends_at<NOW()");
        $this->execute("UPDATE pre_tronpay_amount_lease SET status='COOLDOWN' WHERE status='OCCUPIED' AND release_at<NOW()");
        $this->execute("UPDATE pre_tronpay_amount_lease SET status='RELEASED' WHERE status='COOLDOWN' AND cooldown_until<NOW()");
    }
}
