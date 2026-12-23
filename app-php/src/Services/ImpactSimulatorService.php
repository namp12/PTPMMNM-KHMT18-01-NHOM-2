<?php

namespace App\Services;

use App\Config\Database;
use PDO;

class ImpactSimulatorService
{
    /**
     * Mô phỏng tác động (Replay & Impact Simulation) của một Tiêu chuẩn mới / Ngưỡng AI mới
     * trên tập dữ liệu kiểm định lịch sử đã có đối chứng QC (không làm thay đổi CSDL thực).
     */
    public static function simulate(
        array $candidateStandard,
        ?float $candidateAiThreshold = null,
        int $sampleLimit = 200
    ): array {
        $db = Database::getConnection();
        $lim = max(10, min(1000, $sampleLimit));

        $stmt = $db->prepare("
            SELECT i.id, i.product_code, i.batch_no, i.ai_status, i.final_status,
                   i.business_verdict, i.defect_count, i.confidence_score,
                   i.defect_details, i.reviewed_by, i.original_image,
                   (SELECT COUNT(*) FROM inspection_defects d WHERE d.inspection_id = i.id AND d.is_false_positive = 0) AS true_box_count,
                   (SELECT COUNT(*) FROM inspection_defects d WHERE d.inspection_id = i.id AND d.is_false_positive = 1) AS fp_box_count
            FROM inspections i
            WHERE i.final_status IN ('OK', 'DEFECT')
            ORDER BY (i.reviewed_by IS NOT NULL) DESC, i.id DESC
            LIMIT :lim
        ");
        $stmt->bindValue(':lim', $lim, PDO::PARAM_INT);
        $stmt->execute();
        $rows = $stmt->fetchAll();

        $pattern = trim((string)($candidateStandard['product_pattern'] ?? '*')) ?: '*';
        $maxDefectCount = (int)($candidateStandard['max_defect_count'] ?? 0);
        $maxDefectAreaPct = (float)($candidateStandard['max_defect_area_pct'] ?? 2.5);
        $minReviewConf = (float)($candidateStandard['min_review_confidence'] ?? 0.50);
        $autoPassConf = (float)($candidateStandard['auto_pass_confidence'] ?? 0.85);
        $aiCutoff = $candidateAiThreshold !== null ? max(0.05, min(0.99, $candidateAiThreshold)) : 0.05;
        $rules = is_array($candidateStandard['rules'] ?? null) ? $candidateStandard['rules'] : [];

        $total = 0;
        $humanVerified = 0;
        $okToDefect = 0;
        $defectToOk = 0;
        $unchangedOk = 0;
        $unchangedDefect = 0;
        $manualReviewQueue = 0;
        $autoDecided = 0;

        $gtDefectTotal = 0;
        $gtOkTotal = 0;
        $curEscapeCount = 0;
        $candEscapeCount = 0;
        $curFpCount = 0;
        $candFpCount = 0;

        $changedSamples = [];

        foreach ($rows as $row) {
            $pCode = (string)$row['product_code'];
            if ($pattern !== '*' && !fnmatch($pattern, $pCode, FNM_CASEFOLD)) {
                continue;
            }
            $total++;
            $isReviewed = !empty($row['reviewed_by']) || ($row['business_verdict'] ?? '') === 'MANUAL_OVERRIDE';
            if ($isReviewed) {
                $humanVerified++;
            }

            $trueBoxes = (int)($row['true_box_count'] ?? 0);
            $fpBoxes = (int)($row['fp_box_count'] ?? 0);

            // Xác định Ground Truth (Nhãn chuẩn QC đã duyệt hoặc đối chiếu hộp lỗi thực/giả)
            if ($isReviewed) {
                $groundTruth = (string)$row['final_status'];
            } elseif ($fpBoxes > 0 && $trueBoxes === 0) {
                $groundTruth = 'OK';
            } else {
                $groundTruth = (string)$row['final_status'];
            }

            // Kết quả AI cảm biến ban đầu trước khi áp tiêu chuẩn mới
            $currentBaselineStatus = ((string)($row['ai_status'] ?? '') === 'DEFECT') ? 'DEFECT' : (string)$row['final_status'];

            $rawBoxes = !empty($row['defect_details']) ? json_decode((string)$row['defect_details'], true) : [];
            if (!is_array($rawBoxes)) {
                $rawBoxes = [];
            }

            $imgArea = 640 * 640;
            $filteredBoxes = [];
            foreach ($rawBoxes as $rb) {
                $c = (float)($rb['confidence'] ?? 0.0);
                if ($c >= $aiCutoff) {
                    $filteredBoxes[] = $rb;
                }
            }

            $maxConf = 0.0;
            $perCode = [];
            $totalAreaPx = 0;
            $violations = [];

            foreach ($filteredBoxes as $fb) {
                $code = strtolower(trim((string)($fb['defect_type'] ?? 'unknown')));
                $conf = (float)($fb['confidence'] ?? 0.0);
                if ($conf > $maxConf) {
                    $maxConf = $conf;
                }
                $bx = $fb['box'] ?? [];
                $x1 = (int)($bx['x1'] ?? 0);
                $y1 = (int)($bx['y1'] ?? 0);
                $x2 = (int)($bx['x2'] ?? 0);
                $y2 = (int)($bx['y2'] ?? 0);
                $areaPx = max(0, ($x2 - $x1) * ($y2 - $y1));
                $singlePct = round(($areaPx / $imgArea) * 100.0, 3);
                $totalAreaPx += $areaPx;
                $perCode[$code] = ($perCode[$code] ?? 0) + 1;

                $cxRatio = (($x1 + $x2) * 0.5) / 640.0;
                $cyRatio = (($y1 + $y2) * 0.5) / 640.0;
                $isBorder = ($cxRatio < 0.12 || $cxRatio > 0.88 || $cyRatio < 0.12 || $cyRatio > 0.88);
                $hZone = $cxRatio < 0.34 ? 'LEFT' : ($cxRatio > 0.66 ? 'RIGHT' : 'CENTER');

                foreach ($rules as $rule) {
                    $rCode = strtolower(trim((string)($rule['defect_code'] ?? '*')));
                    if ($rCode !== '*' && $rCode !== $code) {
                        continue;
                    }
                    if ($conf < (float)($rule['min_confidence'] ?? 0.45)) {
                        continue;
                    }
                    $zone = (string)($rule['forbidden_zone'] ?? 'NONE');
                    $zoneHit = ($zone === 'ANY') || ($zone === 'BORDER' && $isBorder) || ($zone === $hZone);
                    $cntExceeded = $perCode[$code] > (int)($rule['max_allowed_count'] ?? 0);
                    $areaExceeded = $singlePct > (float)($rule['max_single_area_pct'] ?? 2.0);
                    if ($zoneHit || $cntExceeded || $areaExceeded) {
                        $violations[] = "{$code} (conf=" . number_format($conf, 2) . ", area={$singlePct}%)";
                    }
                }
            }

            $candCount = count($filteredBoxes);
            $totalAreaPct = round(($totalAreaPx / $imgArea) * 100.0, 3);
            if ($candCount > $maxDefectCount && $candCount > 0) {
                $violations[] = "count={$candCount}>{$maxDefectCount}";
            }
            if ($totalAreaPct > $maxDefectAreaPct && $candCount > 0) {
                $violations[] = "area={$totalAreaPct}%>{$maxDefectAreaPct}%";
            }

            // Phán quyết dưới bộ Tiêu chuẩn mới
            if ($candCount === 0) {
                $candVerdict = 'AUTO_PASS';
                $candStatus = 'OK';
                $autoDecided++;
            } elseif (!empty($violations) && $maxConf >= $minReviewConf) {
                $candVerdict = 'FAIL_RULE';
                $candStatus = 'DEFECT';
                if ($maxConf >= $autoPassConf) {
                    $autoDecided++;
                } else {
                    $manualReviewQueue++;
                }
            } elseif ($maxConf < $minReviewConf) {
                // Độ tin cậy dưới ngưỡng sàn min_review_confidence -> không kết luận lỗi cứng
                $candVerdict = 'UNCERTAIN';
                $candStatus = 'OK';
                $manualReviewQueue++;
            } elseif (empty($violations)) {
                // Có vết nhỏ nằm trong giới hạn Limit Sample cho phép!
                $candVerdict = 'AUTO_PASS';
                $candStatus = 'OK';
                $autoDecided++;
            } else {
                $candVerdict = 'REVIEW_REQUIRED';
                $candStatus = 'DEFECT';
                $manualReviewQueue++;
            }

            $oldFinal = (string)$row['final_status'];
            if ($oldFinal === 'OK' && $candStatus === 'DEFECT') {
                $okToDefect++;
            } elseif ($oldFinal === 'DEFECT' && $candStatus === 'OK') {
                $defectToOk++;
            } elseif ($oldFinal === 'OK') {
                $unchangedOk++;
            } else {
                $unchangedDefect++;
            }

            // Thống kê Lọt lỗi (Escape Rate) & Báo giả (False Positive Rate) so với Ground Truth
            if ($groundTruth === 'DEFECT') {
                $gtDefectTotal++;
                if ($currentBaselineStatus === 'OK') {
                    $curEscapeCount++;
                }
                if ($candStatus === 'OK') {
                    $candEscapeCount++;
                }
            } else {
                $gtOkTotal++;
                if ($currentBaselineStatus === 'DEFECT') {
                    $curFpCount++;
                }
                if ($candStatus === 'DEFECT') {
                    $candFpCount++;
                }
            }

            if ($oldFinal !== $candStatus && count($changedSamples) < 30) {
                $changedSamples[] = [
                    'id'             => (int)$row['id'],
                    'product_code'   => $pCode,
                    'batch_no'       => $row['batch_no'] ?? '—',
                    'ground_truth'   => $groundTruth,
                    'human_reviewed' => $isReviewed,
                    'old_status'     => $oldFinal,
                    'new_status'     => $candStatus,
                    'new_verdict'    => $candVerdict,
                    'max_confidence' => round($maxConf, 3),
                    'reason'         => !empty($violations)
                        ? implode('; ', array_slice($violations, 0, 2))
                        : 'Nằm trong giới hạn Limit Sample / dưới ngưỡng cắt',
                ];
            }
        }

        $curEscapePct = $gtDefectTotal > 0 ? round(($curEscapeCount / $gtDefectTotal) * 100.0, 2) : 0.0;
        $candEscapePct = $gtDefectTotal > 0 ? round(($candEscapeCount / $gtDefectTotal) * 100.0, 2) : 0.0;
        $curFpPct = $gtOkTotal > 0 ? round(($curFpCount / $gtOkTotal) * 100.0, 2) : 0.0;
        $candFpPct = $gtOkTotal > 0 ? round(($candFpCount / $gtOkTotal) * 100.0, 2) : 0.0;
        $autoRatePct = $total > 0 ? round(($autoDecided / $total) * 100.0, 1) : 0.0;

        $riskAdvisory = 'AN TOÀN BAN HÀNH';
        if ($candEscapePct > $curEscapePct + 5.0) {
            $riskAdvisory = 'CẢNH BÁO RỦI RO CAO: Tỷ lệ lọt lỗi (Escape Rate) tăng mạnh (+' . number_format($candEscapePct - $curEscapePct, 2) . '%) — nguy cơ lọt hàng lỗi ra khách hàng!';
        } elseif ($candFpPct > $curFpPct + 10.0) {
            $riskAdvisory = 'LƯU Ý VẬN HÀNH: Tỷ lệ báo giả (False Positive) tăng (+' . number_format($candFpPct - $curFpPct, 2) . '%) — sẽ làm tăng tải review thủ công của QC.';
        }

        return [
            'standard_code'           => $candidateStandard['standard_code'] ?? 'CUSTOM-SIM',
            'ai_threshold'            => $aiCutoff,
            'total_samples'           => $total,
            'human_verified_count'    => $humanVerified,
            'ok_to_defect'            => $okToDefect,
            'defect_to_ok'            => $defectToOk,
            'unchanged_ok'            => $unchangedOk,
            'unchanged_defect'        => $unchangedDefect,
            'manual_review_queue'     => $manualReviewQueue,
            'auto_decision_rate_pct'  => $autoRatePct,
            'current_escape_rate_pct' => $curEscapePct,
            'candidate_escape_pct'    => $candEscapePct,
            'delta_escape_pct'        => round($candEscapePct - $curEscapePct, 2),
            'current_fp_rate_pct'     => $curFpPct,
            'candidate_fp_pct'        => $candFpPct,
            'delta_fp_pct'            => round($candFpPct - $curFpPct, 2),
            'risk_advisory'           => $riskAdvisory,
            'changed_samples'         => $changedSamples,
        ];
    }
}
