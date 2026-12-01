<?php

namespace App\Controllers;

use App\Models\ProductModel;
use App\Services\SecurityHelper;

class ReportController
{
    private ProductModel $productModel;

    public function __construct()
    {
        $this->productModel = new ProductModel();
    }

    /**
     * Xuất danh sách kiểm định ra file CSV (UTF-8 BOM cho Excel & chống CSV Formula Injection)
     */
    public function exportCsv(): void
    {
        AuthController::requireAuth();

        $status = $_GET['status'] ?? null;
        $keyword = trim($_GET['keyword'] ?? '');

        $inspections = $this->productModel->getAll($status, $keyword, 1, 10000);
        $filename = "bao_cao_kiem_dinh_be_mat_" . date('Ymd_His') . ".csv";

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('X-Content-Type-Options: nosniff');
        header('Pragma: no-cache');
        header('Expires: 0');

        $output = fopen('php://output', 'w');
        fputs($output, "\xEF\xBB\xBF");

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
                (int)$row['id'],
                SecurityHelper::sanitizeCsvCell($row['product_code']),
                SecurityHelper::sanitizeCsvCell($row['batch_no'] ?? 'N/A'),
                SecurityHelper::sanitizeCsvCell($row['ai_status']),
                SecurityHelper::sanitizeCsvCell($row['final_status']),
                (int)$row['defect_count'],
                $row['confidence_score'] !== null ? number_format((float)$row['confidence_score'], 4) : 'N/A',
                SecurityHelper::sanitizeCsvCell($row['model_version'] ?? 'N/A'),
                SecurityHelper::sanitizeCsvCell($row['operator_name'] ?? 'Hệ thống'),
                SecurityHelper::sanitizeCsvCell($row['operator_note'] ?? ''),
                SecurityHelper::sanitizeCsvCell($row['created_at'])
            ]);
        }

        fclose($output);
        exit;
    }
}
