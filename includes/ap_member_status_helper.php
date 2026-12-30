<?php
/**
 * Shared Per-Member Status Helper for AP Assign & AP Report (Executive, SubTL, Team_Lead).
 * Stores per-member status/start/end in `ap_member_statuses` while keeping aggregate columns on `ap_assign` in sync.
 */

if (!function_exists('ensureApMemberStatusesTable')) {
    function ensureApMemberStatusesTable($mysqli) {
        static $ensured = false;
        if ($ensured) return;
        $ensured = true;
        $mysqli->query("CREATE TABLE IF NOT EXISTS ap_member_statuses (
            ap_id INT NOT NULL,
            stage VARCHAR(30) NOT NULL,
            member_username VARCHAR(100) NOT NULL,
            status VARCHAR(50) NOT NULL DEFAULT 'Need to Assign',
            start_time TIME NULL DEFAULT NULL,
            end_time TIME NULL DEFAULT NULL,
            PRIMARY KEY (ap_id, stage, member_username)
        )");
        // Ensure uq_stage_pauses.stage can hold "stage:username" keys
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

if (!function_exists('apParseMemberList')) {
    function apParseMemberList($raw) {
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

if (!function_exists('apLoadMemberStatusesMap')) {
    function apLoadMemberStatusesMap($mysqli) {
        ensureApMemberStatusesTable($mysqli);
        $map = [];
        $res = @$mysqli->query("SELECT ap_id, stage, member_username, status, start_time, end_time FROM ap_member_statuses");
        if ($res) {
            while ($r = $res->fetch_assoc()) {
                $map[(int)$r['ap_id']][$r['stage']][strtolower(trim($r['member_username']))] = $r;
            }
        }
        return $map;
    }
}

if (!function_exists('apGetMemberStageStatus')) {
    function apGetMemberStageStatus($memberMap, $apId, $stage, $username, $fallbackStatus = 'Need to Assign') {
        $apId = (int)$apId;
        $k = strtolower(trim((string)$username));
        if (isset($memberMap[$apId][$stage][$k])) {
            return $memberMap[$apId][$stage][$k]['status'];
        }
        // If per-member tracking has started for this stage, any untracked sibling is Need to Assign
        if (!empty($memberMap[$apId][$stage])) {
            return 'Need to Assign';
        }
        return $fallbackStatus ?: 'Need to Assign';
    }
}

if (!function_exists('apSyncMembersOnAssign')) {
    function apSyncMembersOnAssign($mysqli, $apId, $stage, $assignedRaw, $existingStageStatus = 'Need to Assign') {
        ensureApMemberStatusesTable($mysqli);
        $apId = (int)$apId;
        $members = apParseMemberList($assignedRaw);

        // Fetch existing rows for this ap_id + stage
        $existing = [];
        $stmt = $mysqli->prepare("SELECT member_username, status FROM ap_member_statuses WHERE ap_id = ? AND stage = ?");
        $stmt->bind_param("is", $apId, $stage);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $existing[strtolower(trim($r['member_username']))] = $r['status'];
        }
        $stmt->close();

        $hadRows = !empty($existing);
        $keepKeys = [];
        foreach ($members as $m) {
            $k = strtolower($m);
            $keepKeys[$k] = true;
            if (!isset($existing[$k])) {
                // If migrating a single legacy assigned member, preserve existing stage status; otherwise Need to Assign
                $initSt = (!$hadRows && count($members) === 1 && in_array($existingStageStatus, ['In Progress', 'Completed'], true))
                    ? $existingStageStatus
                    : 'Need to Assign';
                $ins = $mysqli->prepare("INSERT IGNORE INTO ap_member_statuses (ap_id, stage, member_username, status) VALUES (?, ?, ?, ?)");
                $ins->bind_param("isss", $apId, $stage, $m, $initSt);
                $ins->execute();
                $ins->close();
            }
        }

        // Delete removed members
        foreach ($existing as $k => $st) {
            if (!isset($keepKeys[$k])) {
                $del = $mysqli->prepare("DELETE FROM ap_member_statuses WHERE ap_id = ? AND stage = ? AND LOWER(member_username) = ?");
                $del->bind_param("iss", $apId, $stage, $k);
                $del->execute();
                $del->close();
                // Clean up per-member pause row if any
                $pStage = $stage . ':' . $k;
                $delP = $mysqli->prepare("DELETE FROM uq_stage_pauses WHERE module = 'ap' AND record_id = ? AND LOWER(stage) = ?");
                if ($delP) {
                    $pLower = strtolower($pStage);
                    $delP->bind_param("is", $apId, $pLower);
                    $delP->execute();
                    $delP->close();
                }
            }
        }

        return apRecalcAggregateStageStatus($mysqli, $apId, $stage);
    }
}

if (!function_exists('apSetMemberStatus')) {
    function apSetMemberStatus($mysqli, $apId, $stage, $memberUsername, $newStatus) {
        ensureApMemberStatusesTable($mysqli);
        $apId = (int)$apId;
        $memberUsername = trim((string)$memberUsername);

        // Ensure all currently assigned sibling members exist in ap_member_statuses as 'Need to Assign'
        $stageCols = [
            'img_member'    => 'img_member',
            'img_member_2'  => 'img_member_2',
            'logo_member'   => 'logo_member',
            'cover_member'  => 'cover_member',
            'supplements'   => 'supplements_member',
            'supplements_2' => 'supplements_member_2',
            'fm'            => 'fm_member',
            'tbl'           => 'tbl_member',
            'ref'           => 'ref_member',
            'process'       => 'process_member',
        ];
        if (isset($stageCols[$stage])) {
            $colM = $stageCols[$stage];
            $mRes = $mysqli->query("SELECT `$colM` AS mem FROM ap_assign WHERE id = $apId");
            $mRow = $mRes ? $mRes->fetch_assoc() : null;
            foreach (apParseMemberList($mRow['mem'] ?? '') as $sib) {
                if (strcasecmp($sib, $memberUsername) !== 0) {
                    $insSib = $mysqli->prepare("INSERT IGNORE INTO ap_member_statuses (ap_id, stage, member_username, status) VALUES (?, ?, ?, 'Need to Assign')");
                    $insSib->bind_param("iss", $apId, $stage, $sib);
                    $insSib->execute();
                    $insSib->close();
                }
            }
        }

        if ($newStatus === 'Completed') {
            $stmt = $mysqli->prepare("INSERT INTO ap_member_statuses (ap_id, stage, member_username, status, start_time, end_time)
                VALUES (?, ?, ?, 'Completed', CURTIME(), CURTIME())
                ON DUPLICATE KEY UPDATE status = 'Completed', start_time = COALESCE(NULLIF(start_time, '00:00:00'), CURTIME()), end_time = CURTIME()");
            $stmt->bind_param("iss", $apId, $stage, $memberUsername);
        } elseif ($newStatus === 'In Progress') {
            $stmt = $mysqli->prepare("INSERT INTO ap_member_statuses (ap_id, stage, member_username, status, start_time, end_time)
                VALUES (?, ?, ?, 'In Progress', CURTIME(), NULL)
                ON DUPLICATE KEY UPDATE status = 'In Progress', start_time = COALESCE(NULLIF(start_time, '00:00:00'), CURTIME()), end_time = NULL");
            $stmt->bind_param("iss", $apId, $stage, $memberUsername);
        } else {
            $stmt = $mysqli->prepare("INSERT INTO ap_member_statuses (ap_id, stage, member_username, status, start_time, end_time)
                VALUES (?, ?, ?, ?, NULL, NULL)
                ON DUPLICATE KEY UPDATE status = ?, start_time = NULL, end_time = NULL");
            $stmt->bind_param("issss", $apId, $stage, $memberUsername, $newStatus, $newStatus);
        }
        $ok = $stmt->execute();
        $stmt->close();

        $agg = apRecalcAggregateStageStatus($mysqli, $apId, $stage);
        return ['success' => $ok, 'aggregate_status' => $agg];
    }
}

if (!function_exists('apRecalcAggregateStageStatus')) {
    function apRecalcAggregateStageStatus($mysqli, $apId, $stage) {
        $apId = (int)$apId;
        $stageCols = [
            'img_member'    => ['member' => 'img_member',           'status' => 'img_member_status',    'start' => 'img_member_start_time',    'end' => 'img_member_end_time'],
            'img_member_2'  => ['member' => 'img_member_2',         'status' => 'img_member_status_2',  'start' => 'img_member_start_time_2',  'end' => 'img_member_end_time_2'],
            'logo_member'   => ['member' => 'logo_member',          'status' => 'logo_member_status',   'start' => 'logo_member_start_time',   'end' => 'logo_member_end_time'],
            'cover_member'  => ['member' => 'cover_member',         'status' => 'cover_member_status',  'start' => 'cover_member_start_time',  'end' => 'cover_member_end_time'],
            'supplements'   => ['member' => 'supplements_member',   'status' => 'supplements_status',   'start' => 'supplements_start_time',   'end' => 'supplements_end_time'],
            'supplements_2' => ['member' => 'supplements_member_2', 'status' => 'supplements_status_2', 'start' => 'supplements_start_time_2', 'end' => 'supplements_end_time_2'],
            'fm'            => ['member' => 'fm_member',            'status' => 'fm_status',            'start' => 'fm_start_time',            'end' => 'fm_end_time'],
            'tbl'           => ['member' => 'tbl_member',           'status' => 'tbl_status',           'start' => 'tbl_start_time',           'end' => 'tbl_end_time'],
            'ref'           => ['member' => 'ref_member',           'status' => 'ref_status',           'start' => 'ref_start_time',           'end' => 'ref_end_time'],
            'process'       => ['member' => 'process_member',       'status' => 'process_status',       'start' => 'process_start_time',       'end' => 'process_end_time'],
        ];
        if (!isset($stageCols[$stage])) return 'Need to Assign';
        $cols = $stageCols[$stage];

        $rowRes = $mysqli->query("SELECT `{$cols['member']}` AS mem FROM ap_assign WHERE id = $apId");
        $row = $rowRes ? $rowRes->fetch_assoc() : null;
        $members = apParseMemberList($row['mem'] ?? '');

        if (empty($members)) {
            $mysqli->query("UPDATE ap_assign SET `{$cols['status']}` = 'Need to Assign', `{$cols['start']}` = NULL, `{$cols['end']}` = NULL, last_updated = NOW() WHERE id = $apId");
            return 'Need to Assign';
        }

        $stMap = [];
        $stmt = $mysqli->prepare("SELECT member_username, status FROM ap_member_statuses WHERE ap_id = ? AND stage = ?");
        $stmt->bind_param("is", $apId, $stage);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($r = $res->fetch_assoc()) {
            $stMap[strtolower(trim($r['member_username']))] = $r['status'];
        }
        $stmt->close();

        $allDone = true;
        $anyActive = false;
        foreach ($members as $m) {
            $st = $stMap[strtolower($m)] ?? 'Need to Assign';
            if ($st !== 'Completed') $allDone = false;
            if ($st === 'In Progress' || $st === 'Completed') $anyActive = true;
        }

        if ($allDone) {
            $agg = 'Completed';
            $mysqli->query("UPDATE ap_assign SET `{$cols['status']}` = 'Completed', `{$cols['start']}` = COALESCE(NULLIF(`{$cols['start']}`, '00:00:00'), CURTIME()), `{$cols['end']}` = CURTIME(), start_time = COALESCE(NULLIF(start_time, '00:00:00'), CURTIME()), end_time = COALESCE(NULLIF(end_time, '00:00:00'), CURTIME()), last_updated = NOW() WHERE id = $apId");
            apSyncAggregateTotalHrs($mysqli, $apId);
        } elseif ($anyActive) {
            $agg = 'In Progress';
            $mysqli->query("UPDATE ap_assign SET `{$cols['status']}` = 'In Progress', `{$cols['start']}` = COALESCE(NULLIF(`{$cols['start']}`, '00:00:00'), CURTIME()), `{$cols['end']}` = NULL, start_time = COALESCE(NULLIF(start_time, '00:00:00'), CURTIME()), last_updated = NOW() WHERE id = $apId");
        } else {
            $agg = 'Need to Assign';
            $mysqli->query("UPDATE ap_assign SET `{$cols['status']}` = 'Need to Assign', `{$cols['start']}` = NULL, `{$cols['end']}` = NULL, last_updated = NOW() WHERE id = $apId");
        }
        return $agg;
    }
}

if (!function_exists('apSyncAggregateTotalHrs')) {
    function apSyncAggregateTotalHrs($mysqli, $apId) {
        $apId = (int)$apId;
        $res = $mysqli->query("SELECT start_time, end_time FROM ap_assign WHERE id = $apId");
        $r = $res ? $res->fetch_assoc() : null;
        $st = trim((string)($r['start_time'] ?? ''));
        $et = trim((string)($r['end_time'] ?? ''));
        if ($st !== '' && $st !== '00:00:00' && $et !== '' && $et !== '00:00:00') {
            $t1 = strtotime("1970-01-01 $st");
            $t2 = strtotime("1970-01-01 $et");
            if ($t1 !== false && $t2 !== false) {
                if ($t2 < $t1) $t2 += 86400;
                $diff = $t2 - $t1;
                $hrs = floor($diff / 3600);
                $mins = floor(($diff % 3600) / 60);
                $tot = sprintf("%02d:%02d", $hrs, $mins);
                $stmt = $mysqli->prepare("UPDATE ap_assign SET total_hrs = ? WHERE id = ?");
                $stmt->bind_param("si", $tot, $apId);
                $stmt->execute();
                $stmt->close();
                return $tot;
            }
        }
        return '';
    }
}
