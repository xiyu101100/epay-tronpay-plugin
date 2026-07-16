<?php

class tronpay_plugin
{
    static public $info = [
        'name'=>'tronpay','showname'=>'TRON 固定地址收款','author'=>'Codex','link'=>'https://github.com/lopinx/epay',
        'types'=>['trx','usdt_trc20'],
        'inputs'=>[
            'receive_address'=>['name'=>'TRON 统一收款地址','type'=>'input','note'=>'TRX 和 USDT-TRC20 共用该 TRON 主网地址'],
            'api_key'=>['name'=>'<a href="https://www.trongrid.io/dashboard/keys" target="_blank" rel="noopener noreferrer">TronGrid</a> API Key','type'=>'input','note'=>'点击上方 TronGrid 前往官方网站免费申请 API Key；这只是公开链上查询密钥，不是钱包私钥'],
            'settlement_currency'=>['name'=>'商户订单结算币种','type'=>'select','options'=>['CNY'=>'人民币 CNY','USD'=>'美元 USD'],'note'=>'请选择传入易支付订单金额所使用的币种'],
            'confirmations'=>['name'=>'确认数','type'=>'input','note'=>'默认 19'],
            'expire_minutes'=>['name'=>'订单有效分钟','type'=>'input','note'=>'默认 15'],
            'grace_minutes'=>['name'=>'超时宽限分钟','type'=>'input','note'=>'默认 10'],
        ],
        'select'=>null,
        'note'=>'支持固定公开地址收取 TRX 与 USDT-TRC20，不读取私钥、不归集、不退款。数据库表会自动创建；汇率由 OKX 自动获取并保留最后成功值。',
        'bindwxmp'=>false,'bindwxa'=>false,
    ];

