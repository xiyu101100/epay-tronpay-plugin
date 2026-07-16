# 测试

测试要求 PHP 8.2、PDO MySQL、MariaDB/MySQL，以及名为 `tronpay_test` 的隔离数据库。测试代码不会使用钱包私钥，也不会发起链上转账。

- `unit.php`：金额整数换算、精度拒绝、唯一尾数和 TRON Base58Check。
- `integration.php`：真实 InnoDB 建表后的幂等分配、币种隔离、冲突回滚和冷却复用。
- `concurrency_worker.php`：供并发测试启动器调用。
- `scanner_parser.php`：官方 USDT 合约、交易哈希去重、确认数递增和易支付通知触发。
- `live_smoke.php`：只读访问 TronGrid 主网并获取最新区块。

当前测试数据库端口为 `33077`，仅用于本地隔离测试。
