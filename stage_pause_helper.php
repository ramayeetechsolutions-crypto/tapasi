<?php
/**
 * Shared Stage Pause/Resume & Total Working Hrs Helper
 * Used across CE, LE, TS (PAG), and QC Assign & Report pages (TL, SubTL, Executive).
 *
 * - module = 'ce' uses legacy table `ce_stage_pauses(ce_id, stage, ...)`
 * - other modules ('le', 'pag', 'qc', 'qc_crx') use `uq_stage_pauses(module, record_id, stage, ...)`
 */

if (!function_exists('ensureStagePausesTable')) {
    function ensureStagePausesTable($mysqli, $module = '') {
        if ($module === 'ce') {
            $mysqli->query("CREATE TABLE IF NOT EXISTS ce_stage_pauses (
                ce_id INT NOT NULL,
                stage VARCHAR(20) NOT NULL,
                is_paused TINYINT(1) NOT NULL DEFAULT 0,
                paused_at DATETIME NULL DEFAULT NULL,
                total_paused_seconds INT NOT NULL DEFAULT 0,
                started_at DATETIME NULL DEFAULT NULL,
                ended_at DATETIME NULL DEFAULT NULL,
                PRIMARY KEY (ce_id, stage)
            )");
        } else {
            $mysqli->query("CREATE TABLE IF NOT EXISTS uq_stage_pauses (
                module VARCHAR(20) NOT NULL,
                record_id INT NOT NULL,
                stage VARCHAR(30) NOT NULL,
                is_paused TINYINT(1) NOT NULL DEFAULT 0,
                paused_at DATETIME NULL DEFAULT NULL,
                total_paused_seconds INT NOT NULL DEFAULT 0,
                started_at DATETIME NULL DEFAULT NULL,
                ended_at DATETIME NULL DEFAULT NULL,
                PRIMARY KEY (module, record_id, stage)
            )");
        }
    }
}