    private static function boot($db)
    {
        require_once PAY_ROOT.'inc/Installer.php';
        require_once PAY_ROOT.'inc/RateProvider.php';
        require_once PAY_ROOT.'inc/Amount.php'; require_once PAY_ROOT.'inc/Address.php';
        require_once PAY_ROOT.'inc/Repository.php'; require_once PAY_ROOT.'inc/TronGridClient.php'; require_once PAY_ROOT.'inc/Scanner.php';
        \TronPay\Installer::ensure($db);
    }
    private static function cfg($channel,$typename,$db,$loadRate=false)
    {
        $isUsdt=$typename==='usdt_trc20'; $prefix=$isUsdt?'usdt':'trx';
        $address=trim(isset($channel['receive_address'])?$channel['receive_address']:'');
        // Backward compatibility for channels created by an earlier plugin version.
        if ($address==='') $address=trim(isset($channel[$prefix.'_address'])?$channel[$prefix.'_address']:'');
        if (!\TronPay\Address::validate($address)) throw new Exception(($isUsdt?'USDT':'TRX').' 固定收款地址无效');
        $decimals=3;
        $settlement=isset($channel['settlement_currency']) && strtoupper($channel['settlement_currency'])==='USD'?'USD':'CNY';
        $rate=$loadRate?(new \TronPay\RateProvider($db))->get($isUsdt?'USDT_TRC20':'TRX',$settlement):null;
        return ['currency'=>$isUsdt?'USDT_TRC20':'TRX','address'=>$address,'address_hex'=>\TronPay\Address::hex($address),'decimals'=>$decimals,
            'suffix_min'=>1,'suffix_max'=>99,
            'cooldown_seconds'=>$isUsdt?7200:3600,'tolerance_atomic'=>0,
            'expire_seconds'=>max(300,(int)($channel['expire_minutes'] ?: 15)*60),'grace_seconds'=>max(300,(int)($channel['grace_minutes'] ?: 10)*60),
            'confirmations'=>max(1,(int)($channel['confirmations'] ?: 19)),'scan_lookback_seconds'=>86400,'rate'=>$rate,
            'api_url'=>'https://api.trongrid.io','api_key'=>$channel['api_key'] ?: '','channel_id'=>(int)$channel['id'],'settlement_currency'=>$settlement];
    }
    private static function convertCny($cny,$rate)
    {
        if (!function_exists('bcdiv')) throw new Exception('服务器必须启用 BCMath 扩展');
        return bcdiv((string)$cny,(string)$rate,6);
    }
    static public function submit()
    {
        global $DB,$channel,$order;
        self::boot($DB); $cfg=self::cfg($channel,$order['typename'],$DB,true);
        $crypto=self::convertCny($order['realmoney'],$cfg['rate']); $copy=$order; $copy['realmoney']=$crypto;
        $pay=(new \TronPay\Repository($DB))->allocate($copy,$cfg);
        $amount=\TronPay\Amount::format($pay['pay_amount_atomic'],$pay['display_decimals']);
        return ['type'=>'html','data'=>self::page($pay,$amount)];
    }
    static public function status()
    {
        global $DB,$channel,$order;
        self::boot($DB); header('Content-Type: application/json; charset=utf-8');
        $pay=(new \TronPay\Repository($DB))->getOrder($order['trade_no']);
        if (!$pay) return ['type'=>'json','data'=>['ok'=>false,'message'=>'支付订单不存在']];
        $scanError=null;
        try {
            $channel['receive_address']=$pay['receive_address'];
            $cfg=self::cfg($channel,$order['typename'],$DB,false);
            // The address belongs to the order, not to mutable channel configuration.
            $cfg['address']=$pay['receive_address']; $cfg['address_hex']=\TronPay\Address::hex($pay['receive_address']);
            (new \TronPay\Scanner($DB,new \TronPay\TronGridClient($cfg['api_url'],$cfg['api_key']),$cfg))->scan();
        } catch (Exception $e) { $scanError=$e->getMessage(); }
        $pay=(new \TronPay\Repository($DB))->getOrder($order['trade_no']);
        return ['type'=>'json','data'=>['ok'=>$scanError===null,'status'=>$pay['status'],'confirmations'=>(int)$pay['confirmations'],'required'=>(int)($channel['confirmations'] ?: 19),'message'=>$scanError]];
    }
    static public function return()
    {
        global $DB,$order;
        self::boot($DB);
        $pay=(new \TronPay\Repository($DB))->getOrder($order['trade_no']);
        if (!$pay || $pay['status']!=='PAID') {
            return ['type'=>'error','msg'=>'订单尚未支付完成'];
        }
        // Use Epay's standard synchronous-return flow. It generates the
        // merchant return URL directly and does not depend on the H5 polling page.
        processReturn($order,$pay['tx_hash']);
    }
    private static function page($pay,$amount)
    {
        $address=htmlspecialchars($pay['receive_address'],ENT_QUOTES,'UTF-8'); $amountEsc=htmlspecialchars($amount,ENT_QUOTES,'UTF-8');
        $coin=$pay['currency']==='TRX'?'TRX':'USDT-TRC20'; $deadline=strtotime($pay['expires_at']); $trade=htmlspecialchars($pay['trade_no'],ENT_QUOTES,'UTF-8');
        $qrScript=file_get_contents(PAY_ROOT.'assets/qrcode.min.js');
        $logoData='data:image/png;base64,'.base64_encode(file_get_contents(PAY_ROOT.'assets/tron-logo.png'));
        return <<<HTML
<!doctype html>
<html lang="zh-CN">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1,maximum-scale=1">
<meta name="color-scheme" content="light">
<title>{$coin} 安全支付</title>
<style>
*{box-sizing:border-box}body{margin:0;min-height:100vh;background:radial-gradient(circle at 15% 10%,#eef7ff 0,transparent 32%),linear-gradient(145deg,#f7faff,#edf2f8);font:14px/1.6 -apple-system,BlinkMacSystemFont,"Segoe UI","PingFang SC","Microsoft YaHei",sans-serif;color:#14213d}.shell{width:min(920px,calc(100% - 32px));margin:38px auto}.brand{display:flex;align-items:center;justify-content:space-between;margin-bottom:16px;color:#53627a}.brand-main{display:flex;align-items:center;gap:10px;font-weight:700;color:#18243a}.brand-icon{width:42px;height:42px;display:block;border-radius:13px;object-fit:cover;box-shadow:0 8px 20px #dc262638}.secure{display:flex;align-items:center;gap:6px;font-size:13px}.card{overflow:hidden;background:#fff;border:1px solid #e8edf4;border-radius:22px;box-shadow:0 22px 60px rgba(31,55,88,.12)}.topbar{display:flex;align-items:center;justify-content:space-between;padding:18px 26px;border-bottom:1px solid #edf1f6;background:#fbfcfe}.title{font-size:18px;font-weight:750}.network{padding:5px 11px;border:1px solid #dce4ee;border-radius:999px;color:#476078;background:#fff;font-size:12px}.content{display:grid;grid-template-columns:340px 1fr}.qr-side{padding:34px;border-right:1px solid #edf1f6;background:linear-gradient(180deg,#fbfdff,#f7faff);text-align:center}.qr-wrap{width:250px;height:250px;margin:0 auto;padding:14px;background:#fff;border:1px solid #e2e8f0;border-radius:18px;box-shadow:0 10px 30px rgba(35,67,105,.1)}#qrcode{width:220px;height:220px;display:grid;place-items:center}#qrcode img,#qrcode canvas{width:220px!important;height:220px!important}.scan-title{margin:18px 0 4px;font-size:16px;font-weight:700}.scan-note{margin:0;color:#718096;font-size:13px}.detail{padding:34px 38px}.label{margin-bottom:7px;color:#75839a;font-size:13px}.amount{display:flex;align-items:baseline;gap:9px;margin-bottom:20px;color:#e53935}.amount strong{font-size:38px;line-height:1.2;letter-spacing:-1px}.amount span{font-size:17px;font-weight:700}.copy{border:0;border-radius:9px;padding:9px 14px;background:#edf5ff;color:#1677ff;font-weight:650;cursor:pointer;transition:.2s}.copy:hover{background:#dcecff}.address-row{display:flex;align-items:center;gap:10px;margin-bottom:20px}.address{flex:1;min-width:0;padding:13px 15px;border:1px solid #e1e7ef;border-radius:11px;background:#f7f9fc;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;font-size:13px;word-break:break-all}.meta{display:grid;grid-template-columns:1fr 1fr;gap:12px;margin:22px 0}.meta-item{padding:12px 14px;border-radius:10px;background:#f7f9fc}.meta-item span{display:block;color:#8491a5;font-size:12px}.meta-item b{font-weight:650;color:#314158}.timer{color:#e53935!important}.warning{padding:13px 15px;border:1px solid #fee2b5;border-radius:11px;background:#fff9ed;color:#8a5a0a;font-size:13px}.status{display:flex;align-items:center;gap:10px;margin-top:16px;padding:14px 15px;border-radius:11px;background:#edf6ff;color:#1769aa;font-weight:650}.pulse{width:9px;height:9px;border-radius:50%;background:#2488e8;box-shadow:0 0 0 0 #2488e866;animation:pulse 1.8s infinite}@keyframes pulse{70%{box-shadow:0 0 0 8px transparent}}.steps{display:grid;grid-template-columns:repeat(3,1fr);gap:14px;padding:20px 26px;border-top:1px solid #edf1f6;background:#fcfdff}.step{display:flex;gap:10px;color:#65738a;font-size:12px}.step b{flex:0 0 24px;height:24px;display:grid;place-items:center;border-radius:50%;background:#eaf3ff;color:#1677ff}.step strong{display:block;color:#344258;font-size:13px}.footer{text-align:center;margin-top:15px;color:#8a97aa;font-size:12px}@media(max-width:760px){.shell{width:100%;margin:0}.brand{padding:16px;margin:0}.card{border-radius:0;border-left:0;border-right:0}.content{grid-template-columns:1fr}.topbar{padding:16px 20px}.qr-side{padding:26px 20px;border-right:0;border-bottom:1px solid #edf1f6}.qr-wrap{width:226px;height:226px;padding:12px}#qrcode,#qrcode img,#qrcode canvas{width:200px!important;height:200px!important}.detail{padding:25px 20px}.amount strong{font-size:32px}.address-row{align-items:stretch;flex-direction:column}.copy{width:100%}.meta{grid-template-columns:1fr}.steps{grid-template-columns:1fr;padding:18px 20px}.footer{padding-bottom:18px}}
.address{font-weight:700;color:#172033}
</style>
</head>
<body>
<main class="shell">
  <header class="brand"><div class="brand-main"><img class="brand-icon" src="{$logoData}" alt="TRON"><span>TRON 安全收银台</span></div><div class="secure">🔒 加密支付环境</div></header>
  <section class="card">
    <div class="topbar"><div class="title">{$coin} 支付</div><div class="network">TRON MAINNET</div></div>
    <div class="content">
      <div class="qr-side"><div class="qr-wrap"><div id="qrcode"></div></div><p class="scan-title">扫码获取收款地址</p><p class="scan-note">请使用支持 TRON 主网的钱包扫描</p></div>
      <div class="detail">
        <div class="label">应付金额</div>
        <div class="amount"><strong id="amount">{$amountEsc}</strong><span>{$coin}</span></div>
        <button class="copy" onclick="copyValue('amount',this,'复制金额')">复制金额</button>
        <div class="label" style="margin-top:22px">收款地址</div>
        <div class="address-row"><div class="address" id="address">{$address}</div><button class="copy" onclick="copyValue('address',this,'复制地址')">复制地址</button></div>
        <div class="meta"><div class="meta-item"><span>订单号</span><b>{$trade}</b></div><div class="meta-item"><span>剩余支付时间</span><b class="timer" id="timer">--:--</b></div></div>
        <div class="warning">⚠ 请仅使用 <b>TRON (TRC20) 主网</b>，并一次性准确支付上述金额。少付、拆单或使用其他网络可能无法自动到账。</div>
        <div class="status" id="status"><span class="pulse"></span><span id="statusText">等待链上付款…</span></div>
      </div>
    </div>
    <div class="steps"><div class="step"><b>1</b><div><strong>扫描二维码</strong>用 TRON 钱包读取收款地址</div></div><div class="step"><b>2</b><div><strong>核对金额与网络</strong>确认 {$coin} 和 TRON 主网</div></div><div class="step"><b>3</b><div><strong>等待链上确认</strong>到账后页面将自动跳转</div></div></div>
  </section>
  <div class="footer">请勿向任何人泄露钱包私钥或助记词</div>
</main>
<script>{$qrScript}</script>
<script>
new QRCode(document.getElementById('qrcode'),{text:'{$address}',width:220,height:220,colorDark:'#101828',colorLight:'#ffffff',correctLevel:QRCode.CorrectLevel.M});
function copyValue(id,button,label){var value=document.getElementById(id).textContent.trim();var done=function(){button.textContent='✓ 已复制';setTimeout(function(){button.textContent=label},1300)};if(navigator.clipboard&&window.isSecureContext){navigator.clipboard.writeText(value).then(done)}else{var input=document.createElement('textarea');input.value=value;input.style.position='fixed';input.style.opacity='0';document.body.appendChild(input);input.select();document.execCommand('copy');input.remove();done()}}
var end={$deadline}000;
function tick(){var seconds=Math.max(0,Math.floor((end-Date.now())/1000));var timer=document.getElementById('timer');timer.textContent=Math.floor(seconds/60)+':'+String(seconds%60).padStart(2,'0');if(seconds===0){timer.textContent='00:00';document.getElementById('statusText').textContent='订单已超时，请勿继续付款'}}
setInterval(tick,1000);tick();
async function poll(){try{var response=await fetch('/pay.php?s=status/{$trade}/',{cache:'no-store',headers:{'Accept':'application/json'}});var raw=await response.text();if(!response.ok)throw new Error('HTTP '+response.status);var data;try{data=JSON.parse(raw)}catch(e){throw new Error('服务器未返回JSON'+(raw?'：'+raw.replace(/<[^>]*>/g,' ').replace(/\s+/g,' ').trim().slice(0,100):''))}var text=document.getElementById('statusText');if(data.status==='PAID'){text.textContent='支付成功，正在返回商户…';location.href='/pay.php?s=return/{$trade}/';return}if(!data.ok&&data.message){text.textContent='链上查询失败：'+data.message}else if(data.status==='CONFIRMING'){text.textContent='已检测到付款，链上确认 '+data.confirmations+' / '+data.required}else if(data.status==='EXPIRED'){text.textContent='订单已超时，请勿继续付款'}else{text.textContent='等待链上付款…'}}catch(error){document.getElementById('statusText').textContent='支付状态请求失败：'+error.message+'，系统将自动重试'}setTimeout(poll,8000)}poll();
</script>
</body>
</html>
HTML;
    }
}
