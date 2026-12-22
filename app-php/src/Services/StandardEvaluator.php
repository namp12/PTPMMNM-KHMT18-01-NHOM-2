<?php

namespace App\Services;

use App\Config\Database;
use App\Models\BatchModel;
use App\Models\NcrModel;
use App\Models\ProductModel;
use App\Models\StandardModel;

class StandardEvaluator
{
    /**
     * Đánh giá kết quả kiểm định AI theo Tiêu chuẩn kiểm tra (Business Rules),
     * tự động kích hoạt HOLD lô / Tightened Inspection / mở NCR / gắn nhãn PASS_AFTER_REWORK.
     */
    public static function evaluateAndApply(
        int $inspectionId,
        string $productCode,
        ?string $batchNo,
        bool $aiOnline,
        string $aiStatus,
        array $defectsList,
        float $maxConfidence,
        string $rawImageAbsPath,
        ?int $actorId = null
    ): array {
        $productModel = new ProductModel();
        $standardModel = new StandardModel();
        $inspection = $productModel->getById($inspectionId);
        $reworkOfId = !empty($inspection['rework_of_inspection_id']) ? (int)$inspection['rework_of_inspection_id'] : 0;

        $standard = $standardModel->resolveActiveStandard($productCode, $batchNo);
        $stdId = $standard ? (int)$standard['id'] : null;

        // 1. Fallback Degraded Mode khi AI offline
        if (!$aiOnline) {
            $summary = 'Fallback MANUAL_ONLY: AI Service không phản hồi (AI_BYPASSED=true). Bắt buộc QC kiểm tra thủ công.';
            $productModel->updateQmsEvaluation($inspectionId, 'UNCERTAIN', $stdId, $summary, true);
            return [
                'verdict'       => 'UNCERTAIN',
                'standard_code' => $standard['standard_code'] ?? null,
                'summary'       => $summary,
                'actions_taken' => ['MANUAL_FALLBACK'],
            ];
        }

        $dims = is_file($rawImageAbsPath) ? @getimagesize($rawImageAbsPath) : false;
        $imgW = is_array($dims) && !empty($dims[0]) ? (int)$dims[0] : 640;
        $imgH = is_array($dims) && !empty($dims[1]) ? (int)$dims[1] : 640;
        $imgArea = max(1, $imgW * $imgH);

        $minReviewConf = $standard ? (float)$standard['min_review_confidence'] : 0.50;
        $autoPassConf = $standard ? (float)$standard['auto_pass_confidence'] : 0.85;
        $maxDefectCount = $standard ? (int)$standard['max_defect_count'] : 0;
        $maxTotalAreaPct = $standard ? (float)$standard['max_defect_area_pct'] : 2.50;
        $holdRatePct = $standard ? (float)$standard['hold_defect_rate_pct'] : 10.0;
        $rules = $standard['rules'] ?? [];

        $perCodeCount = [];
        $totalDefectAreaPx = 0;
        $violations = [];
        $triggeredActions = [];

        foreach ($defectsList as $d) {
            $code = strtolower(trim((string)($d['defect_type'] ?? 'unknown')));
            $conf = (float)($d['confidence'] ?? 0.0);
            $box = $d['box'] ?? [];
            $x1 = (int)($box['x1'] ?? 0);
            $y1 = (int)($box['y1'] ?? 0);
            $x2 = (int)($box['x2'] ?? 0);
            $y2 = (int)($box['y2'] ?? 0);
            $areaPx = max(0, ($x2 - $x1) * ($y2 - $y1));
            $singleAreaPct = round(($areaPx / $imgArea) * 100.0, 3);
            $totalDefectAreaPx += $areaPx;
            $perCodeCount[$code] = ($perCodeCount[$code] ?? 0) + 1;

            $cxRatio = (($x1 + $x2) * 0.5) / $imgW;
            $cyRatio = (($y1 + $y2) * 0.5) / $imgH;
            $isBorder = ($cxRatio < 0.12 || $cxRatio > 0.88 || $cyRatio < 0.12 || $cyRatio > 0.88);
            $hZone = $cxRatio < 0.34 ? 'LEFT' : ($cxRatio > 0.66 ? 'RIGHT' : 'CENTER');

            foreach ($rules as $rule) {
                $rCode = strtolower(trim((string)$rule['defect_code']));
                if ($rCode !== '*' && $rCode !== $code) {
                    continue;
                }
                if ($conf < (float)$rule['min_confidence']) {
                    continue;
                }
                $zone = (string)$rule['forbidden_zone'];
                $zoneHit = ($zone === 'ANY')
                    || ($zone === 'BORDER' && $isBorder)
                    || ($zone === $hZone);

                $cntExceeded = $perCodeCount[$code] > (int)$rule['max_allowed_count'];
                $areaExceeded = $singleAreaPct > (float)$rule['max_single_area_pct'];

                if ($zoneHit || $cntExceeded || $areaExceeded) {
                    $violations[] = sprintf(
                        'Vi phạm %s (%s): count=%d/%d, area=%.2f%%/%.2f%%, zone=%s',
                        $code,
                        $standard['standard_code'] ?? 'STD',
                        $perCodeCount[$code],
                        (int)$rule['max_allowed_count'],
                        $singleAreaPct,
                        (float)$rule['max_single_area_pct'],
                        $isBorder ? 'BORDER' : $hZone
                    );
                    $triggeredActions[(string)$rule['violation_action']] = true;
                }
            }
        }

        $defectCount = count($defectsList);
        $totalAreaPct = round(($totalDefectAreaPx / $imgArea) * 100.0, 3);

        if ($defectCount > $maxDefectCount && $defectCount > 0) {
            $violations[] = "Tổng số lỗi ({$defectCount}) vượt ngưỡng tiêu chuẩn ({$maxDefectCount}).";
        }
        if ($totalAreaPct > $maxTotalAreaPct && $defectCount > 0) {
            $violations[] = sprintf('Tổng diện tích lỗi (%.2f%%) vượt ngưỡng cho phép (%.2f%%).', $totalAreaPct, $maxTotalAreaPct);
        }

        // 2. Quyết định Business Verdict
        if ($defectCount === 0 && $aiStatus === 'OK') {
            $verdict = $reworkOfId > 0 ? 'PASS_AFTER_REWORK' : 'AUTO_PASS';
            $summary = $reworkOfId > 0
                ? "Đạt chuẩn sau Rework (liên kết hồ sơ gốc #{$reworkOfId})."
                : ('Đạt chuẩn tự động theo ' . ($standard['standard_code'] ?? 'tiêu chuẩn mặc định') . '.');
        } elseif (!empty($violations) && $maxConfidence >= $minReviewConf) {
            $verdict = 'FAIL_RULE';
            $summary = implode(' | ', array_slice(array_unique($violations), 0, 3));
        } elseif ($maxConfidence < $minReviewConf) {
            $verdict = 'UNCERTAIN';
            $summary = sprintf('Độ tin cậy thấp (%.2f < %.2f) — gắn nhãn UNCERTAIN chờ QC xác nhận.', $maxConfidence, $minReviewConf);
        } elseif ($maxConfidence < $autoPassConf) {
            $verdict = 'REVIEW_REQUIRED';
            $summary = sprintf('Độ tin cậy vùng trung gian (%.2f trong [%.2f..%.2f]) — bắt buộc QC review.', $maxConfidence, $minReviewConf, $autoPassConf);
        } else {
            $verdict = 'FAIL_RULE';
            $summary = 'Phát hiện khuyết tật độ tin cậy cao vượt tiêu chuẩn.';
        }

        $productModel->updateQmsEvaluation($inspectionId, $verdict, $stdId, $summary, false);

        // 3. Nếu là Rework đạt chuẩn -> cập nhật hồ sơ NCR liên kết
        $db = Database::getConnection();
        if ($verdict === 'PASS_AFTER_REWORK' && $reworkOfId > 0) {
            try {
                $db->prepare("
                    UPDATE nonconformances
                    SET rework_inspection_id = :rw_id,
                        status = CASE WHEN status IN ('OPEN','UNDER_REVIEW','CONTAINED','CORRECTIVE_ACTION') THEN 'VERIFICATION' ELSE status END,
                        updated_at = NOW()
                    WHERE inspection_id = :orig_id OR id = :ncr_id
                ")->execute([
                    ':rw_id'   => $inspectionId,
                    ':orig_id' => $reworkOfId,
                    ':ncr_id'  => (int)($inspection['ncr_id'] ?? 0),
                ]);
            } catch (\Throwable $e) {
            }
        }

