<?php
/**
 * Shared Per-Member Status Helper for PAG / UQ PAG Process (`pag_member_statuses`).
 * Stores per-member status/start/end while keeping aggregate columns on `pag` in sync.
 */

if (!function_exists('ensurePagMemberStatusesTable')) {
    function ensurePagMemberStatusesTable($mysqli) {
        static $ensured = false;
        if ($ensured) return;
        $ensured = true;
        $mysqli->query("CREATE TABLE IF NOT EXISTS pag_member_statuses (
            pag_id INT NOT NULL,
            stage VARCHAR(30) NOT NULL,
            member_username VARCHAR(100) NOT NULL,
            status VARCHAR(50) NOT NULL DEFAULT 'Need to Assign',
            start_time TIME NULL DEFAULT NULL,
            end_time TIME NULL DEFAULT NULL,
            PRIMARY KEY (pag_id, stage, member_username)
        )");
        $chk = @$mysqli->query("SHOW TABLES LIKE 'uq_stage_pauses'");
        if ($chk && $chk->num_rows > 0) {
            $col = @$mysqli->query("SHOW COLUMNS FROM uq_stage_pauses LIKE 'stage'");
            if ($col && ($r = $col->fetch_assoc())) {
                if (stripos((string)$r['Type'], 'varchar(30)') !== false) {
                    @$mysqli->query("ALTER TABLE uq_stage_pauses MODIFY COLUMN stage VARCHAR(120) NOT NULL");
                }
            }
        }
    }
}

if (!function_exists('pagParseMemberList')) {
    function pagParseMemberList($raw) {
        $raw = trim((string)$raw);
        if ($raw === '') return [];
        $parts = array_map('trim', explode(',', $raw));
        $out = [];
        $seen = [];
        foreach ($parts as $p) {
            if ($p === '') continue;
            $k = strtolower($p);
            if (!isset($seen[$k])) {
                $seen[$k] = true;
                $out[] = $p;
            }
        }
        return $out;
    }
}

if (!function_exists('pagLoadMemberStatusesMap')) {
    function pagLoadMemberStatusesMap($mysqli) {
        ensurePagMemberStatusesTable($mysqli);
        $map = [];
        $res = @$mysqli->query("SELECT pag_id, stage, member_username, status, start_time, end_time FROM pag_member_statuses");
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $map[(int)$r['pag_id']][$r['stage']][strtolower(trim($r['member_username']))] = $r;
            }
        }
        return $map;
    }
}

if (!function_exists('pagNormalizeMemberUiStatus')) {
    function pagNormalizeMemberUiStatus($st) {
        $st = trim((string)$st);
        if (in_array($st, ['Completed', 'W-Complete', 'ID_Complete', 'FQA Completed', 'FQA completed'], true)) {
            return 'Completed';
        }
        if (in_array($st, ['In Progress', 'W-In process', 'FQA in progress', 'FQA In Progress', 'FQA In Process'], true)) {
            return 'In Progress';
        }
        return 'Need to Assign';
    }
}

if (!function_exists('pagGetMemberStageStatus')) {
    function pagGetMemberStageStatus($memberMap, $pagId, $stage, $username, $fallbackStatus = 'Need to Assign') {
        $pagId = (int)$pagId;
        $k = strtolower(trim((string)$username));
        if (isset($memberMap[$pagId][$stage][$k])) {
            return pagNormalizeMemberUiStatus($memberMap[$pagId][$stage][$k]['status']);
        }
        if (!empty($memberMap[$pagId][$stage])) {
            return 'Need to Assign';
        }
        return pagNormalizeMemberUiStatus($fallbackStatus ?: 'Need to Assign');
    }
}

