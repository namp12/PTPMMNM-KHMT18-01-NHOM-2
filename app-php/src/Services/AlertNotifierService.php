<?php

namespace App\Services;

use App\Config\Database;
use PDO;

class AlertNotifierService
{
    /**
     * Gửi cảnh báo tức thì tới Telegram / Zalo Webhook (nếu đã cấu hình) hoặc ghi nhận chế độ mô phỏng để Giám đốc & Quản đốc nắm bắt ngay.
     */
    public static function notify(
        string $eventType,
        string $title,
        string $messageBody,
        string $severity = 'WARNING',
        ?string $preferredChannel = null
    ): array {
        $cfg = CompanySettingsService::get();
        $results = [];

        $tgToken = trim((string)($cfg['telegram_bot_token'] ?? ''));
        $tgChat  = trim((string)($cfg['telegram_chat_id'] ?? ''));
        $zaloUrl = trim((string)($cfg['zalo_webhook_url'] ?? ''));
        $text = "🚨 [{$severity}] {$title}\n{$messageBody}\n🏭 " . ($cfg['company_name'] ?? 'Nhà máy QC') . ' • ' . date('H:i d/m/Y');

        $sentAny = false;

        if (($preferredChannel === null || $preferredChannel === 'TELEGRAM') && $tgToken !== '' && $tgChat !== '') {
            $sentAny = true;
            $url = "https://api.telegram.org/bot{$tgToken}/sendMessage";
            $res = self::httpPostJson($url, ['chat_id' => $tgChat, 'text' => $text]);
            self::logDispatch('TELEGRAM', $eventType, $severity, $title, $messageBody, $res['ok'] ? 'SENT' : 'FAILED', $res['note']);
            $results[] = ['channel' => 'TELEGRAM', 'status' => $res['ok'] ? 'SENT' : 'FAILED', 'note' => $res['note']];
        }

        if (($preferredChannel === null || $preferredChannel === 'ZALO') && $zaloUrl !== '') {
            $sentAny = true;
            if (!SecurityHelper::isSafeOutboundUrl($zaloUrl)) {
                self::logDispatch('ZALO', $eventType, $severity, $title, $messageBody, 'FAILED', 'Blocked by SSRF Guard');
                $results[] = ['channel' => 'ZALO', 'status' => 'FAILED', 'note' => 'Blocked by SSRF Guard'];
            } else {
                $res = self::httpPostJson($zaloUrl, [
                    'event'    => $eventType,
                    'severity' => $severity,
                    'title'    => $title,
                    'message'  => $text,
                    'sent_at'  => date('c'),
                ]);
                self::logDispatch('ZALO', $eventType, $severity, $title, $messageBody, $res['ok'] ? 'SENT' : 'FAILED', $res['note']);
                $results[] = ['channel' => 'ZALO', 'status' => $res['ok'] ? 'SENT' : 'FAILED', 'note' => $res['note']];
            }
        }

        if (!$sentAny) {
            $ch = in_array($preferredChannel, ['TELEGRAM', 'ZALO', 'EMAIL'], true) ? $preferredChannel : 'ZALO';
            $note = 'Chế độ mô phỏng nội bộ (Chưa nhập Token/Webhook thật trong Cài đặt Công ty)';
            self::logDispatch($ch, $eventType, $severity, $title, $messageBody, 'SIMULATED', $note);
            $results[] = ['channel' => $ch, 'status' => 'SIMULATED', 'note' => $note];
        }

        return $results;
    }

    public static function getRecentDispatches(int $limit = 25): array
    {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare('SELECT * FROM alert_dispatches ORDER BY id DESC LIMIT :lim');
            $stmt->bindValue(':lim', max(1, min(100, $limit)), PDO::PARAM_INT);
            $stmt->execute();
            return $stmt->fetchAll();
        } catch (\Throwable $e) {
            return [];
        }
    }

    private static function logDispatch(
        string $channel,
        string $eventType,
        string $severity,
        string $title,
        string $body,
        string $status,
        string $note
    ): void {
        try {
            $db = Database::getConnection();
            $stmt = $db->prepare("
                INSERT INTO alert_dispatches (channel, event_type, severity, title, message_body, delivery_status, response_note)
                VALUES (:ch, :et, :sev, :ti, :bd, :st, :nt)
            ");
            $stmt->execute([
                ':ch'  => in_array($channel, ['TELEGRAM', 'ZALO', 'EMAIL', 'SYSTEM'], true) ? $channel : 'SYSTEM',
                ':et'  => mb_substr($eventType, 0, 64),
                ':sev' => in_array($severity, ['INFO', 'WARNING', 'CRITICAL'], true) ? $severity : 'WARNING',
                ':ti'  => mb_substr($title, 0, 180),
                ':bd'  => $body,
                ':st'  => in_array($status, ['SENT', 'SIMULATED', 'FAILED'], true) ? $status : 'SIMULATED',
                ':nt'  => mb_substr($note, 0, 255),
            ]);
        } catch (\Throwable $e) {
        }
    }

    private static function httpPostJson(string $url, array $payload): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 4,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_FOLLOWLOCATION => false,
        ]);
        curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($code >= 200 && $code < 300) {
            return ['ok' => true, 'note' => "HTTP {$code} OK"];
        }
        return ['ok' => false, 'note' => $err ?: "HTTP {$code}"];
    }
}
