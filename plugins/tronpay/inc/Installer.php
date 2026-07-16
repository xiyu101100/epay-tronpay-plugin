<?php
namespace TronPay;

use Exception;

final class Installer
{
    private static $ready = false;

    public static function ensure($db)
    {
        if (self::$ready) return;

        $statements = [
            "CREATE TABLE IF NOT EXISTS `pre_tronpay_order` (
              `trade_no` char(19) NOT NULL, `channel_id` int unsigned NOT NULL,
              `currency` enum('TRX','USDT_TRC20') NOT NULL,
              `network` varchar(16) NOT NULL DEFAULT 'TRON_MAINNET',
              `receive_address` varchar(64) NOT NULL,
              `base_amount_atomic` bigint unsigned NOT NULL,
              `pay_amount_atomic` bigint unsigned NOT NULL,
              `display_decimals` tinyint unsigned NOT NULL DEFAULT 3,
              `status` enum('PENDING','CONFIRMING','PAID','UNDERPAID','OVERPAID','EXPIRED','MANUAL') NOT NULL DEFAULT 'PENDING',
              `expires_at` datetime NOT NULL, `grace_ends_at` datetime NOT NULL,
              `tx_hash` varchar(80) DEFAULT NULL, `tx_block` bigint unsigned DEFAULT NULL,
              `tx_time` datetime DEFAULT NULL, `confirmations` int unsigned NOT NULL DEFAULT 0,
              `created_at` datetime NOT NULL, `updated_at` datetime NOT NULL,
              PRIMARY KEY (`trade_no`), UNIQUE KEY `uq_tronpay_tx_hash` (`tx_hash`),
              KEY `idx_tronpay_match` (`currency`,`receive_address`,`status`,`pay_amount_atomic`),
              KEY `idx_tronpay_expiry` (`status`,`grace_ends_at`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS `pre_tronpay_amount_lease` (
              `id` bigint unsigned NOT NULL AUTO_INCREMENT, `trade_no` char(19) NOT NULL,
              `currency` enum('TRX','USDT_TRC20') NOT NULL,
              `network` varchar(16) NOT NULL DEFAULT 'TRON_MAINNET',
              `receive_address` varchar(64) NOT NULL, `pay_amount_atomic` bigint unsigned NOT NULL,
              `suffix_atomic` int unsigned NOT NULL,
              `status` enum('OCCUPIED','COOLDOWN','RELEASED') NOT NULL DEFAULT 'OCCUPIED',
              `occupied_at` datetime NOT NULL, `release_at` datetime NOT NULL, `cooldown_until` datetime NOT NULL,
              PRIMARY KEY (`id`), UNIQUE KEY `uq_tronpay_lease_order` (`trade_no`),
              UNIQUE KEY `uq_tronpay_lease_amount` (`currency`,`receive_address`,`pay_amount_atomic`),
              KEY `idx_tronpay_lease_state` (`currency`,`status`,`cooldown_until`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS `pre_tronpay_transaction` (
              `tx_hash` varchar(80) NOT NULL, `currency` enum('TRX','USDT_TRC20') NOT NULL,
              `network` varchar(16) NOT NULL DEFAULT 'TRON_MAINNET', `receive_address` varchar(64) NOT NULL,
              `amount_atomic` bigint unsigned NOT NULL, `block_number` bigint unsigned NOT NULL,
              `block_time` datetime NOT NULL, `success` tinyint(1) NOT NULL,
              `contract_address` varchar(64) DEFAULT NULL, `confirmations` int unsigned NOT NULL DEFAULT 0,
              `matched_trade_no` char(19) DEFAULT NULL, `processed_at` datetime NOT NULL,
              PRIMARY KEY (`tx_hash`),
              KEY `idx_tronpay_tx_match` (`currency`,`receive_address`,`amount_atomic`,`block_time`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS `pre_tronpay_scan_state` (
              `channel_id` int unsigned NOT NULL, `currency` enum('TRX','USDT_TRC20') NOT NULL,
              `receive_address` varchar(64) NOT NULL, `last_block` bigint unsigned NOT NULL DEFAULT 0,
              `last_scan_at` datetime DEFAULT NULL, `fingerprint` varchar(255) DEFAULT NULL,
              `last_success` tinyint(1) NOT NULL DEFAULT 0, `last_error` varchar(500) DEFAULT NULL,
              PRIMARY KEY (`channel_id`,`currency`,`receive_address`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "CREATE TABLE IF NOT EXISTS `pre_tronpay_rate` (
              `base_currency` varchar(16) NOT NULL, `quote_currency` varchar(8) NOT NULL,
              `rate` decimal(24,10) NOT NULL, `updated_at` datetime NOT NULL,
              `last_error` varchar(500) DEFAULT NULL,
              PRIMARY KEY (`base_currency`,`quote_currency`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4",

            "INSERT INTO `pre_type` (`name`,`device`,`showname`,`status`) SELECT 'trx',0,'TRX',1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `pre_type` WHERE `name`='trx' AND `device`=0)",
            "INSERT INTO `pre_type` (`name`,`device`,`showname`,`status`) SELECT 'usdt_trc20',0,'USDT-TRC20',1 FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM `pre_type` WHERE `name`='usdt_trc20' AND `device`=0)",
        ];

        foreach ($statements as $sql) {
            $result = $db->exec($sql);
            if ($result === false) {
                $error = $db->error();
                $message = is_array($error) ? implode(' | ', array_filter($error)) : (string)$error;
                throw new Exception('TRON 支付数据库自动初始化失败：'.$message);
            }
        }
        self::repairTypeDuplicates($db, 'trx');
        self::repairTypeDuplicates($db, 'usdt_trc20');
        self::installIcons();
        self::$ready = true;
    }

    private static function installIcons()
    {
        if (!defined('PAY_ROOT') || !defined('ROOT')) return;
        $targetDir = ROOT.'assets/icon/';
        if (!is_dir($targetDir)) @mkdir($targetDir, 0755, true);
        foreach (['trx.ico','usdt_trc20.ico'] as $file) {
            $source = PAY_ROOT.'assets/'.$file;
            $target = $targetDir.$file;
            if (!is_file($source)) continue;
            if (!is_file($target) || md5_file($source) !== md5_file($target)) @copy($source, $target);
        }
    }

    private static function repairTypeDuplicates($db, $name)
    {
        // Keep the type that already owns the most TronPay channels. Repoint
        // dependent rows before deleting duplicates created by older builds.
        $rows = $db->getAll(
            "SELECT T.id,COUNT(C.id) channel_count FROM pre_type T LEFT JOIN pre_channel C ON C.type=T.id AND C.plugin='tronpay' WHERE T.name=:n AND T.device=0 GROUP BY T.id ORDER BY channel_count DESC,T.id ASC",
            [':n'=>$name]
        );
        if (!is_array($rows) || count($rows) < 2) return;
        $keep = (int)$rows[0]['id'];
        foreach (array_slice($rows, 1) as $row) {
            $duplicate = (int)$row['id'];
            if ($duplicate <= 0 || $duplicate === $keep) continue;
            $db->exec('UPDATE pre_channel SET type=:keep WHERE type=:duplicate', [':keep'=>$keep, ':duplicate'=>$duplicate]);
            $db->exec('UPDATE pre_order SET type=:keep WHERE type=:duplicate', [':keep'=>$keep, ':duplicate'=>$duplicate]);
            $db->exec('UPDATE pre_roll SET type=:keep WHERE type=:duplicate', [':keep'=>$keep, ':duplicate'=>$duplicate]);
            $db->exec('DELETE FROM pre_type WHERE id=:duplicate', [':duplicate'=>$duplicate]);
        }
    }
}