if (!function_exists('pagSyncMembersOnAssign')) {
    function pagSyncMembersOnAssign($mysqli, $pagId, $stage, $assignedRaw, $existingStageStatus = 'Need to Assign') {
        ensurePagMemberStatusesTable($mysqli);
        $pagId = (int)$pagId;
        $members = pagParseMemberList($assignedRaw);

        $existing = [];
        $stmt = $mysqli->prepare("SELECT member_username, status FROM pag_member_statuses WHERE pag_id = ? AND stage = ?");
        $stmt->bind_param("is", $pagId, $stage);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $existing[strtolower(trim($r['member_username']))] = $r['status'];
        }
        $stmt->close();

        $hadRows = !empty($existing);
        $keepKeys = [];
        $normExisting = pagNormalizeMemberUiStatus($existingStageStatus);
        foreach ($members as $m) {
            $k = strtolower($m);
            $keepKeys[$k] = true;
            if (!isset($existing[$k])) {
                $initSt = (!$hadRows && count($members) === 1 && in_array($normExisting, ['In Progress', 'Completed'], true))
                    ? $normExisting
                    : 'Need to Assign';
                $ins = $mysqli->prepare("INSERT IGNORE INTO pag_member_statuses (pag_id, stage, member_username, status) VALUES (?, ?, ?, ?)");
                $ins->bind_param("isss", $pagId, $stage, $m, $initSt);
                $ins->execute();
                $ins->close();
            }
        }

        foreach ($existing as $k => $st) {
            if (!isset($keepKeys[$k])) {
                $del = $mysqli->prepare("DELETE FROM pag_member_statuses WHERE pag_id = ? AND stage = ? AND LOWER(member_username) = ?");
                $del->bind_param("iss", $pagId, $stage, $k);
                $del->execute();
                $del->close();

                $pStage = $stage . ':' . $k;
                $delP = $mysqli->prepare("DELETE FROM uq_stage_pauses WHERE module = 'pag' AND record_id = ? AND LOWER(stage) = ?");
                if ($delP) {
                    $pLower = strtolower($pStage);
                    $delP->bind_param("is", $pagId, $pLower);
                    $delP->execute();
                    $delP->close();
                }
            }
        }

        return pagRecalcAggregateStageStatus($mysqli, $pagId, $stage);
    }
}

