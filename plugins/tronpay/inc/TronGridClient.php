<?php
namespace TronPay;

use Exception;

final class TronGridClient
{
    const USDT_CONTRACT = 'TR7NHqjeKQxGTCi8q8ZY4pL8otSzgjLj6t';
    private $baseUrl;
    private $apiKey;

    public function __construct($baseUrl, $apiKey='')
    {
        $this->baseUrl = rtrim($baseUrl ?: 'https://api.trongrid.io', '/');
        if (substr($this->baseUrl, -3) === '/v1') $this->baseUrl = substr($this->baseUrl, 0, -3);
        if (stripos($this->baseUrl, 'https://') !== 0) throw new Exception('链上 API 必须使用 HTTPS');
        $this->apiKey = trim($apiKey);
    }

    private function request($method, $path, array $data)
    {
        $url = $this->baseUrl.$path;
        if ($method === 'GET') $url .= '?'.http_build_query($data);
        $headers = ['Accept: application/json'];
        if ($method === 'POST') $headers[] = 'Content-Type: application/json';
        if ($this->apiKey !== '') $headers[] = 'TRON-PRO-API-KEY: '.$this->apiKey;

        $lastError = '';
        for ($attempt = 1; $attempt <= 2; $attempt++) {
            $ch = curl_init($url);
            $options = [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => 15,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_IPRESOLVE => CURL_IPRESOLVE_V4,
                CURLOPT_ENCODING => '',
            ];
            if ($method === 'POST') {
                $options[CURLOPT_POST] = true;
                $options[CURLOPT_POSTFIELDS] = json_encode($data);
            }
            curl_setopt_array($ch, $options);
            $body = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            $errno = curl_errno($ch);
            $error = curl_error($ch);
            curl_close($ch);

            if ($body !== false && $code >= 200 && $code < 300) {
                $json = json_decode($body, true);
                if (!is_array($json)) throw new Exception('TRON API 返回格式无效');
                return $json;
            }
            $lastError = $error !== '' ? $error : 'HTTP '.$code;
            if ($errno === 0 || $attempt === 2) break;
            usleep(250000);
        }
        throw new Exception('TRON API '.$method.' '.$path.' 失败：'.$lastError);
    }

    private function get($path, array $query)
    {
        return $this->request('GET', $path, $query);
    }

    private function post($path, array $data)
    {
        return $this->request('POST', $path, $data);
    }

    public function latestBlock()
    {
        // Lightweight JSON-RPC avoids downloading the entire latest block.
        try {
            $json = $this->post('/jsonrpc', ['jsonrpc'=>'2.0','method'=>'eth_blockNumber','params'=>[],'id'=>1]);
            if (isset($json['result']) && is_string($json['result']) && strpos($json['result'], '0x') === 0) {
                return (int)hexdec(substr($json['result'], 2));
            }
            throw new Exception('JSON-RPC 未返回有效区块高度');
        } catch (Exception $primary) {
            try {
                $json = $this->post('/wallet/getnowblock', []);
                if (!isset($json['block_header']['raw_data']['number'])) throw new Exception('未返回有效区块高度');
                return (int)$json['block_header']['raw_data']['number'];
            } catch (Exception $fallback) {
                throw new Exception($primary->getMessage().'；备用查询也失败：'.$fallback->getMessage());
            }
        }
    }

    public function transfers($currency, $address, $minTimestamp, $fingerprint=null)
    {
        $query=['only_to'=>'true','only_confirmed'=>'true','limit'=>200,'min_timestamp'=>$minTimestamp,'order_by'=>'block_timestamp,asc'];
        if ($fingerprint) $query['fingerprint']=$fingerprint;
        if ($currency === 'USDT_TRC20') {
            $query['contract_address']=self::USDT_CONTRACT;
            $json=$this->get('/v1/accounts/'.rawurlencode($address).'/transactions/trc20',$query);
        } else {
            $json=$this->get('/v1/accounts/'.rawurlencode($address).'/transactions',$query);
        }
        return ['data'=>isset($json['data'])?$json['data']:[], 'fingerprint'=>isset($json['meta']['fingerprint'])?$json['meta']['fingerprint']:null];
    }
}
