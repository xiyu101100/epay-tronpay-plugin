<?php
namespace TronPay;

use Exception;

final class RateProvider
{
    private $db;
    const URL = 'https://www.okx.com/v3/c2c/otc-ticker/quotedPrice';

    public function __construct($db) { $this->db = $db; }

    public function get($currency, $fiat)
    {
        $base = $currency === 'USDT_TRC20' ? 'USDT' : 'TRX';
        $fiat = strtoupper($fiat) === 'USD' ? 'USD' : 'CNY';
        $cached = $this->db->getRow(
            'SELECT * FROM pre_tronpay_rate WHERE base_currency=:b AND quote_currency=:q LIMIT 1',
            [':b'=>$base, ':q'=>$fiat]
        );
        if ($cached && strtotime($cached['updated_at']) >= time() - 3600 && bccomp((string)$cached['rate'], '0', 10) > 0) {
            return (string)$cached['rate'];
        }

        try {
            $rate = $this->fetch($base, $fiat);
            $ok = $this->db->exec(
                'INSERT INTO pre_tronpay_rate (base_currency,quote_currency,rate,updated_at,last_error) VALUES (:b,:q,:r,NOW(),NULL) ON DUPLICATE KEY UPDATE rate=VALUES(rate),updated_at=NOW(),last_error=NULL',
                [':b'=>$base, ':q'=>$fiat, ':r'=>$rate]
            );
            if ($ok === false) throw new Exception('无法保存最新汇率');
            return $rate;
        } catch (Exception $e) {
            if ($cached && bccomp((string)$cached['rate'], '0', 10) > 0) {
                $this->db->exec(
                    'UPDATE pre_tronpay_rate SET last_error=:e WHERE base_currency=:b AND quote_currency=:q',
                    [':e'=>substr($e->getMessage(), 0, 500), ':b'=>$base, ':q'=>$fiat]
                );
                return (string)$cached['rate'];
            }
            throw new Exception('OKX 实时汇率获取失败，且没有可用的历史汇率：'.$e->getMessage());
        }
    }

    private function fetch($base, $fiat)
    {
        $url = self::URL.'?'.http_build_query([
            'side'=>'buy', 'quoteCurrency'=>$fiat, 'baseCurrency'=>$base,
        ]);
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER=>true,
            CURLOPT_CONNECTTIMEOUT=>5,
            CURLOPT_TIMEOUT=>10,
            CURLOPT_HTTPHEADER=>['Accept: application/json'],
            CURLOPT_USERAGENT=>'TokenPay-Epay/1.0 Mozilla/5.0',
            CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,
            CURLOPT_ENCODING=>'',
        ]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        if ($body === false || $code < 200 || $code >= 300) {
            throw new Exception($error !== '' ? $error : 'HTTP '.$code);
        }
        $json = json_decode($body, true);
        if (!is_array($json) || (string)(isset($json['code'])?$json['code']:'') !== '0' || empty($json['data']) || !is_array($json['data'])) {
            throw new Exception(isset($json['msg']) ? (string)$json['msg'] : 'OKX 返回格式无效');
        }
        $selected = null;
        foreach ($json['data'] as $item) {
            if (!empty($item['bestOption'])) { $selected = $item; break; }
        }
        if (!$selected) $selected = reset($json['data']);
        $rate = isset($selected['price']) ? trim((string)$selected['price']) : '';
        if (!preg_match('/^[0-9]+(?:\.[0-9]+)?$/', $rate) || bccomp($rate, '0', 10) <= 0) {
            throw new Exception('OKX 未返回有效价格');
        }
        return $rate;
    }
}
