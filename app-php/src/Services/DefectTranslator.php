<?php

namespace App\Services;

class DefectTranslator
{
    /**
     * Từ điển chuẩn hóa tiếng Việt cho toàn bộ 15+ lớp khuyết tật bề mặt (NEU-DET + GC10-DET)
     *
     * @var array<string, array{vi: string, severity: string, action: string, desc: string}>
     */
    private const CATALOG = [
        'crazing' => [
            'vi'       => 'Vết rạn chân chim',
            'severity' => 'HIGH',
            'action'   => 'SCRAP — Loại bỏ tấm nứt rạn hoặc cắt bỏ vùng biên',
            'desc'     => 'Mạng lưới vết nứt mảnh đan xen trên bề mặt thép cán.',
        ],
        'inclusion' => [
            'vi'       => 'Tạp chất bề mặt',
            'severity' => 'MEDIUM',
            'action'   => 'REWORK — Mài / làm sạch tạp chất bề mặt',
            'desc'     => 'Hạt tạp chất phi kim hoặc đốm lạ lẫn vào lớp bề mặt.',
        ],
        'inclusion_gc10' => [
            'vi'       => 'Tạp chất xỉ cán',
            'severity' => 'MEDIUM',
            'action'   => 'REWORK — Làm sạch xỉ cán và kiểm tra bề mặt trục',
            'desc'     => 'Tạp chất hoặc xỉ cán bám ép trên bề mặt thép nguội.',
        ],
        'patches' => [
            'vi'       => 'Mảng bám / Ố màu',
            'severity' => 'MEDIUM',
            'action'   => 'REWORK — Tẩy rửa hóa chất / đánh bóng lại bề mặt',
            'desc'     => 'Vùng bề mặt bị oxy hóa, bám bẩn hoặc biến màu diện rộng.',
        ],
        'pitted_surface' => [
            'vi'       => 'Rỗ bề mặt',
            'severity' => 'HIGH',
            'action'   => 'REWORK — Kiểm tra độ sâu hố rỗ, xử lý cơ khí hoặc hạ cấp',
            'desc'     => 'Cụm lỗ rỗ li ti do bọt khí hoặc ăn mòn cục bộ.',
        ],
        'rolled-in_scale' => [
            'vi'       => 'Vảy cán oxit',
            'severity' => 'MEDIUM',
            'action'   => 'REWORK — Tẩy gỉ (pickling) và kiểm tra hệ thống phun tẩy vảy',
            'desc'     => 'Dải vảy oxit sắt bị ép lún vào bề mặt tấm kim loại khi cán.',
        ],
        'rolled_in_scale' => [
            'vi'       => 'Vảy cán oxit',
            'severity' => 'MEDIUM',
            'action'   => 'REWORK — Tẩy gỉ (pickling) và kiểm tra hệ thống phun tẩy vảy',
            'desc'     => 'Dải vảy oxit sắt bị ép lún vào bề mặt tấm kim loại khi cán.',
        ],
        'scratches' => [
            'vi'       => 'Vết trầy xước',
            'severity' => 'HIGH',
            'action'   => 'REWORK — Đánh bóng cơ học và kiểm tra con lăn dẫn hướng',
            'desc'     => 'Đường xước thẳng hoặc cong sắc cạnh do va quệt cơ học.',
        ],
        'crease' => [
            'vi'       => 'Nếp gấp / Vết nhăn',
            'severity' => 'HIGH',
            'action'   => 'SCRAP — Cắt bỏ đoạn băng bị gấp nếp, chỉnh lực căng cuộn',
            'desc'     => 'Nếp gấp hoặc vết nhăn biến dạng dẻo trên bề mặt tấm mỏng.',
        ],
        'crescent_gap' => [
            'vi'       => 'Khuyết mép lưỡi liềm',
            'severity' => 'CRITICAL',
            'action'   => 'SCRAP — Cắt xén biên tấm và kiểm tra dao xén mép',
            'desc'     => 'Vết khuyết lõm hình bán nguyệt / lưỡi liềm ở mép tấm kim loại.',
        ],
        'oil_spot' => [
            'vi'       => 'Vết dầu loang',
            'severity' => 'LOW',
            'action'   => 'REWORK — Tẩy dầu bề mặt và kiểm tra phớt dầu máy cán',
            'desc'     => 'Vệt dầu bôi trơn hoặc nhũ tương đọng loang trên bề mặt.',
        ],
        'punching' => [
            'vi'       => 'Lỗi đột lỗ / Thủng',
            'severity' => 'CRITICAL',
            'action'   => 'SCRAP — Loại bỏ phế phẩm bị thủng bề mặt',
            'desc'     => 'Lỗ thủng hoặc vết đột xuyên qua chiều dày tấm kim loại.',
        ],
        'punching_hole' => [
            'vi'       => 'Lỗi đột lỗ / Thủng',
            'severity' => 'CRITICAL',
            'action'   => 'SCRAP — Loại bỏ phế phẩm bị thủng bề mặt',
            'desc'     => 'Lỗ thủng hoặc vết đột xuyên qua chiều dày tấm kim loại.',
        ],
        'rolled_pit' => [
            'vi'       => 'Hố rỗ trục cán',
            'severity' => 'HIGH',
            'action'   => 'REWORK — Kiểm tra và mài lại bề mặt trục cán làm việc',
            'desc'     => 'Vết lõm/rỗ lặp lại có chu kỳ do dị vật bám trên trục cán.',
        ],
        'silk_spot' => [
            'vi'       => 'Vết xước sợi mảnh',
            'severity' => 'MEDIUM',
            'action'   => 'REWORK — Đánh bóng tinh bề mặt tấm',
            'desc'     => 'Dải vân xước mảnh dạng sợi tơ phân bố dọc chiều cán.',
        ],
        'waist_folding' => [
            'vi'       => 'Nếp gấp ngang tấm',
            'severity' => 'HIGH',
            'action'   => 'REWORK — Cân chỉnh máy nắn phẳng (leveler) và lực xả cuộn',
            'desc'     => 'Vệt gãy / nếp gấp ngang thân băng thép khi xả cuộn.',
        ],
        'water_spot' => [
            'vi'       => 'Vết đọng nước / Ẩm',
            'severity' => 'LOW',
            'action'   => 'REWORK — Sấy khô, lau sạch và kiểm tra hệ thống thổi khí khô',
            'desc'     => 'Đốm ố tròn do giọt nước làm mát đọng lại và khô trên bề mặt.',
        ],
        'welding_line' => [
            'vi'       => 'Đường hàn nối băng',
            'severity' => 'MEDIUM',
            'action'   => 'REWORK — Đánh dấu cắt bỏ đoạn mối hàn nối cuộn',
            'desc'     => 'Đường giáp mối hàn nối giữa hai cuộn kim loại trên dây chuyền.',
        ],
    ];

