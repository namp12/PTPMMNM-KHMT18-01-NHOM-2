<?php

namespace App\Services;

use App\Config\Database;

class CompanySettingsService
{
    private static ?array $cache = null;

    public static function getDefaults(): array
    {
        return [
            'id'                      => 1,
            'company_name'            => 'CÔNG TY CỔ PHẦN CƠ KHÍ & THÉP VIỆT NAM',
            'plant_name'              => 'Nhà máy Cán Thép Số 1 - KCN VSIP',
            'tax_code'                => '0108999888',
            'address'                 => 'Lô CN-05, Khu Công Nghiệp VSIP, Bắc Ninh',
            'hotline'                 => '024-3888-9999',
            'email'                   => 'qa@vietsteel-factory.vn',
            'director_name'           => 'Nguyễn Văn Giám Đốc',
            'logo_url'                => '',
            'default_unit_price_vnd'  => 350000,
            'default_rework_cost_vnd' => 85000,
            'telegram_bot_token'      => '',
            'telegram_chat_id'        => '',
            'zalo_webhook_url'        => '',
            'alert_email'             => '',
        ];
    }

    public static function get(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $defaults = self::getDefaults();
        try {
            $db = Database::getConnection();
            $row = $db->query('SELECT * FROM company_settings WHERE id = 1 LIMIT 1')->fetch();
            if (is_array($row)) {
                self::$cache = array_merge($defaults, $row);
                return self::$cache;
            }
        } catch (\Throwable $e) {
        }
        self::$cache = $defaults;
        return self::$cache;
    }

    public static function update(array $data): bool
    {
        $db = Database::getConnection();
        $stmt = $db->prepare("
            INSERT INTO company_settings
            (id, company_name, plant_name, tax_code, address, hotline, email, director_name, logo_url,
             default_unit_price_vnd, default_rework_cost_vnd, telegram_bot_token, telegram_chat_id, zalo_webhook_url, alert_email)
            VALUES
            (1, :cname, :pname, :tax, :addr, :hotline, :email, :director, :logo, :uprice, :rcost, :tg_tok, :tg_chat, :zalo, :aemail)
            ON DUPLICATE KEY UPDATE
                company_name = VALUES(company_name),
                plant_name = VALUES(plant_name),
                tax_code = VALUES(tax_code),
                address = VALUES(address),
                hotline = VALUES(hotline),
                email = VALUES(email),
                director_name = VALUES(director_name),
                logo_url = VALUES(logo_url),
                default_unit_price_vnd = VALUES(default_unit_price_vnd),
                default_rework_cost_vnd = VALUES(default_rework_cost_vnd),
                telegram_bot_token = VALUES(telegram_bot_token),
                telegram_chat_id = VALUES(telegram_chat_id),
                zalo_webhook_url = VALUES(zalo_webhook_url),
                alert_email = VALUES(alert_email)
        ");
        $ok = $stmt->execute([
            ':cname'    => mb_substr(trim((string)($data['company_name'] ?? 'CÔNG TY CỔ PHẦN CƠ KHÍ & THÉP VIỆT NAM')), 0, 180),
            ':pname'    => mb_substr(trim((string)($data['plant_name'] ?? '')), 0, 180),
            ':tax'      => mb_substr(trim((string)($data['tax_code'] ?? '')), 0, 40),
            ':addr'     => mb_substr(trim((string)($data['address'] ?? '')), 0, 255),
            ':hotline'  => mb_substr(trim((string)($data['hotline'] ?? '')), 0, 40),
            ':email'    => mb_substr(trim((string)($data['email'] ?? '')), 0, 120),
            ':director' => mb_substr(trim((string)($data['director_name'] ?? '')), 0, 120),
            ':logo'     => mb_substr(trim((string)($data['logo_url'] ?? '')), 0, 255) ?: null,
            ':uprice'   => max(1000, (int)($data['default_unit_price_vnd'] ?? 350000)),
            ':rcost'    => max(0, (int)($data['default_rework_cost_vnd'] ?? 85000)),
            ':tg_tok'   => mb_substr(trim((string)($data['telegram_bot_token'] ?? '')), 0, 255) ?: null,
            ':tg_chat'  => mb_substr(trim((string)($data['telegram_chat_id'] ?? '')), 0, 120) ?: null,
            ':zalo'     => mb_substr(trim((string)($data['zalo_webhook_url'] ?? '')), 0, 255) ?: null,
            ':aemail'   => mb_substr(trim((string)($data['alert_email'] ?? '')), 0, 150) ?: null,
        ]);
        self::$cache = null;
        return $ok;
    }

    public static function formatVnd(int|float $amount): string
    {
        return number_format((float)$amount, 0, ',', '.') . ' đ';
    }
}
