<?php
/**
 * Shared helper to fetch completed production counts for any process
 * across all meeting pages (TS, QC, CE, LE, AP) regardless of which
 * department page the team member belongs to.
 */
if (!function_exists('getMeetingProcessProduction')) {
    function getMeetingProcessProduction($mysqli, $emp_username, $proc_name, $from_date, $to_date) {
        $proc = strtoupper(trim((string)$proc_name));
        $emp  = (string)$emp_username;
        $from = (string)$from_date;
        $to   = (string)$to_date;

        $runSum = function ($sql, $types, ...$params) use ($mysqli) {
            $stmt = $mysqli->prepare($sql);
            if (!$stmt) return 0;
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();
            return (float)($row['total_prod'] ?? 0);
        };

        // 1. TS / PAG (Pages + TS_FQA + PAG_CRX)
        if (in_array($proc, ['PAG', 'TS', 'PAGINATOR-TS'], true)) {
            $ts_pages = $runSum(
                "SELECT COALESCE(SUM(CAST(p.pages AS UNSIGNED)), 0) AS total_prod
                 FROM jobs j
                 LEFT JOIN pag p ON j.job_id = p.job_id
                 WHERE (p.assigned_to_pag = ? OR p.done_by = ? OR j.assigned_to = ?)
                   AND (p.pag_status_col = 'Completed' OR p.status IN ('Completed', 'Done'))
                   AND DATE(COALESCE(p.last_updated, p.created_at)) BETWEEN ? AND ?",
                "sssss", $emp, $emp, $emp, $from, $to
            );
            $ts_fqa = $runSum(
                "SELECT COALESCE(SUM(CAST(p.ts_fqa_count AS UNSIGNED)), 0) AS total_prod
                 FROM pag p
                 WHERE p.assigned_to_ts_fqa = ?
                   AND p.ts_fqa_status IN ('FQA completed', 'FQA Completed', 'Completed')
                   AND DATE(COALESCE(p.last_updated, p.created_at)) BETWEEN ? AND ?",
                "sss", $emp, $from, $to
            );
            $pag_crx = $runSum(
                "SELECT COALESCE(SUM(CAST(crx.pag_crx_count AS UNSIGNED)), 0) AS total_prod
                 FROM jobs j
                 JOIN qc_crx crx ON j.job_id = crx.job_id
                 WHERE crx.pag_crx_assigned_to = ?
                   AND crx.pag_crx_stage IN ('PAG_CRX_Compelete', 'PAG_CRX_Complete', 'Completed', 'Done')
                   AND DATE(COALESCE(crx.last_updated, crx.created_at, crx.qc_date, j.job_date)) BETWEEN ? AND ?",
                "sss", $emp, $from, $to
            );
            return $ts_pages + $ts_fqa + $pag_crx;
        }

        // 2. TAB/IMG & Table-CE (Table + Table_FQA)
        if (in_array($proc, ['TAB/IMG', 'TAB', 'TABLE-CE', 'TABLE'], true)) {
            $pag_tbl = $runSum(
                "SELECT COALESCE(SUM(CAST(p.tables_count AS UNSIGNED)), 0) AS total_prod
                 FROM pag p
                 WHERE p.assigned_to_table = ?
                   AND p.table_status = 'Completed'
                   AND DATE(COALESCE(p.last_updated, p.created_at)) BETWEEN ? AND ?",
                "sss", $emp, $from, $to
            );
            $pag_tbl_fqa = $runSum(
                "SELECT COALESCE(SUM(CAST(p.table_fqa_count AS UNSIGNED)), 0) AS total_prod
                 FROM pag p
                 WHERE p.assigned_to_table_fqa = ?
                   AND p.table_fqa_status IN ('FQA completed', 'FQA Completed', 'Completed')
                   AND DATE(COALESCE(p.last_updated, p.created_at)) BETWEEN ? AND ?",
                "sss", $emp, $from, $to
            );
            $total_tbl = $pag_tbl + $pag_tbl_fqa;
            if ($proc === 'TABLE-CE' && $total_tbl == 0) {
                $ce_tbl = $runSum(
                    "SELECT COALESCE(SUM(CAST(c.tables_count AS UNSIGNED)), 0) AS total_prod
                     FROM ce c
                     WHERE (c.assigned_to_content = ? OR c.assigned_to_img = ?)
                       AND c.status IN ('Completed', 'CE Done', 'CE & REF Done')
                       AND DATE(COALESCE(c.ce_comp_date, c.ce_date, c.date)) BETWEEN ? AND ?",
                    "ssss", $emp, $emp, $from, $to
                );
                return $ce_tbl;
            }
            return $total_tbl;
        }

        // 3. PRE-PAG (Word Process)
        if ($proc === 'PRE-PAG') {
            return $runSum(
                "SELECT COALESCE(SUM(CASE WHEN CAST(COALESCE(NULLIF(p.wp_count, ''), '0') AS UNSIGNED) > 0 THEN CAST(p.wp_count AS UNSIGNED) ELSE 1 END), 0) AS total_prod
                 FROM pag p
                 WHERE p.assigned_to_img = ?
                   AND p.word_status IN ('Completed', 'W-Complete', 'ID_Complete')
                   AND DATE(COALESCE(p.last_updated, p.created_at)) BETWEEN ? AND ?",
                "sss", $emp, $from, $to
            );
        }

        // 3b. TEMPLATE
        if ($proc === 'TEMPLATE') {
            return $runSum(
                "SELECT COALESCE(SUM(CAST(p.template_count AS UNSIGNED)), 0) AS total_prod
                 FROM pag p
                 WHERE p.assigned_to_template = ?
                   AND p.template_status = 'Completed'
                   AND DATE(COALESCE(p.last_updated, p.created_at)) BETWEEN ? AND ?",
                "sss", $emp, $from, $to
            );
        }

        // 4. TS_FQA
        if ($proc === 'TS_FQA') {
            return $runSum(
                "SELECT COALESCE(SUM(CAST(p.ts_fqa_count AS UNSIGNED)), 0) AS total_prod
                 FROM pag p
                 WHERE p.assigned_to_ts_fqa = ?
                   AND p.ts_fqa_status IN ('FQA completed', 'FQA Completed', 'Completed')
                   AND DATE(COALESCE(p.last_updated, p.created_at)) BETWEEN ? AND ?",
                "sss", $emp, $from, $to
            );
        }

        // 5. QC & QC/PAG (QC + QC_FQA)
        if (in_array($proc, ['QC', 'QC/PAG'], true)) {
            $qc_pages = $runSum(
                "SELECT COALESCE(SUM(CAST(p.pages AS UNSIGNED)), 0) AS total_prod
                 FROM jobs j
                 JOIN qc q ON j.job_id = q.job_id
                 LEFT JOIN pag p ON j.job_id = p.job_id
                 WHERE (q.assigned_to_qc = ? OR q.done_by = ?)
                   AND q.status IN ('Completed', 'Done')
                   AND DATE(COALESCE(q.qc_date, q.last_updated, j.job_date)) BETWEEN ? AND ?",
                "ssss", $emp, $emp, $from, $to
            );
            $qc_fqa_pages = $runSum(
                "SELECT COALESCE(SUM(CAST(p.pages AS UNSIGNED)), 0) AS total_prod
                 FROM jobs j
                 JOIN qc q ON j.job_id = q.job_id
                 LEFT JOIN pag p ON j.job_id = p.job_id
                 WHERE q.assigned_to_qc_fqa = ?
                   AND q.qc_fqa_status IN ('FQA completed', 'FQA Completed', 'Completed', 'Done')
                   AND DATE(COALESCE(q.qc_date, q.last_updated, j.job_date)) BETWEEN ? AND ?",
                "sss", $emp, $from, $to
            );
            return $qc_pages + $qc_fqa_pages;
        }

        // 6. QC_FQA
        if ($proc === 'QC_FQA') {
            return $runSum(
                "SELECT COALESCE(SUM(CAST(p.pages AS UNSIGNED)), 0) AS total_prod
                 FROM jobs j
                 JOIN qc q ON j.job_id = q.job_id
                 LEFT JOIN pag p ON j.job_id = p.job_id
                 WHERE q.assigned_to_qc_fqa = ?
                   AND q.qc_fqa_status IN ('FQA completed', 'FQA Completed', 'Completed', 'Done')
                   AND DATE(COALESCE(q.qc_date, q.last_updated, j.job_date)) BETWEEN ? AND ?",
                "sss", $emp, $from, $to
            );
        }

        // 7. PAG_CRX
        if ($proc === 'PAG_CRX') {
            return $runSum(
                "SELECT COALESCE(SUM(CAST(crx.pag_crx_count AS UNSIGNED)), 0) AS total_prod
                 FROM jobs j
                 JOIN qc_crx crx ON j.job_id = crx.job_id
                 WHERE crx.pag_crx_assigned_to = ?
                   AND crx.pag_crx_stage IN ('PAG_CRX_Compelete', 'PAG_CRX_Complete', 'Completed', 'Done')
                   AND DATE(COALESCE(crx.last_updated, crx.created_at, crx.qc_date, j.job_date)) BETWEEN ? AND ?",
                "sss", $emp, $from, $to
            );
        }

        // 8. QC_CRX
        if ($proc === 'QC_CRX') {
            return $runSum(
                "SELECT COALESCE(SUM(CAST(p.pages AS UNSIGNED)), 0) AS total_prod
                 FROM jobs j
                 JOIN qc_crx crx ON j.job_id = crx.job_id
                 LEFT JOIN pag p ON j.job_id = p.job_id
                 WHERE (crx.assigned_to_qc = ? OR crx.done_by = ?)
                   AND crx.qc_crx_stage IN ('QC_Complete', 'QC_RECRX_COMPLETE', 'Completed', 'Done')
                   AND DATE(COALESCE(crx.qc_date, crx.last_updated, crx.created_at, j.job_date)) BETWEEN ? AND ?",
                "ssss", $emp, $emp, $from, $to
            );
        }

        // 9. AP / AP_CRX / AP-QC (Process Member, Suppl. Member 1, Suppl. Member 2 -> Article Count)
        if (in_array($proc, ['AP', 'AP_CRX', 'AP-QC'], true)) {
            return $runSum(
                "SELECT COALESCE(SUM(
                    (CASE WHEN a.process_member = ? AND a.process_status = 'Completed' THEN COALESCE(NULLIF(j.word_count, 0), 0) ELSE 0 END) +
                    (CASE WHEN a.supplements_member = ? AND a.supplements_status = 'Completed' THEN COALESCE(NULLIF(j.word_count, 0), 0) ELSE 0 END) +
                    (CASE WHEN a.supplements_member_2 = ? AND a.supplements_status_2 = 'Completed' THEN COALESCE(NULLIF(j.word_count, 0), 0) ELSE 0 END)
                 ), 0) AS total_prod
                 FROM ap_assign a
                 JOIN jobs j ON a.job_id = j.job_id
                 WHERE (
                     (a.process_member = ? AND a.process_status = 'Completed')
                     OR (a.supplements_member = ? AND a.supplements_status = 'Completed')
                     OR (a.supplements_member_2 = ? AND a.supplements_status_2 = 'Completed')
                 )
                 AND DATE(COALESCE(a.last_updated, a.date, j.job_date)) BETWEEN ? AND ?",
                "ssssssss", $emp, $emp, $emp, $emp, $emp, $emp, $from, $to
            );
        }

        // 10. CE / Content-CE
        if (in_array($proc, ['CE', 'CONTENT-CE'], true)) {
            return $runSum(
                "SELECT COALESCE(SUM(COALESCE(NULLIF(c.word_count,0), NULLIF(j.word_count,0), 0)), 0) AS total_prod
                 FROM jobs j
                 LEFT JOIN ce c ON j.job_id = c.job_id
                 WHERE (c.assigned_to_content = ? OR (c.assigned_to_content IS NULL AND j.assigned_ce = ?))
                   AND (c.ce_status = 'Completed' OR (c.ce_status IS NULL AND c.status IN ('Completed', 'CE Done', 'CE & REF Done')))
                   AND DATE(COALESCE(c.ce_comp_date, c.ce_date, c.date, j.job_date)) BETWEEN ? AND ?",
                "ssss", $emp, $emp, $from, $to
            );
        }

        // 11. Reference-CE / CE-REF
        if (in_array($proc, ['REFERENCE-CE', 'CE-REF'], true)) {
            return $runSum(
                "SELECT COALESCE(SUM(CAST(COALESCE(NULLIF(c.ref,''), 0) AS UNSIGNED)), 0) AS total_prod
                 FROM ce c
                 WHERE c.assigned_to_img = ?
                   AND (c.ref_status = 'Completed' OR (c.ref_status IS NULL AND c.status IN ('Completed', 'REF Done', 'CE & REF Done')))
                   AND DATE(COALESCE(c.ref_comp_date, c.ce_date, c.date)) BETWEEN ? AND ?",
                "sss", $emp, $from, $to
            );
        }

        // 11b. REF/QC
        if (in_array($proc, ['REF/QC', 'REF-QC'], true)) {
            return $runSum(
                "SELECT COALESCE(SUM(CAST(COALESCE(NULLIF(c.ref,''), 0) AS UNSIGNED)), 0) AS total_prod
                 FROM ce c
                 WHERE c.assigned_to_ref_qc = ?
                   AND c.ref_qc_status = 'Completed'
                   AND DATE(COALESCE(c.ref_qc_comp_date, c.ce_date, c.date)) BETWEEN ? AND ?",
                "sss", $emp, $from, $to
            );
        }

        // 12. FQA-CE
        if ($proc === 'FQA-CE') {
            return $runSum(
                "SELECT COALESCE(SUM(CAST(COALESCE(NULLIF(c.fqa_count,''), 0) AS UNSIGNED)), 0) AS total_prod
                 FROM jobs j
                 LEFT JOIN ce c ON j.job_id = c.job_id
                 WHERE (j.assigned_to = ? OR c.done_by = ?)
                   AND (c.fqa_status = 'Completed' OR (c.fqa_status IS NULL AND c.status = 'Completed'))
                   AND DATE(COALESCE(c.fqa_comp_date, c.ce_date, c.date, j.job_date)) BETWEEN ? AND ?",
                "ssss", $emp, $emp, $from, $to
            );
        }

        // 13. LE
        if ($proc === 'LE') {
            return $runSum(
                "SELECT COALESCE(SUM(COALESCE(NULLIF(l.word_count,0), NULLIF(j.word_count,0), 0)), 0) AS total_prod
                 FROM jobs j
                 LEFT JOIN le l ON j.job_id = l.job_id
                 WHERE (l.assigned_to_le = ? OR j.assigned_le = ?)
                   AND l.status IN ('Completed', 'Done', 'LE Done', 'LE & LE-QC Done')
                   AND DATE(COALESCE(l.le_comp_date, l.le_date, l.date, j.job_date)) BETWEEN ? AND ?",
                "ssss", $emp, $emp, $from, $to
            );
        }

        // 14. LE-QC
        if ($proc === 'LE-QC') {
            return $runSum(
                "SELECT COALESCE(SUM(COALESCE(NULLIF(l.word_count,0), NULLIF(j.word_count,0), 0)), 0) AS total_prod
                 FROM jobs j
                 LEFT JOIN le l ON j.job_id = l.job_id
                 WHERE l.assigned_to_le_qc = ?
                   AND l.status IN ('Completed', 'Done', 'LE-QC Done', 'LE & LE-QC Done')
                   AND DATE(COALESCE(l.leqc_comp_date, l.le_date, l.date, j.job_date)) BETWEEN ? AND ?",
                "sss", $emp, $from, $to
            );
        }

        return null; // Unknown / unmapped process -> caller can use its default fallback
    }
}