if (!function_exists('handleStagePauseAjax')) {
    function handleStagePauseAjax($mysqli, $module, $record_id, $stage, $allowed_stages) {
        ensureStagePausesTable($mysqli, $module);
        if ($record_id <= 0 || !in_array($stage, $allowed_stages, true)) {
            return ['success' => false, 'message' => 'Invalid stage or record ID.'];
        }

        if ($module === 'ce') {
            $chk = $mysqli->prepare("SELECT is_paused FROM ce_stage_pauses WHERE ce_id = ? AND stage = ?");
            $chk->bind_param("is", $record_id, $stage);
        } else {
            $chk = $mysqli->prepare("SELECT is_paused FROM uq_stage_pauses WHERE module = ? AND record_id = ? AND stage = ?");
            $chk->bind_param("sis", $module, $record_id, $stage);
        }
        $chk->execute();
        $p_row = $chk->get_result()->fetch_assoc();
        $chk->close();

        if ($p_row && (int)$p_row['is_paused'] === 1) {
            if ($module === 'ce') {
                $upd = $mysqli->prepare("UPDATE ce_stage_pauses
                    SET total_paused_seconds = total_paused_seconds + GREATEST(0, COALESCE(TIMESTAMPDIFF(SECOND, paused_at, NOW()), 0)),
                        is_paused = 0,
                        paused_at = NULL
                    WHERE ce_id = ? AND stage = ?");
                $upd->bind_param("is", $record_id, $stage);
            } else {
                $upd = $mysqli->prepare("UPDATE uq_stage_pauses
                    SET total_paused_seconds = total_paused_seconds + GREATEST(0, COALESCE(TIMESTAMPDIFF(SECOND, paused_at, NOW()), 0)),
                        is_paused = 0,
                        paused_at = NULL
                    WHERE module = ? AND record_id = ? AND stage = ?");
                $upd->bind_param("sis", $module, $record_id, $stage);
            }
            $ok = $upd->execute();
            $upd->close();
            return ['success' => $ok, 'is_paused' => 0];
        } else {
            if ($module === 'ce') {
                $ins = $mysqli->prepare("INSERT INTO ce_stage_pauses (ce_id, stage, is_paused, paused_at, total_paused_seconds, started_at)
                    VALUES (?, ?, 1, NOW(), 0, NOW())
                    ON DUPLICATE KEY UPDATE is_paused = 1, paused_at = NOW(), started_at = COALESCE(started_at, NOW())");
                $ins->bind_param("is", $record_id, $stage);
            } else {
                $ins = $mysqli->prepare("INSERT INTO uq_stage_pauses (module, record_id, stage, is_paused, paused_at, total_paused_seconds, started_at)
                    VALUES (?, ?, ?, 1, NOW(), 0, NOW())
                    ON DUPLICATE KEY UPDATE is_paused = 1, paused_at = NOW(), started_at = COALESCE(started_at, NOW())");
                $ins->bind_param("sis", $module, $record_id, $stage);
            }
            $ok = $ins->execute();
            $ins->close();
            return ['success' => $ok, 'is_paused' => 1];
        }
    }
}

if (!function_exists('isStagePaused')) {
    function isStagePaused($mysqli, $module, $record_id, $stage) {
        ensureStagePausesTable($mysqli, $module);
        if ($module === 'ce') {
            $chk = $mysqli->prepare("SELECT is_paused FROM ce_stage_pauses WHERE ce_id = ? AND stage = ?");
            $chk->bind_param("is", $record_id, $stage);
        } else {
            $chk = $mysqli->prepare("SELECT is_paused FROM uq_stage_pauses WHERE module = ? AND record_id = ? AND stage = ?");
            $chk->bind_param("sis", $module, $record_id, $stage);
        }
        $chk->execute();
        $r = $chk->get_result()->fetch_assoc();
        $chk->close();
        return ($r && (int)$r['is_paused'] === 1);
    }
}

if (!function_exists('syncStagePauseLifecycle')) {
    function syncStagePauseLifecycle($mysqli, $module, $record_id, $stage, $new_status) {
        ensureStagePausesTable($mysqli, $module);
        $record_id = (int)$record_id;
        if ($module === 'ce') {
            $st_esc = $mysqli->real_escape_string($stage);
            if ($new_status === 'In Progress') {
                $mysqli->query("INSERT INTO ce_stage_pauses (ce_id, stage, started_at, ended_at) VALUES ($record_id, '$st_esc', NOW(), NULL) ON DUPLICATE KEY UPDATE started_at = COALESCE(started_at, NOW()), ended_at = NULL");
            } elseif ($new_status === 'Completed') {
                $mysqli->query("INSERT INTO ce_stage_pauses (ce_id, stage, started_at, ended_at) VALUES ($record_id, '$st_esc', NOW(), NOW()) ON DUPLICATE KEY UPDATE started_at = COALESCE(started_at, NOW()), ended_at = NOW()");
            } else {
                $mysqli->query("DELETE FROM ce_stage_pauses WHERE ce_id = $record_id AND stage = '$st_esc'");
            }
        } else {
            $mod_esc = $mysqli->real_escape_string($module);
            $st_esc = $mysqli->real_escape_string($stage);
            if ($new_status === 'In Progress') {
                $mysqli->query("INSERT INTO uq_stage_pauses (module, record_id, stage, started_at, ended_at) VALUES ('$mod_esc', $record_id, '$st_esc', NOW(), NULL) ON DUPLICATE KEY UPDATE started_at = COALESCE(started_at, NOW()), ended_at = NULL");
            } elseif ($new_status === 'Completed') {
                $mysqli->query("INSERT INTO uq_stage_pauses (module, record_id, stage, started_at, ended_at) VALUES ('$mod_esc', $record_id, '$st_esc', NOW(), NOW()) ON DUPLICATE KEY UPDATE started_at = COALESCE(started_at, NOW()), ended_at = NOW()");
            } else {
                $mysqli->query("DELETE FROM uq_stage_pauses WHERE module = '$mod_esc' AND record_id = $record_id AND stage = '$st_esc'");
            }
        }
    }
}

if (!function_exists('loadStagePauseMap')) {
    function loadStagePauseMap($mysqli, $module) {
        $map = [];
        if ($module === 'ce') {
            $chk = @$mysqli->query("SHOW TABLES LIKE 'ce_stage_pauses'");
            if ($chk && $chk->num_rows > 0) {
                $res = $mysqli->query("SELECT ce_id, stage, is_paused FROM ce_stage_pauses WHERE is_paused = 1");
                if ($res) {
                    while ($r = $res->fetch_assoc()) {
                        $map[(int)$r['ce_id']][$r['stage']] = 1;
                    }
                }
            }
        } else {
            $chk = @$mysqli->query("SHOW TABLES LIKE 'uq_stage_pauses'");
            if ($chk && $chk->num_rows > 0) {
                $mod_esc = $mysqli->real_escape_string($module);
                $res = $mysqli->query("SELECT record_id, stage, is_paused FROM uq_stage_pauses WHERE module = '$mod_esc' AND is_paused = 1");
                if ($res) {
                    while ($r = $res->fetch_assoc()) {
                        $map[(int)$r['record_id']][$r['stage']] = 1;
                    }
                }
            }
        }
        return $map;
    }
}

if (!function_exists('loadStagePausesReport')) {
    function loadStagePausesReport($mysqli, $module) {
        $report = [];
        if ($module === 'ce') {
            $chk = @$mysqli->query("SHOW TABLES LIKE 'ce_stage_pauses'");
            if ($chk && $chk->num_rows > 0) {
                $res = $mysqli->query("SELECT ce_id, stage, is_paused, paused_at, total_paused_seconds, started_at, ended_at FROM ce_stage_pauses");
                if ($res) {
                    while ($r = $res->fetch_assoc()) {
                        $report[(int)$r['ce_id']][$r['stage']] = $r;
                    }
                }
            }
        } else {
            $chk = @$mysqli->query("SHOW TABLES LIKE 'uq_stage_pauses'");
            if ($chk && $chk->num_rows > 0) {
                $mod_esc = $mysqli->real_escape_string($module);
                $res = $mysqli->query("SELECT record_id, stage, is_paused, paused_at, total_paused_seconds, started_at, ended_at FROM uq_stage_pauses WHERE module = '$mod_esc'");
                if ($res) {
                    while ($r = $res->fetch_assoc()) {
                        $report[(int)$r['record_id']][$r['stage']] = $r;
                    }
                }
            }
        }
        return $report;
    }
}

if (!function_exists('renderTotalHrsCell')) {
    function renderTotalHrsCell($pauses_report, $record_id, $stage_defs) {
        $record_id = (int)$record_id;
        $total_work_secs = 0;
        $has_any_duration = false;
        $tip_parts = [];

        foreach ($stage_defs as $st_key => [$st_lbl, $st_start_t, $st_end_t]) {
            $p_info = $pauses_report[$record_id][$st_key] ?? null;
            $elapsed = 0;
            if ($p_info && !empty($p_info['started_at']) && !empty($p_info['ended_at'])) {
                $s_ts = strtotime($p_info['started_at']);
                $e_ts = strtotime($p_info['ended_at']);
                if ($s_ts && $e_ts && $e_ts >= $s_ts) {
                    $elapsed = $e_ts - $s_ts;
                    $has_any_duration = true;
                }
            } elseif (!empty($st_start_t) && !empty($st_end_t) && $st_start_t !== '00:00:00' && $st_end_t !== '00:00:00') {
                $s_ts = strtotime('2000-01-01 ' . $st_start_t);
                $e_ts = strtotime('2000-01-01 ' . $st_end_t);
                if ($s_ts && $e_ts) {
                    if ($e_ts < $s_ts) $e_ts += 86400;
                    $elapsed = $e_ts - $s_ts;
                    $has_any_duration = true;
                }
            }
            if ($elapsed > 0 || ($p_info && (int)($p_info['total_paused_seconds'] ?? 0) > 0)) {
                $p_secs = $p_info ? (int)($p_info['total_paused_seconds'] ?? 0) : 0;
                $work_secs = max(0, $elapsed - $p_secs);
                $total_work_secs += $work_secs;
                $tip_parts[] = $st_lbl . ': ' . sprintf('%d:%02d', intdiv($work_secs, 3600), intdiv($work_secs % 3600, 60)) . ($p_secs > 0 ? ' (Paused ' . sprintf('%d:%02d', intdiv($p_secs, 3600), intdiv($p_secs % 3600, 60)) . ')' : '');
            }
        }

        $total_hrs_display = $has_any_duration
            ? sprintf('%dh:%02d min', intdiv($total_work_secs, 3600), intdiv($total_work_secs % 3600, 60))
            : '—';

        $tip = htmlspecialchars(implode(' | ', $tip_parts), ENT_QUOTES, 'UTF-8');
        if ($has_any_duration) {
            return '<td title="' . $tip . '"><span class="badge bg-light text-dark border" style="font-size: 0.72rem; font-weight: 700;">' . htmlspecialchars($total_hrs_display, ENT_QUOTES, 'UTF-8') . '</span></td>';
        }
        return '<td title="' . $tip . '">—</td>';
    }
}