        // 4. Tự động mở NCR nếu vi phạm quy tắc OPEN_NCR
        $actionsExecuted = [];
        if (isset($triggeredActions['OPEN_NCR']) && $verdict === 'FAIL_RULE') {
            try {
                $chk = $db->prepare('SELECT id FROM nonconformances WHERE inspection_id = :iid LIMIT 1');
                $chk->execute([':iid' => $inspectionId]);
                $existingNcr = $chk->fetchColumn();
                if (!$existingNcr) {
                    $ncrModel = new NcrModel();
                    $topCode = (string)($defectsList[0]['defect_type'] ?? 'surface_defect');
                    $ncrId = $ncrModel->create([
                        'inspection_id'          => $inspectionId,
                        'batch_no'               => $batchNo ?: null,
                        'product_code'           => $productCode,
                        'violated_standard_code' => $standard['standard_code'] ?? null,
                        'title'                  => "[Auto-QMS] Vi phạm tiêu chuẩn trên {$productCode} ({$topCode})",
                        'defect_code'            => $topCode,
                        'severity'               => 'CRITICAL',
                        'description'            => "Tự động mở NCR do vi phạm Business Rule: {$summary}",
                        'disposition'            => 'QUARANTINE',
                        'reported_by'            => $actorId ?: ($inspection['operator_id'] ?? 1),
                        'owner_id'               => null,
                        'due_date'               => date('Y-m-d', strtotime('+2 days')),
                    ]);
                    $db->prepare('UPDATE inspections SET ncr_id = :nid WHERE id = :iid')
                        ->execute([':nid' => $ncrId, ':iid' => $inspectionId]);
                    $actionsExecuted[] = "OPENED_NCR#{$ncrId}";
                }
            } catch (\Throwable $e) {
            }
        }