    public static function toVietnamese(?string $code): string
    {
        $raw = trim((string)($code ?? ''));
        if ($raw === '' || strtoupper($raw) === 'NONE') {
            return 'Chưa có lỗi';
        }
        $key = strtolower($raw);
        if (isset(self::CATALOG[$key])) {
            return self::CATALOG[$key]['vi'];
        }
        $alt = str_replace('-', '_', $key);
        if (isset(self::CATALOG[$alt])) {
            return self::CATALOG[$alt]['vi'];
        }
        return ucfirst(str_replace(['_', '-'], ' ', $raw));
    }

    /**
     * Trả về nhãn song ngữ gọn đẹp: "Vết trầy xước (scratches)"
     */
    public static function formatLabel(?string $code): string
    {
        $raw = trim((string)($code ?? ''));
        if ($raw === '' || strtoupper($raw) === 'NONE') {
            return 'Chưa có lỗi';
        }
        $vi = self::toVietnamese($raw);
        return $vi . ' (' . $raw . ')';
    }

    /**
     * @return array{vi: string, severity: string, action: string, desc: string}
     */
    public static function getMetadata(string $code): array
    {
        $key = strtolower(trim($code));
        if (isset(self::CATALOG[$key])) {
            return self::CATALOG[$key];
        }
        $alt = str_replace('-', '_', $key);
        if (isset(self::CATALOG[$alt])) {
            return self::CATALOG[$alt];
        }
        return [
            'vi'       => self::toVietnamese($code),
            'severity' => 'MEDIUM',
            'action'   => 'REWORK — Kiểm tra và xử lý ngoại quan',
            'desc'     => 'Lớp khuyết tật tự động đồng bộ từ mô hình AI.',
        ];
    }

    /**
     * Bản đồ key => tên tiếng Việt phục vụ Alpine.js / Canvas phía trình duyệt
     *
     * @return array<string, string>
     */
    public static function getSimpleMap(): array
    {
        $map = [];
        foreach (self::CATALOG as $k => $meta) {
            $map[$k] = $meta['vi'];
        }
        return $map;
    }
}
