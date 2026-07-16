# 安装与配置

## 一、安装易支付

先部署兼容的易支付源码，例如 [lopinx/epay](https://github.com/lopinx/epay)，并确认普通支付通道能够正常创建订单。推荐环境：PHP 7.4+、MySQL 5.7+、Nginx、HTTPS。

宝塔面板中需要安装并启用：

- PHP扩展：curl、bcmath、openssl、pdo_mysql
- Nginx或Apache
- MySQL 5.7+

## 二、安装插件

1. 在 GitHub Releases 下载 `tronpay-plugin.zip`。
2. 上传到易支付网站根目录。
3. 解压后检查目录结构：

```text
网站根目录/
├─ admin/
├─ includes/
├─ plugins/
│  └─ tronpay/
│     ├─ tronpay_plugin.php
│     ├─ assets/
│     ├─ inc/
│     └─ install.sql
└─ pay.php
```

不要形成 `plugins/tronpay/tronpay/tronpay_plugin.php` 双层目录。

## 三、刷新插件

进入后台：

```text
支付接口 → 支付插件 → 刷新插件列表
```

看到 `tronpay` 后，再进入支付方式管理。插件运行后会自动确保只保留一个 TRX 和一个 USDT-TRC20 支付方式。

## 四、创建支付通道

建议分别创建两条通道：

1. 类型 `trx`，插件选择 `tronpay`。
2. 类型 `usdt_trc20`，插件选择 `tronpay`。

两条通道可以填写同一个 TRON 主网地址。

### 配置说明

- **TRON统一收款地址**：以 `T` 开头的公开主网地址。
- **TronGrid API Key**：前往 [TronGrid Dashboard](https://www.trongrid.io/dashboard/keys) 免费创建。
- **商户订单结算币种**：
  - 易支付订单金额是人民币：选择 `人民币 CNY`。
  - 易支付订单金额是美元：选择 `美元 USD`。
- **确认数**：建议保留默认值。
- **订单有效分钟**：默认15分钟。
- **超时宽限分钟**：默认10分钟。

## 五、自动初始化

插件首次发起支付或查询状态时会自动创建：

```text
{前缀}_tronpay_order
{前缀}_tronpay_amount_lease
{前缀}_tronpay_transaction
{前缀}_tronpay_scan_state
{前缀}_tronpay_rate
```

`{前缀}` 会自动使用易支付的数据库表前缀，例如 `pay_`，无需修改 SQL。

插件还会安装：

```text
assets/icon/trx.ico
assets/icon/usdt_trc20.ico
```

如果 Web 运行用户没有写入 `assets/icon` 的权限，可手动从 `plugins/tronpay/assets/` 复制这两个文件。

## 六、网络测试

在宝塔终端执行：

```bash
curl -I --connect-timeout 15 https://api.trongrid.io
curl -I --connect-timeout 15 https://www.okx.com
```

两条命令都应返回 HTTP 响应。TronGrid API Key错误会返回HTTP错误，不会表现为TLS握手一直超时。

## 七、真实付款测试

1. 创建金额较小的测试订单。
2. 扫描二维码，确认网络为 TRON Mainnet。
3. 必须一次性准确支付页面显示的三位小数金额。
4. 等待支付页面显示成功并跳转。
5. 在易支付后台确认主订单状态为已支付。
6. 核对商户异步通知和同步返回地址。

不要少付、拆单或使用其他网络。

## 八、升级

1. 备份网站和数据库。
2. 删除旧的 `plugins/tronpay` 目录。
3. 上传新版 `tronpay` 目录。
4. 刷新插件列表并重新打开通道配置。
5. 不要删除 `tronpay_*` 数据表。