        // 5. Tự động đánh giá ngưỡng lỗi Lô -> HOLD & siết chặt AQL sang TIGHTENED_100
        if ($batchNo !== null && trim($batchNo) !== '') {
            try {
                $batchModel = new BatchModel();
                $eval = $batchModel->evaluateBatchHold(trim($batchNo), $holdRatePct);
                $forceHold = isset($triggeredActions['HOLD_BATCH']);
                if ($forceHold || ((int)($eval['total_inspected'] ?? 0) > 0 && (float)($eval['defect_rate_pct'] ?? 0) > $holdRatePct)) {
                    $batchModel->transitionByBatchNo(
                        trim($batchNo),
                        'HOLD',
                        $actorId,
                        $forceHold
                            ? "Tự động HOLD lô do vi phạm quy tắc CRITICAL: {$summary}"
                            : "Tự động HOLD lô do tỷ lệ lỗi ({$eval['defect_rate_pct']}%) vượt ngưỡng {$holdRatePct}%."
                    );
                    if ($stdId !== null) {
                        $standardModel->tightenSamplingMode($stdId);
                    }
                    $actionsExecuted[] = 'BATCH_HOLD';
                }
            } catch (\Throwable $e) {
            }
        }

        return [
            'verdict'       => $verdict,
            'standard_code' => $standard['standard_code'] ?? null,
            'summary'       => $summary,
            'actions_taken' => $actionsExecuted,
        ];
    }
}
