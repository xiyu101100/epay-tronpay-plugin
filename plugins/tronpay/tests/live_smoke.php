<?php
require __DIR__.'/../inc/TronGridClient.php';
$client=new TronPay\TronGridClient('https://api.trongrid.io',getenv('TRONGRID_API_KEY')?:'');
$block=$client->latestBlock();
if ($block<=0) { fwrite(STDERR,"Invalid latest block\n"); exit(1); }
echo "TRON mainnet latest block: $block\n";
