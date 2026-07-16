# 故障排查

## 链上查询超时

错误示例：

```text
Operation timed out with 0 out of 0 bytes received
```

在服务器执行：

```bash
nslookup api.trongrid.io
curl -4 -v --connect-timeout 15 https://api.trongrid.io
timeout 20 openssl s_client -connect api.trongrid.io:443 -servername api.trongrid.io -tls1_2
```

如果 TCP 已连接，但发送 ClientHello 后始终没有 ServerHello，通常是服务器国际出口、TLS/SNI过滤或回程线路问题。更换网站域名不会解决；需要更换服务器线路、配置境外出站代理，或联系服务器厂商。

## OKX实时汇率失败

执行：

```bash
curl -I --connect-timeout 15 https://www.okx.com
```

插件会优先使用一小时内缓存，刷新失败时使用数据库最后成功汇率。首次安装且从未获得报价时会阻止订单创建，避免错误金额。

可在数据库表 `{前缀}_tronpay_rate` 查看报价、更新时间和最后错误。不要随意手工修改汇率记录。

## 数据表不存在

确认已经完整上传：

```text
plugins/tronpay/inc/Installer.php
```

重新打开一次 TronPay 支付页面以触发自动初始化。数据库用户必须拥有 `CREATE TABLE`、`ALTER`、`INSERT`、`UPDATE`、`DELETE` 权限。

## 重复出现TRX和USDT支付方式

这是早期版本使用 `INSERT IGNORE` 但支付方式名称没有唯一索引造成的。升级到最新版后重新打开一次支付页面，插件会迁移通道和历史订单引用并清理重复记录。

## 图标不显示

先按 `Ctrl+F5` 强制刷新。如果仍不显示，检查：

```text
assets/icon/trx.ico
assets/icon/usdt_trc20.ico
```

若文件不存在，手动从 `plugins/tronpay/assets/` 复制，并确保 Nginx 可以读取。

## 支付状态请求失败

最新版使用：

```text
/pay.php?s=status/订单号/
```

不依赖新增伪静态规则。检查浏览器开发者工具 Network 中该请求的 HTTP 状态和响应正文；PHP错误日志也会给出数据库或扩展错误。

## 已到账但没有自动完成订单

检查：

1. 实际收款地址是否和通道配置一致。
2. 是否使用TRON主网。
3. 是否一次性准确支付页面显示的三位小数金额。
4. TronGrid是否能查询到该交易且交易状态为SUCCESS。
5. `{前缀}_tronpay_scan_state.last_error`。
6. `{前缀}_tronpay_transaction` 是否已经记录交易。
7. `{前缀}_tronpay_order` 的状态、金额和交易哈希。

## 支付成功后停留在“正在检测付款结果”

升级到最新版。最新版不再使用易支付的微信H5中转检测页面，而是调用标准 `processReturn()`，直接跳转商户同步返回地址。

## 后台登录或下拉菜单异常

本插件不修改 `admin/`、`includes/`、`install/` 等易支付原版代码。此类问题应先恢复原版文件并清理浏览器缓存，再单独排查PHP错误和静态资源加载情况。