if (!function_exists('getProductionLeaveMap')) {
    /**
     * Returns [employee_username => leave_days] for the given date range,
     * matching production.php (Approved leave_applications + production_daily_leaves).
     */
    function getProductionLeaveMap($mysqli, $from_date, $to_date) {
        $from = substr(trim((string)$from_date), 0, 10);
        $to   = substr(trim((string)$to_date), 0, 10);
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $from) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $to)) {
            return [];
        }

        $daily_leaves = [];

        // 1. Approved leaves from leave_applications (excluding Sundays)
        $chk_la = @$mysqli->query("SHOW TABLES LIKE 'leave_applications'");
        if ($chk_la && $chk_la->num_rows > 0) {
            $stmt_la = $mysqli->prepare("SELECT employee_username, request_type, from_date, to_date
                FROM leave_applications
                WHERE status = 'Approved' AND from_date <= ? AND to_date >= ?");
            if ($stmt_la) {
                $stmt_la->bind_param("ss", $to, $from);
                $stmt_la->execute();
                $res_la = $stmt_la->get_result();
                while ($lrow = $res_la->fetch_assoc()) {
                    $u = trim((string)$lrow['employee_username']);
                    if ($u === '') continue;
                    $ld = new DateTime(max($from, $lrow['from_date']));
                    $le = new DateTime(min($to, $lrow['to_date']));
                    while ($ld <= $le) {
                        if ((int)$ld->format('N') !== 7) {
                            $daily_leaves[$u][$ld->format('Y-m-d')] = 'L';
                        }
                        $ld->modify('+1 day');
                    }
                }
                $stmt_la->close();
            }
        }

        // 2. Manual daily leaves from production_daily_leaves (overrides approved leaves)
        $chk_dl = @$mysqli->query("SHOW TABLES LIKE 'production_daily_leaves'");
        if ($chk_dl && $chk_dl->num_rows > 0) {
            $stmt_dl = $mysqli->prepare("SELECT employee_username, leave_date, leave_code
                FROM production_daily_leaves
                WHERE leave_date BETWEEN ? AND ?");
            if ($stmt_dl) {
                $stmt_dl->bind_param("ss", $from, $to);
                $stmt_dl->execute();
                $res_dl = $stmt_dl->get_result();
                while ($dl_row = $res_dl->fetch_assoc()) {
                    $u = trim((string)$dl_row['employee_username']);
                    $d = trim((string)$dl_row['leave_date']);
                    if ($u === '' || $d === '') continue;
                    $daily_leaves[$u][$d] = strtoupper(trim((string)$dl_row['leave_code']));
                }
                $stmt_dl->close();
            }
        }

        // 3. Sum leave days per employee
        $leave_map = [];
        foreach ($daily_leaves as $u => $dates) {
            $sum = 0.0;
            foreach ($dates as $code) {
                $c = strtoupper(trim((string)$code));
                if ($c === '' || $c === 'H') continue;
                if (strpos($c, '1/2-') === 0) {
                    $sum += 0.5;
                } else {
                    $sum += 1.0;
                }
            }
            $leave_map[$u] = (fmod($sum, 1.0) == 0.0) ? (int)$sum : $sum;
        }
        return $leave_map;
    }
}
