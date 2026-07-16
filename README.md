# Epay TronPay Plugin

为彩虹易支付兼容项目提供 TRX 与 USDT-TRC20 固定地址收款能力。插件使用 TronGrid 查询 TRON 主网已确认交易，通过订单专属三位小数金额匹配付款，并自动调用易支付的订单通知与同步返回流程。

## 相关项目

- 适配的易支付源码：[lopinx/epay](https://github.com/lopinx/epay)
- 汇率实现参考：[LightCountry/TokenPay](https://github.com/LightCountry/TokenPay)
- TRON 主网数据：[TronGrid](https://www.trongrid.io/)

本仓库只提供支付插件，不包含、不修改、不重新发布完整易支付源码。

## 功能

- 支持 TRX 与官方 USDT-TRC20 合约收款
- TRX、USDT 共用一个 TRON 主网收款地址
- 不读取钱包私钥、助记词，不执行转账、归集或退款
- 使用 `only_confirmed=true` 读取已确认交易
- 每笔订单分配三位小数专属金额，避免同地址订单混淆
- 自动创建与升级插件数据库表
- 自动修复旧版本产生的重复 TRX/USDT 支付方式
- 自动安装 TRX、USDT 图标到易支付图标目录
- 从 OKX 获取 TRX/CNY、USDT/CNY、TRX/USD、USDT/USD 报价
- 汇率缓存一小时；接口失败时使用数据库中最后一次成功价格
- 支持人民币 CNY 与美元 USD 商户订单
- 响应式二维码收银台，支持手机和电脑
- 到账后调用易支付标准通知并跳转商户返回地址

## 环境要求

- PHP 7.4 或更高版本
- PHP 扩展：`curl`、`bcmath`、`openssl`、`pdo_mysql`
- MySQL 5.7 或更高版本
- Nginx 或 Apache
- 网站 HTTPS
- 服务器能够通过 TCP 443 访问：
  - `api.trongrid.io`
  - `www.okx.com`

## 快速安装

1. 下载 Releases 中的 `tronpay-plugin.zip`。
2. 解压后将 `tronpay` 文件夹上传到易支付的 `plugins/` 目录。
3. 确认文件路径为 `plugins/tronpay/tronpay_plugin.php`。
4. 登录易支付后台，进入“支付接口 → 支付插件”，点击“刷新插件列表”。
5. 分别为 `trx` 和 `usdt_trc20` 创建支付通道。
6. 填写统一收款地址、TronGrid API Key，并选择商户订单结算币种。
7. 用小额订单完成一次真实付款测试。

插件首次运行会自动建表，无需手动导入 `install.sql`。完整步骤参见 [安装与配置](docs/INSTALL.md)。

## 重要配置

| 配置 | 说明 |
|---|---|
| TRON统一收款地址 | TRX 和 USDT-TRC20 共用的主网地址，以 `T` 开头 |
| TronGrid API Key | 只用于公开链上查询，不是钱包私钥；[免费申请](https://www.trongrid.io/dashboard/keys) |
| 商户订单结算币种 | 易支付订单金额采用 CNY 时选人民币，采用 USD 时选美元 |
| 确认数 | 插件只查询 TronGrid 已确认交易；该值用于订单状态展示和记录 |
| 订单有效分钟 | 默认 15 分钟 |
| 超时宽限分钟 | 默认 10 分钟 |

原版易支付订单表没有币种字段，插件无法自动判断订单金额是人民币还是美元，因此必须按通道选择结算币种。该选项不是手动汇率。

## 实时汇率

插件沿用 TokenPay 的思路，请求 OKX 公开 C2C 报价：

```text
https://www.okx.com/v3/c2c/otc-ticker/quotedPrice
```

不需要 OKX 账户或 API Key。首次成功报价会写入 `tronpay_rate` 表，之后每小时刷新一次。若 OKX 临时不可用，插件继续使用最后一次成功价格；如果从未取得过价格，则停止创建订单并显示明确错误，防止按错误汇率收款。

## 安全说明

- 插件只保存公开收款地址，不保存私钥和助记词。
- 请只填写公开查询用的 TronGrid API Key。
- 不要将钱包私钥、助记词或交易签名密钥写入易支付后台。
- 建议使用专门的收款钱包并定期人工核对订单。
- 固定地址加尾数匹配适合常规订单量；极高并发场景建议使用地址池。

## 故障排查

参见 [故障排查指南](docs/TROUBLESHOOTING.md)，其中包含：

- TronGrid 连接超时
- TCP 443 正常但 TLS 握手卡住
- 支付成功但订单未跳转
- 数据表不存在
- 重复支付方式
- TRX/USDT 图标不显示
- OKX 汇率获取失败

## 升级

备份网站和数据库后，用新版 `tronpay` 文件夹覆盖 `plugins/tronpay`。不要删除 `tronpay_*` 数据表；插件会保留历史订单、最后汇率和扫描状态，并自动补充缺失表。

## 测试

```bash
php plugins/tronpay/tests/unit.php
php plugins/tronpay/tests/live_smoke.php
```

数据库集成测试说明见 [`plugins/tronpay/tests/README.md`](plugins/tronpay/tests/README.md)。

## 许可证

本项目使用 GPL-3.0-or-later，详见 [LICENSE](LICENSE)。第三方二维码库保留其原有许可。

