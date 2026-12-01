<?php

namespace App\Controllers;

use App\Models\ProductModel;

class ReportController
{
    private ProductModel $productModel;

    public function __construct()
    {
        $this->productModel = new ProductModel();
    }

    /**
     * Xuất danh sách kiểm định ra file CSV (RFC 4180 và chuẩn UTF-8 BOM cho Excel tiếng Việt)
     */
    public function exportCsv(): void
    {
        AuthController::requireAuth();

        $status = $_GET['status'] ?? null;
        $keyword = trim($_GET['keyword'] ?? '');

        // Lấy toàn bộ bản ghi theo bộ lọc (không phân trang)
        $inspections = $this->productModel->getAll($status, $keyword, 1, 10000);

        $filename = "bao_cao_kiem_dinh_be_mat_" . date('Ymd_His') . ".csv";

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $output = fopen('php://output', 'w');

        // Ghi UTF-8 BOM để Microsoft Excel hiển thị đúng tiếng Việt có dấu
        fputs($output, "\xEF\xBB\xBF");

        // Ghi dòng tiêu đề
        fputcsv($output, [
            'ID',
            'Mã sản phẩm',
            'Lô sản xuất',
            'Trạng thái AI',
            'Trạng thái cuối (QC)',
            'Số lỗi phát hiện',
            'Độ tin cậy lớn nhất',
            'Phiên bản Model',
            'Nhân viên thực hiện',
            'Ghi chú QC',
            'Thời gian kiểm định'
        ]);

        foreach ($inspections as $row) {
            fputcsv($output, [
                $row['id'],
                $row['product_code'],
                $row['batch_no'] ?? 'N/A',
                $row['ai_status'],
                $row['final_status'],
                $row['defect_count'],
                $row['confidence_score'] !== null ? number_format($row['confidence_score'], 4) : 'N/A',
                $row['model_version'] ?? 'N/A',
                $row['operator_name'] ?? 'Hệ thống',
                $row['operator_note'] ?? '',
                $row['created_at']
            ]);
        }

        fclose($output);
        exit;
    }
}