if (!function_exists('pagSetMemberStatus')) {
    function pagSetMemberStatus($mysqli, $pagId, $stage, $memberUsername, $newStatus) {
        ensurePagMemberStatusesTable($mysqli);
        $pagId = (int)$pagId;
        $memberUsername = trim((string)$memberUsername);
        $normStatus = pagNormalizeMemberUiStatus($newStatus);

        $stageCols = [
            'word' => 'assigned_to_img',
        ];
        if (isset($stageCols[$stage])) {
            $colM = $stageCols[$stage];
            $mRes = $mysqli->query("SELECT `$colM` AS mem FROM pag WHERE id = $pagId");
            $mRow = $mRes ? $mRes->fetch_assoc() : null;
            foreach (pagParseMemberList($mRow['mem'] ?? '') as $sib) {
                if (strcasecmp($sib, $memberUsername) !== 0) {
                    $insSib = $mysqli->prepare("INSERT IGNORE INTO pag_member_statuses (pag_id, stage, member_username, status) VALUES (?, ?, ?, 'Need to Assign')");
                    $insSib->bind_param("iss", $pagId, $stage, $sib);
                    $insSib->execute();
                    $insSib->close();
                }
            }
        }

        if ($normStatus === 'Completed') {
            $stmt = $mysqli->prepare("INSERT INTO pag_member_statuses (pag_id, stage, member_username, status, start_time, end_time)
                VALUES (?, ?, ?, 'Completed', CURTIME(), CURTIME())
                ON DUPLICATE KEY UPDATE status = 'Completed', start_time = COALESCE(NULLIF(start_time, '00:00:00'), CURTIME()), end_time = CURTIME()");
            $stmt->bind_param("iss", $pagId, $stage, $memberUsername);
        } elseif ($normStatus === 'In Progress') {
            $stmt = $mysqli->prepare("INSERT INTO pag_member_statuses (pag_id, stage, member_username, status, start_time, end_time)
                VALUES (?, ?, ?, 'In Progress', CURTIME(), NULL)
                ON DUPLICATE KEY UPDATE status = 'In Progress', start_time = COALESCE(NULLIF(start_time, '00:00:00'), CURTIME()), end_time = NULL");
            $stmt->bind_param("iss", $pagId, $stage, $memberUsername);
        } else {
            $stmt = $mysqli->prepare("INSERT INTO pag_member_statuses (pag_id, stage, member_username, status, start_time, end_time)
                VALUES (?, ?, ?, 'Need to Assign', NULL, NULL)
                ON DUPLICATE KEY UPDATE status = 'Need to Assign', start_time = NULL, end_time = NULL");
            $stmt->bind_param("iss", $pagId, $stage, $memberUsername);
        }
        $ok = $stmt->execute();
        $stmt->close();

        $agg = pagRecalcAggregateStageStatus($mysqli, $pagId, $stage);
        return ['success' => $ok, 'aggregate_status' => $agg];
    }
}

if (!function_exists('pagRecalcAggregateStageStatus')) {
    function pagRecalcAggregateStageStatus($mysqli, $pagId, $stage) {
        $pagId = (int)$pagId;
        $stageCols = [
            'word' => [
                'member' => 'assigned_to_img',
                'status' => 'word_status',
                'start'  => 'img_start_time',
                'end'    => 'img_end_time',
                'ip_val' => 'W-In process',
                'dn_val' => 'W-Complete',
            ],
        ];
        if (!isset($stageCols[$stage])) return 'Need to Assign';
        $cols = $stageCols[$stage];

        $res = $mysqli->query("SELECT `{$cols['member']}` AS mem FROM pag WHERE id = $pagId");
        $row = $res ? $res->fetch_assoc() : null;
        $members = pagParseMemberList($row['mem'] ?? '');

        if (empty($members)) {
            $mysqli->query("UPDATE pag SET `{$cols['status']}` = 'Need to Assign', `{$cols['start']}` = NULL, `{$cols['end']}` = NULL, last_updated = NOW() WHERE id = $pagId");
            return 'Need to Assign';
        }

        $stMap = [];
        $sRes = $mysqli->query("SELECT member_username, status, start_time, end_time FROM pag_member_statuses WHERE pag_id = $pagId AND stage = '" . $mysqli->real_escape_string($stage) . "'");
        if ($sRes) {
            while ($sr = $sRes->fetch_assoc()) {
                $stMap[strtolower(trim($sr['member_username']))] = $sr;
            }
        }

        $allCompleted = true;
        $anyActive = false;
        $minStart = null;
        $maxEnd = null;
        foreach ($members as $m) {
            $k = strtolower($m);
            $st = isset($stMap[$k]) ? pagNormalizeMemberUiStatus($stMap[$k]['status']) : 'Need to Assign';
            if ($st !== 'Completed') {
                $allCompleted = false;
            }
            if ($st === 'In Progress' || $st === 'Completed') {
                $anyActive = true;
            }
            $sTime = $stMap[$k]['start_time'] ?? null;
            $eTime = $stMap[$k]['end_time'] ?? null;
            if (!empty($sTime) && $sTime !== '00:00:00') {
                if ($minStart === null || $sTime < $minStart) $minStart = $sTime;
            }
            if (!empty($eTime) && $eTime !== '00:00:00') {
                if ($maxEnd === null || $eTime > $maxEnd) $maxEnd = $eTime;
            }
        }

        if ($allCompleted) {
            $agg = $cols['dn_val'];
            $sSql = $minStart ? "'" . $mysqli->real_escape_string($minStart) . "'" : "COALESCE(NULLIF(`{$cols['start']}`, '00:00:00'), CURTIME())";
            $eSql = $maxEnd ? "'" . $mysqli->real_escape_string($maxEnd) . "'" : "CURTIME()";
            $mysqli->query("UPDATE pag SET `{$cols['status']}` = '" . $mysqli->real_escape_string($agg) . "', `{$cols['start']}` = $sSql, `{$cols['end']}` = $eSql, status = 'In Progress', last_updated = NOW() WHERE id = $pagId");
        } elseif ($anyActive) {
            $agg = $cols['ip_val'];
            $sSql = $minStart ? "'" . $mysqli->real_escape_string($minStart) . "'" : "COALESCE(NULLIF(`{$cols['start']}`, '00:00:00'), CURTIME())";
            $mysqli->query("UPDATE pag SET `{$cols['status']}` = '" . $mysqli->real_escape_string($agg) . "', `{$cols['start']}` = $sSql, `{$cols['end']}` = NULL, status = 'In Progress', last_updated = NOW() WHERE id = $pagId");
        } else {
            $agg = 'Need to Assign';
            $mysqli->query("UPDATE pag SET `{$cols['status']}` = 'Need to Assign', `{$cols['start']}` = NULL, `{$cols['end']}` = NULL, last_updated = NOW() WHERE id = $pagId");
        }
        return $agg;
    }
}
