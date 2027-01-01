<?php
require_once __DIR__ . '/wk_ts_layout.php';

$wk_ts_curr_user = trim((string)($_SESSION['username'] ?? ''));

$wk_ts_tms = [];
foreach ($wk_ts_employees as $emp) {
    $wk_ts_tms[] = [
        'employee_username' => $emp['username'],
        'employee_name'     => $emp['name'],
    ];
}

// ---------- Date Normalization Helper ----------
if (!function_exists('wk_ts_norm_date')) {
    function wk_ts_norm_date($val): string {
        $v = trim((string)$val);
        if ($v === '') return '';
        if (preg_match('/^\d{4}-\d{2}-\d{2}/', $v, $m)) {
            return $m[0];
        }
        if (preg_match('/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/', $v, $m)) {
            $a = (int)$m[1];
            $b = (int)$m[2];
            $y = (int)$m[3];
            // Support M/D/YYYY (e.g. 12/30/2026 from JOW CSV exports) when second part > 12
            if ($b > 12 && $a >= 1 && $a <= 12 && checkdate($a, $b, $y)) {
                return sprintf('%04d-%02d-%02d', $y, $a, $b);
            }
            if ($b >= 1 && $b <= 12 && checkdate($b, $a, $y)) {
                return sprintf('%04d-%02d-%02d', $y, $b, $a);
            }
        }
        $ts = strtotime($v);
        return $ts ? date('Y-m-d', $ts) : '';
    }
}

// ---------- POST Handlers (AJAX + Form Submit) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($mysqli) && $mysqli instanceof mysqli) {
    $action = trim((string)($_POST['action'] ?? ''));

    $sendJson = function (array $payload, int $status = 200) {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=UTF-8');
        }
        echo json_encode($payload);
        exit;
    };

    $redirectSelf = function (string $key, string $msg) {
        $self = basename($_SERVER['PHP_SELF'] ?? 'wk_ts_process.php');
        $url = $self . '?' . $key . '=' . rawurlencode($msg);
        if (!headers_sent()) {
            header('Location: ' . $url);
            exit;
        }
        echo '<script>window.location.href=' . json_encode($url) . ';</script>';
        exit;
    };

    if ($action === 'save_row') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) {
            $sendJson(['ok' => false, 'error' => 'Invalid row ID.'], 400);
        }

        $chk = $mysqli->prepare("SELECT * FROM `wk_ts_jobs` WHERE id = ? LIMIT 1");
        $existing = null;
        if ($chk) {
            $chk->bind_param('i', $id);
            $chk->execute();
            $res = $chk->get_result();
            $existing = $res ? $res->fetch_assoc() : null;
            $chk->close();
        }
        if (!$existing) {
            $sendJson(['ok' => false, 'error' => 'Job record not found.'], 404);
        }

        $wkLabel   = trim((string)($_POST['wk_label'] ?? $existing['wk_label']));
        $recDate   = wk_ts_norm_date($_POST['rec_date'] ?? $existing['rec_date']) ?: ($existing['rec_date'] ?: date('Y-m-d'));
        $revDate   = wk_ts_norm_date($_POST['rev_date'] ?? $existing['rev_date']);
        $articleId = trim((string)($_POST['article_id'] ?? $existing['article_id']));
        $journal   = trim((string)($_POST['journal'] ?? $existing['journal']));
        if ($journal === '' && $articleId !== '') {
            $journal = wk_ts_extract_journal_from_article($articleId);
        }
        $wkPe      = trim((string)($_POST['wk_pe'] ?? $existing['wk_pe']));
        $remarks   = trim((string)($_POST['remarks'] ?? $existing['remarks']));
        $notes     = trim((string)($_POST['notes'] ?? $existing['notes']));
        $inputPgs  = max(0, (int)($_POST['input_pages'] ?? $existing['input_pages']));
        $wordCnt   = max(0, (int)($_POST['word_cnt'] ?? $existing['word_cnt']));
        $imgCnt    = max(0, (int)($_POST['img_cnt'] ?? $existing['img_cnt']));
        $tblCnt    = max(0, (int)($_POST['tbl_cnt'] ?? $existing['tbl_cnt']));
        $idmlCnt   = max(0, (int)($_POST['idml_cnt'] ?? $existing['idml_cnt']));
        $pagCnt    = max(0, (int)($_POST['pag_cnt'] ?? $existing['pag_cnt']));
        $qcCnt     = max(0, (int)($_POST['qc_cnt'] ?? $existing['qc_cnt']));
        $crx1Cnt   = max(0, (int)($_POST['crx1_cnt'] ?? $existing['crx1_cnt']));
        $qcCrxCnt  = max(0, (int)($_POST['qc_crx_cnt'] ?? $existing['qc_crx_cnt']));
        $crx2Cnt   = max(0, (int)($_POST['crx2_cnt'] ?? $existing['crx2_cnt']));
        $status    = trim((string)($_POST['status'] ?? $existing['status']));
        $upBy      = trim((string)($_POST['uploaded_by'] ?? $existing['uploaded_by']));
        $upDt      = wk_ts_norm_date($_POST['uploaded_dt'] ?? $existing['uploaded_dt']);

        $notesFile = (string)($existing['notes_file'] ?? '');
        if (!empty($_FILES['notes_file']) && ($_FILES['notes_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $uploaded = wk_ts_handle_note_upload($_FILES['notes_file']);
            if ($uploaded !== '') {
                $notesFile = $uploaded;
            }
        }

        // Reconcile stage_data JSON with authoritative server timestamps & role checks
        $oldStageMap = !empty($existing['stage_data']) ? json_decode($existing['stage_data'], true) : [];
        if (!is_array($oldStageMap)) $oldStageMap = [];
        $inStageRaw = $_POST['stage_data'] ?? '';
        $inStageMap = ($inStageRaw !== '') ? json_decode((string)$inStageRaw, true) : $oldStageMap;
        if (!is_array($inStageMap)) $inStageMap = $oldStageMap;

        $now = time();
        $mergedStageMap = [];
        foreach ($wk_ts_all_stage_cols as $sc) {
            $sk = $sc['key'];
            $oldSt = is_array($oldStageMap[$sk] ?? null) ? $oldStageMap[$sk] : [];
            $inSt  = is_array($inStageMap[$sk] ?? null) ? $inStageMap[$sk] : $oldSt;

            $oldUser = trim((string)($oldSt['user'] ?? ''));
            $newUser = trim((string)($inSt['user'] ?? ''));

            // Executives cannot alter or reassign a stage already assigned to another member
            if (!$wk_ts_is_lead && $oldUser !== '' && strcasecmp($oldUser, $wk_ts_curr_user) !== 0) {
                $mergedStageMap[$sk] = $oldSt;
                continue;
            }

            if ($newUser === '') {
                $mergedStageMap[$sk] = [
                    'user' => '',
                    'name' => '',
                    'status' => 'Need to Assign',
                    'start_ts' => 0,
                    'end_ts' => 0,
                    'paused_sec' => 0,
                    'is_paused' => false,
                    'pause_start_ts' => 0,
                ];
                continue;
            }

            $empName = $wk_ts_emp_map[$newUser] ?? trim((string)($inSt['name'] ?? $newUser));
            $prevStatus = trim((string)($oldSt['status'] ?? 'Assigned'));
            $reqStatus  = trim((string)($inSt['status'] ?? 'Assigned'));
            if (!in_array($reqStatus, ['Assigned', 'In Progress', 'Completed', 'Need to Assign'], true)) {
                $reqStatus = 'Assigned';
            }
            if ($reqStatus === 'Need to Assign') {
                $reqStatus = 'Assigned';
            }

            $startTs      = (int)($oldSt['start_ts'] ?? 0);
            $endTs        = (int)($oldSt['end_ts'] ?? 0);
            $pausedSec    = (int)($oldSt['paused_sec'] ?? 0);
            $isPaused     = !empty($oldSt['is_paused']);
            $pauseStartTs = (int)($oldSt['pause_start_ts'] ?? 0);

            // Reset timer if stage was reassigned to a different user
            if ($oldUser !== '' && strcasecmp($oldUser, $newUser) !== 0) {
                $startTs = 0; $endTs = 0; $pausedSec = 0; $isPaused = false; $pauseStartTs = 0;
            }

            if (!empty($inSt['toggle_pause']) && $reqStatus === 'In Progress') {
                if ($isPaused) {
                    if ($pauseStartTs > 0) {
                        $pausedSec += max(0, $now - $pauseStartTs);
                    }
                    $isPaused = false;
                    $pauseStartTs = 0;
                } else {
                    $isPaused = true;
                    $pauseStartTs = $now;
                }
            }

            if ($reqStatus === 'In Progress') {
                if ($startTs <= 0) $startTs = $now;
                $endTs = 0;
            } elseif ($reqStatus === 'Completed') {
                if ($isPaused && $pauseStartTs > 0) {
                    $pausedSec += max(0, $now - $pauseStartTs);
                }
                $isPaused = false;
                $pauseStartTs = 0;
                if ($startTs <= 0) $startTs = $now;
                if ($endTs <= 0 || $prevStatus !== 'Completed') $endTs = $now;
            } else {
                $startTs = 0; $endTs = 0; $pausedSec = 0; $isPaused = false; $pauseStartTs = 0;
            }

            $mergedStageMap[$sk] = [
                'user'           => $newUser,
                'name'           => $empName,
                'status'         => $reqStatus,
                'start_ts'       => $startTs,
                'end_ts'         => $endTs,
                'paused_sec'     => $pausedSec,
                'is_paused'      => $isPaused,
                'pause_start_ts' => $pauseStartTs,
            ];
        }

        // Derive summary emp / stage_status / time_info from active stage (word_process priority, else latest active)
        $sumEmp = '';
        $sumStatus = 'Need to Assign';
        $sumTime = (string)($existing['time_info'] ?? '');
        foreach ($wk_ts_all_stage_cols as $sc) {
            $info = $mergedStageMap[$sc['key']] ?? null;
            if (!empty($info['user'])) {
                $sumEmp = $info['name'] ?: $info['user'];
                $sumStatus = $info['status'];
                if (!empty($info['start_ts'])) {
                    $stTxt = date('d/m/Y', (int)$info['start_ts']) . ' St: ' . date('h:i A', (int)$info['start_ts']);
                    if (!empty($info['end_ts'])) {
                        $stTxt .= ' En: ' . date('h:i A', (int)$info['end_ts']);
                    }
                    $sumTime = $stTxt;
                }
                if ($info['status'] === 'In Progress') {
                    break;
                }
            }
        }

        $stageJson = json_encode($mergedStageMap);
        $upd = $mysqli->prepare(
            "UPDATE `wk_ts_jobs` SET
                wk_label=?, rec_date=?, rev_date=?, journal=?, article_id=?, wk_pe=?,
                remarks=?, notes=?, notes_file=?, input_pages=?,
                word_cnt=?, img_cnt=?, tbl_cnt=?, idml_cnt=?, pag_cnt=?, qc_cnt=?, crx1_cnt=?, qc_crx_cnt=?, crx2_cnt=?,
                status=?, uploaded_by=?, uploaded_dt=?, emp=?, time_info=?, stage_status=?, stage_data=?
             WHERE id=?"
        );
        if (!$upd) {
            $sendJson(['ok' => false, 'error' => 'Prepare failed: ' . $mysqli->error], 500);
        }
        $upd->bind_param(
            'sssssssssiiiiiiiiiisssssssi',
            $wkLabel, $recDate, $revDate, $journal, $articleId, $wkPe,
            $remarks, $notes, $notesFile, $inputPgs,
            $wordCnt, $imgCnt, $tblCnt, $idmlCnt, $pagCnt, $qcCnt, $crx1Cnt, $qcCrxCnt, $crx2Cnt,
            $status, $upBy, $upDt, $sumEmp, $sumTime, $sumStatus, $stageJson,
            $id
        );
        $ok = $upd->execute();
        $err = $upd->error;
        $upd->close();

        if (!$ok) {
            $sendJson(['ok' => false, 'error' => 'Save failed: ' . $err], 500);
        }

        $tatDays = wk_ts_calc_tat_days(date('Y-m-d'), $recDate, $revDate);
        $endTatDays = ($upDt !== '') ? wk_ts_calc_tat_days($upDt, $recDate, $revDate) : '';

        $sendJson([
            'ok' => true,
            'id' => $id,
            'journal' => $journal,
            'tat_days' => $tatDays,
            'end_tat_days' => $endTatDays,
            'stage_data' => $mergedStageMap,
            'notes_file' => $notesFile,
        ]);
    }

    if ($action === 'move_to_queries') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) $sendJson(['ok' => false, 'error' => 'Invalid row ID.'], 400);
        $rem = trim((string)($_POST['remarks'] ?? 'Query'));
        if (strcasecmp($rem, 'Query') !== 0) {
            $sendJson(['ok' => false, 'error' => 'Remarks must be set to Query before moving to TS Queries.'], 400);
        }
        $stmt = $mysqli->prepare("UPDATE `wk_ts_jobs` SET remarks='Query', is_query=1, is_uploaded=0 WHERE id=?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $stmt->close();
        $sendJson(['ok' => true, 'message' => 'Moved to TS Queries.']);
    }

    if ($action === 'move_to_upload') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) $sendJson(['ok' => false, 'error' => 'Invalid row ID.'], 400);
        $upBy = trim((string)($_POST['uploaded_by'] ?? ''));
        $upDt = wk_ts_norm_date($_POST['uploaded_dt'] ?? '');
        if ($upBy === '' || $upDt === '') {
            $chk = $mysqli->prepare("SELECT uploaded_by, uploaded_dt FROM `wk_ts_jobs` WHERE id=? LIMIT 1");
            $chk->bind_param('i', $id);
            $chk->execute();
            $row = $chk->get_result()->fetch_assoc();
            $chk->close();
            if ($upBy === '') $upBy = trim((string)($row['uploaded_by'] ?? ''));
            if ($upDt === '') $upDt = trim((string)($row['uploaded_dt'] ?? ''));
        }
        if ($upBy === '' && $upDt === '') {
            $sendJson(['ok' => false, 'error' => 'Please select Uploaded By or Uploaded Date first.'], 400);
        }
        if ($upDt === '') {
            $upDt = date('Y-m-d');
        }
        if ($upBy === '') {
            $upBy = $wk_ts_curr_user;
        }
        $stmt = $mysqli->prepare("UPDATE `wk_ts_jobs` SET uploaded_by=?, uploaded_dt=?, is_uploaded=1, is_query=0 WHERE id=?");
        $stmt->bind_param('ssi', $upBy, $upDt, $id);
        $stmt->execute();
        $stmt->close();
        $sendJson(['ok' => true, 'message' => 'Moved to TS Upload.']);
    }

    if ($action === 'delete_job') {
        if (!$wk_ts_can_delete) {
            $sendJson(['ok' => false, 'error' => 'Only Team Lead can delete TS jobs.'], 403);
        }
        $id = (int)($_POST['id'] ?? 0);
        if ($id <= 0) $sendJson(['ok' => false, 'error' => 'Invalid row ID.'], 400);
        $stmt = $mysqli->prepare("DELETE FROM `wk_ts_jobs` WHERE id=?");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $stmt->close();
        $sendJson(['ok' => true, 'message' => 'Job deleted.']);
    }

    if ($action === 'add_job') {
        if (!$wk_ts_is_lead) {
            $redirectSelf('err', 'Only Team Lead or Sub-TL can add new jobs.');
        }
        $wkLabel   = trim((string)($_POST['wk_label'] ?? ''));
        if ($wkLabel === '') $wkLabel = 'W' . date('W');
        $recDate   = wk_ts_norm_date($_POST['rec_date'] ?? '') ?: date('Y-m-d');
        $revDate   = wk_ts_norm_date($_POST['rev_date'] ?? '');
        $articleId = trim((string)($_POST['article_id'] ?? ''));
        if ($articleId === '') {
            $redirectSelf('err', 'Article ID is required.');
        }
        $journal   = trim((string)($_POST['journal'] ?? ''));
        if ($journal === '') {
            $journal = wk_ts_extract_journal_from_article($articleId);
        }
        $wkPe      = trim((string)($_POST['wk_pe'] ?? ''));
        $inputPgs  = max(0, (int)($_POST['input_pages'] ?? 0));
        $remarks   = trim((string)($_POST['remarks'] ?? ''));
        $notes     = trim((string)($_POST['notes'] ?? ''));
        $dlEmp     = trim((string)($_POST['download_emp'] ?? ''));
        $notesFile = '';
        if (!empty($_FILES['notes_file']) && ($_FILES['notes_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $notesFile = wk_ts_handle_note_upload($_FILES['notes_file']);
        }

        $stageInit = [];
        foreach ($wk_ts_all_stage_cols as $sc) {
            $sk = $sc['key'];
            if ($sk === 'download' && $dlEmp !== '') {
                $stageInit[$sk] = [
                    'user' => $dlEmp,
                    'name' => $wk_ts_emp_map[$dlEmp] ?? $dlEmp,
                    'status' => 'Assigned',
                    'start_ts' => 0, 'end_ts' => 0, 'paused_sec' => 0, 'is_paused' => false, 'pause_start_ts' => 0,
                ];
            } else {
                $stageInit[$sk] = [
                    'user' => '', 'name' => '', 'status' => 'Need to Assign',
                    'start_ts' => 0, 'end_ts' => 0, 'paused_sec' => 0, 'is_paused' => false, 'pause_start_ts' => 0,
                ];
            }
        }
        $stageJson = json_encode($stageInit);
        $empSummary = ($dlEmp !== '') ? ($wk_ts_emp_map[$dlEmp] ?? $dlEmp) : '';
        $stSummary  = ($dlEmp !== '') ? 'Assigned' : 'Need to Assign';

        $ins = $mysqli->prepare(
            "INSERT INTO `wk_ts_jobs`
                (wk_label, rec_date, rev_date, journal, article_id, wk_pe, remarks, notes, notes_file, input_pages, emp, stage_status, stage_data, is_query, is_uploaded)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, 0)"
        );
        $ins->bind_param(
            'sssssssssisss',
            $wkLabel, $recDate, $revDate, $journal, $articleId, $wkPe,
            $remarks, $notes, $notesFile, $inputPgs, $empSummary, $stSummary, $stageJson
        );
        $ok = $ins->execute();
        $err = $ins->error;
        $ins->close();

        if ($ok) {
            $redirectSelf('msg', "Job '{$articleId}' added successfully.");
        }
        $redirectSelf('err', 'Failed to add job: ' . $err);
    }

    if ($action === 'import_excel') {
        if (!$wk_ts_is_lead) {
            $redirectSelf('err', 'Only Team Lead or Sub-TL can import jobs.');
        }
        if (empty($_FILES['excel_file']['tmp_name']) || ($_FILES['excel_file']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $redirectSelf('err', 'Please select a valid .xlsx or .csv file to import.');
        }
        $origName = (string)($_FILES['excel_file']['name'] ?? '');
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $tmpPath = $_FILES['excel_file']['tmp_name'];

        $rawRows = [];
        if ($ext === 'csv') {
            if (($fh = fopen($tmpPath, 'r')) !== false) {
                while (($data = fgetcsv($fh)) !== false) {
                    $rawRows[] = $data;
                }
                fclose($fh);
            }
        } elseif ($ext === 'xlsx') {
            $sxPath = __DIR__ . '/../../simplexlsx-master/src/SimpleXLSX.php';
            if (!is_file($sxPath)) {
                $redirectSelf('err', 'SimpleXLSX library not found.');
            }
            require_once $sxPath;
            $xlsx = \Shuchkin\SimpleXLSX::parse($tmpPath);
            if (!$xlsx) {
                $redirectSelf('err', 'Unable to parse Excel file: ' . \Shuchkin\SimpleXLSX::parseError());
            }
            $rawRows = $xlsx->rows();
        } else {
            $redirectSelf('err', 'Unsupported file type. Upload .xlsx or .csv.');
        }

        if (count($rawRows) < 2) {
            $redirectSelf('err', 'Uploaded file has no data rows.');
        }

        $normHeader = function (array $row): array {
            return array_map(function ($v) {
                $s = preg_replace('/^\xEF\xBB\xBF/', '', (string)$v);
                return strtolower(trim(preg_replace('/\s+/', ' ', $s)));
            }, $row);
        };

        $findColInHeader = function (array $hdr, array $aliases): int {
            foreach ($hdr as $idx => $col) {
                foreach ($aliases as $a) {
                    if ($col === $a) return $idx;
                }
            }
            foreach ($hdr as $idx => $col) {
                foreach ($aliases as $a) {
                    if ($col !== '' && strpos($col, $a) !== false) return $idx;
                }
            }
            return -1;
        };

        // Locate header row within first 10 rows (supports files with banner/blank top rows)
        $headerRowIdx = -1;
        $header = [];
        $idxArt = -1;
        $scanLimit = min(10, count($rawRows));
        for ($h = 0; $h < $scanLimit; $h++) {
            $cand = $normHeader((array)$rawRows[$h]);
            $artCol = $findColInHeader($cand, ['article id', 'article_id', 'articleid']);
            if ($artCol < 0) {
                $artCol = $findColInHeader($cand, ['article']);
            }
            if ($artCol >= 0) {
                $headerRowIdx = $h;
                $header = $cand;
                $idxArt = $artCol;
                break;
            }
        }

        if ($headerRowIdx < 0 || $idxArt < 0) {
            $redirectSelf('err', 'Missing required column "Article ID" in header row.');
        }

        $idxWk   = $findColInHeader($header, ['wk', 'week']);
        $idxRec  = $findColInHeader($header, ['rec. date', 'rec date', 'rec_date', 'received date']);
        $idxRev  = $findColInHeader($header, ['revised date', 'rev. date', 'rev date', 'rev_date']);
        $idxJr   = $findColInHeader($header, ['journal', 'pubcode']);
        $idxPe   = $findColInHeader($header, ['wk pe', 'wk_pe', 'pe']);
        $idxPgs  = $findColInHeader($header, ['input pages', 'input_pages', 'pages']);
        $idxRem  = $findColInHeader($header, ['remarks', 'remark']);
        $idxNote = $findColInHeader($header, ['notes', 'note']);

        // Handle JOW portal exports where Journal column header is blank (covered by header image at B1)
        if ($idxJr < 0 && ($headerRowIdx + 1) < count($rawRows)) {
            $sampleRow = (array)$rawRows[$headerRowIdx + 1];
            foreach ($header as $colIdx => $colName) {
                if ($colName === '' && $colIdx !== $idxArt) {
                    $cellVal = trim((string)($sampleRow[$colIdx] ?? ''));
                    if ($cellVal !== '' && preg_match('/^(?=.*[A-Za-z])[A-Za-z0-9_-]{2,20}$/', $cellVal)) {
                        $idxJr = $colIdx;
                        break;
                    }
                }
            }
        }

        // Load existing Article IDs + pubcode PE lookup so re-imports skip duplicates cleanly
        $existingArticles = [];
        $exRes = @$mysqli->query("SELECT `article_id` FROM `wk_ts_jobs` WHERE `article_id` <> ''");
        if ($exRes) {
            while ($exRow = $exRes->fetch_assoc()) {
                $existingArticles[strtolower(trim((string)$exRow['article_id']))] = true;
            }
        }
        $pubcodeMap = [];
        $pcRes = @$mysqli->query("SELECT `pubcode`, `shortcode`, `new_pe` FROM `pubcode`");
        if ($pcRes) {
            while ($pcRow = $pcRes->fetch_assoc()) {
                $pcCode = strtoupper(trim((string)($pcRow['pubcode'] ?? '')));
                $pcShort = strtoupper(trim((string)($pcRow['shortcode'] ?? '')));
                $pcPe = trim((string)($pcRow['new_pe'] ?? ''));
                if ($pcCode !== '') {
                    $pubcodeMap[$pcCode] = ['journal' => $pcCode, 'pe' => $pcPe];
                }
                if ($pcShort !== '' && !isset($pubcodeMap[$pcShort])) {
                    $pubcodeMap[$pcShort] = ['journal' => $pcCode ?: $pcShort, 'pe' => $pcPe];
                }
            }
        }

        $emptyStages = [];
        foreach ($wk_ts_all_stage_cols as $sc) {
            $emptyStages[$sc['key']] = [
                'user' => '', 'name' => '', 'status' => 'Need to Assign',
                'start_ts' => 0, 'end_ts' => 0, 'paused_sec' => 0, 'is_paused' => false, 'pause_start_ts' => 0,
            ];
        }
        $emptyStageJson = json_encode($emptyStages);

        $ins = $mysqli->prepare(
            "INSERT INTO `wk_ts_jobs`
                (wk_label, rec_date, rev_date, journal, article_id, wk_pe, remarks, notes, input_pages, stage_status, stage_data, is_query, is_uploaded)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'Need to Assign', ?, 0, 0)"
        );

        $inserted = 0;
        $dupSkipped = 0;
        $blankSkipped = 0;
        for ($i = $headerRowIdx + 1; $i < count($rawRows); $i++) {
            $r = (array)$rawRows[$i];
            $art = trim((string)($r[$idxArt] ?? ''));
            if ($art === '') {
                $blankSkipped++;
                continue;
            }
            $artKey = strtolower($art);
            if (isset($existingArticles[$artKey])) {
                $dupSkipped++;
                continue;
            }

            $wkL = ($idxWk >= 0 && trim((string)($r[$idxWk] ?? '')) !== '') ? trim((string)$r[$idxWk]) : ('W' . date('W'));
            $recD = ($idxRec >= 0) ? (wk_ts_norm_date($r[$idxRec] ?? '') ?: date('Y-m-d')) : date('Y-m-d');
            $revD = ($idxRev >= 0) ? wk_ts_norm_date($r[$idxRev] ?? '') : '';
            $rawJr = ($idxJr >= 0) ? trim((string)($r[$idxJr] ?? '')) : '';
            $jr = strtoupper($rawJr !== '' ? $rawJr : wk_ts_extract_journal_from_article($art));
            $pe = ($idxPe >= 0) ? trim((string)($r[$idxPe] ?? '')) : '';
            if ($jr !== '' && isset($pubcodeMap[$jr])) {
                if ($pe === '' && $pubcodeMap[$jr]['pe'] !== '') {
                    $pe = $pubcodeMap[$jr]['pe'];
                }
                $jr = $pubcodeMap[$jr]['journal'];
            }
            $pgs  = ($idxPgs >= 0) ? max(0, (int)($r[$idxPgs] ?? 0)) : 0;
            $rem  = ($idxRem >= 0) ? trim((string)($r[$idxRem] ?? '')) : '';
            $note = ($idxNote >= 0) ? trim((string)($r[$idxNote] ?? '')) : '';

            $ins->bind_param('ssssssssis', $wkL, $recD, $revD, $jr, $art, $pe, $rem, $note, $pgs, $emptyStageJson);
            if ($ins->execute()) {
                $inserted++;
                $existingArticles[$artKey] = true;
            } else {
                $blankSkipped++;
            }
        }
        $ins->close();

        $skipNotes = [];
        if ($dupSkipped > 0) $skipNotes[] = "{$dupSkipped} duplicate(s) skipped";
        if ($blankSkipped > 0) $skipNotes[] = "{$blankSkipped} blank row(s) skipped";
        $suffix = !empty($skipNotes) ? (' (' . implode(', ', $skipNotes) . ')') : '';
        $redirectSelf('msg', "Imported {$inserted} TS job(s){$suffix}.");
    }
}

if (!empty($wk_ts_api_only)) {
    return;
}

require_once __DIR__ . '/../../uq_assign_cell_helper.php';
renderUqAssignAssets();

// ---------- Fetch Live Active Rows via GET Filters ----------
$rows = [];
if (isset($mysqli) && $mysqli instanceof mysqli) {
    $rows = wk_ts_query_jobs($mysqli, ['`is_query` = 0', '`is_uploaded` = 0'], $_GET, $wk_ts_emp_map);
}

$flashMsg = trim((string)($_GET['msg'] ?? ''));
$flashErr = trim((string)($_GET['err'] ?? ''));
$todayIso = date('Y-m-d');
$selfPage = basename($_SERVER['PHP_SELF'] ?? 'wk_ts_process.php');
?>
<style>
.wk-process-compact {
    font-size: 11px;
}
.wk-process-compact thead th {
    position: sticky;
    top: 0;
    z-index: 3;
    background: #334155 !important;
    color: #ffffff !important;
    font-size: 10.5px !important;
    padding: 7px 5px !important;
    white-space: nowrap;
}
.wk-process-compact tbody td {
    padding: 4px 4px !important;
    vertical-align: middle !important;
    white-space: nowrap;
}
.wk-process-compact input.form-control-sm,
.wk-process-compact select.form-select-sm {
    font-size: 11px !important;
    padding: 2px 5px !important;
    height: 26px !important;
}
.wk-sticky-sno {
    position: sticky;
    left: 0;
    z-index: 2;
    background: #f8fafc !important;
    font-weight: 700;
}
.wk-ts-legend {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 12px;
    font-size: 11.5px;
    margin-bottom: 10px;
}
.wk-ts-dot {
    display: inline-block;
    width: 11px;
    height: 11px;
    border-radius: 3px;
    margin-right: 4px;
    vertical-align: middle;
}
.wk-ts-save-pill {
    position: fixed;
    bottom: 18px;
    right: 22px;
    z-index: 1080;
    display: none;
    padding: 7px 14px;
    border-radius: 8px;
    font-size: 12px;
    font-weight: 600;
    box-shadow: 0 4px 12px rgba(15, 23, 42, 0.2);
}
</style>

<div class="wk-ts-header-bar">
    <div class="d-flex align-items-center gap-2">
        <h4><i class="fas fa-tasks me-2"></i>TS Process — Job Entry &amp; Assign</h4>
        <span class="badge <?= $wk_ts_role_badge_cls ?>"><?= wk_ts_h($wk_ts_role_badge) ?> View</span>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <?php if ($wk_ts_is_lead): ?>
        <button type="button" class="btn btn-warning btn-sm fw-semibold text-dark" data-bs-toggle="modal" data-bs-target="#importWkTsModal">
            <i class="fas fa-file-import me-1"></i> Import Excel
        </button>
        <button type="button" class="btn btn-success btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#addWkTsJobModal">
            <i class="fas fa-plus me-1"></i> Add Job
        </button>
        <?php endif; ?>
        <button type="button" class="btn btn-light btn-sm fw-semibold" onclick="wkTsExportCsv('tsProcessTable', 'ts_process.csv')">
            <i class="fas fa-file-excel me-1 text-success"></i> Export Excel
        </button>
    </div>
</div>

<?php if ($flashMsg !== ''): ?>
    <div class="alert alert-success alert-dismissible fade show py-2 small" role="alert">
        <i class="fas fa-check-circle me-1"></i><?= wk_ts_h($flashMsg) ?>
        <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>
<?php if ($flashErr !== ''): ?>
    <div class="alert alert-danger alert-dismissible fade show py-2 small" role="alert">
        <i class="fas fa-exclamation-triangle me-1"></i><?= wk_ts_h($flashErr) ?>
        <button type="button" class="btn-close py-2" data-bs-dismiss="alert"></button>
    </div>
<?php endif; ?>

<!-- Server-Side GET Filter Bar -->
<div class="card border-0 shadow-sm mb-2">
    <div class="card-body py-2">
        <form method="GET" action="<?= wk_ts_h($selfPage) ?>" class="row g-2 align-items-end">
            <div class="col-md-3">
                <label class="form-label small fw-semibold mb-1">Search</label>
                <input type="text" name="search" class="form-control form-control-sm" value="<?= wk_ts_h($_GET['search'] ?? '') ?>" placeholder="Journal, Article ID, WK PE, WK...">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Remarks</label>
                <select name="remarks" class="form-select form-select-sm">
                    <option value="">All Remarks</option>
                    <?php foreach ($wk_ts_remarks_options as $rmOpt): ?>
                        <option value="<?= wk_ts_h($rmOpt) ?>" <?= (($_GET['remarks'] ?? '') === $rmOpt) ? 'selected' : '' ?>><?= wk_ts_h($rmOpt) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">Employee</label>
                <select name="emp" class="form-select form-select-sm">
                    <option value="">All Employees</option>
                    <?php foreach ($wk_ts_employees as $emp): ?>
                        <option value="<?= wk_ts_h($emp['username']) ?>" <?= (($_GET['emp'] ?? '') === $emp['username']) ? 'selected' : '' ?>>
                            <?= wk_ts_h($emp['name']) ?> (<?= wk_ts_h($emp['username']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">From Rec. Date</label>
                <input type="date" name="from_date" class="form-control form-control-sm" value="<?= wk_ts_h($_GET['from_date'] ?? '') ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small fw-semibold mb-1">To Rec. Date</label>
                <input type="date" name="to_date" class="form-control form-control-sm" value="<?= wk_ts_h($_GET['to_date'] ?? '') ?>">
            </div>
            <div class="col-md-1 d-flex gap-1">
                <button type="submit" class="btn btn-primary btn-sm flex-fill" title="Apply Filter"><i class="fas fa-filter"></i></button>
                <a href="<?= wk_ts_h($selfPage) ?>" class="btn btn-outline-secondary btn-sm flex-fill" title="Reset"><i class="fas fa-undo"></i></a>
            </div>
        </form>
    </div>
</div>

<!-- Legend -->
<div class="wk-ts-legend px-1">
    <span><span class="wk-ts-dot" style="background:#0d6efd;"></span>Need to Assign</span>
    <span><span class="wk-ts-dot" style="background:#e7f1ff;border:1px solid #9ec5fe;"></span>Assigned</span>
    <span><span class="wk-ts-dot" style="background:#fd7e14;"></span>In Progress</span>
    <span><span class="wk-ts-dot" style="background:#198754;"></span>Completed</span>
    <span class="badge bg-secondary ms-auto">Active Jobs: <?= count($rows) ?></span>
</div>

<!-- Main TS Process Table -->
<div class="wk-table-card">
    <div class="table-responsive" style="max-height: 70vh;">
        <table class="table table-bordered table-hover wk-table wk-process-compact mb-0" id="tsProcessTable">
            <thead>
                <tr>
                    <th>WK</th>
                    <th class="wk-sticky-sno" style="background:#334155 !important;">S.No</th>
                    <th>Rec. Date</th>
                    <th>Revised Date</th>
                    <th>TAT</th>
                    <th>Journal</th>
                    <th>Article ID</th>
                    <th>WK PE</th>
                    <th>Remarks</th>
                    <th>Notes</th>
                    <th>Download</th>
                    <th>Input Pages</th>
                    <?php foreach ($wk_ts_all_stage_cols as $sc):
                        if ($sc['key'] === 'download') continue;
                    ?>
                        <th><?= wk_ts_h($sc['label']) ?></th>
                        <th><?= wk_ts_h($sc['label']) ?> Count</th>
                    <?php endforeach; ?>
                    <th>Status</th>
                    <th>Uploaded By</th>
                    <th>Uploaded Date</th>
                    <th>End TAT</th>
                    <th class="no-export">Moved</th>
                    <?php if ($wk_ts_can_delete): ?><th class="no-export">Action</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="<?= $wk_ts_can_delete ? 36 : 35 ?>" class="text-center text-muted py-4">
                            No active TS jobs match your filters.
                        </td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($rows as $idx => $row):
                    $rowId = (int)$row['id'];
                    $stageMap = !empty($row['stage_data']) ? json_decode($row['stage_data'], true) : [];
                    if (!is_array($stageMap)) $stageMap = [];
                    $tatVal = wk_ts_calc_tat_days($todayIso, $row['rec_date'], $row['rev_date']);
                    $tatCls = ($tatVal !== '' && (int)$tatVal > 7) ? 'bg-danger text-white' : 'bg-info text-dark';
                    $endTatVal = ($row['uploaded_dt'] !== '') ? wk_ts_calc_tat_days($row['uploaded_dt'], $row['rec_date'], $row['rev_date']) : '';
                    $isQueryReady  = (strcasecmp(trim((string)$row['remarks']), 'Query') === 0);
                    $isUploadReady = (trim((string)$row['uploaded_by']) !== '' || trim((string)$row['uploaded_dt']) !== '');

                    $dlInfo   = is_array($stageMap['download'] ?? null) ? $stageMap['download'] : [];
                    $dlUser   = trim((string)($dlInfo['user'] ?? ''));
                    $dlName   = trim((string)(($dlInfo['name'] ?? '') ?: ($wk_ts_emp_map[$dlUser] ?? $dlUser)));
                    $dlStatus = trim((string)($dlInfo['status'] ?? 'Need to Assign'));
                    $dlPaused = !empty($dlInfo['is_paused']);
                ?>
                    <tr data-row-id="<?= $rowId ?>" data-stage-json="<?= wk_ts_h(json_encode($stageMap)) ?>">
                        <td>
                            <input type="text" class="form-control form-control-sm" style="width:56px;"
                                   data-field="wk_label" value="<?= wk_ts_h($row['wk_label']) ?>"
                                   onchange="wkTsSaveRow(this)" <?= $wk_ts_is_lead ? '' : 'readonly' ?>>
                        </td>
                        <td class="wk-sticky-sno"><?= $idx + 1 ?></td>
                        <td>
                            <input type="date" class="form-control form-control-sm" style="width:120px;"
                                   data-field="rec_date" value="<?= wk_ts_h($row['rec_date']) ?>"
                                   onchange="wkTsUpdateTatRow(this); wkTsSaveRow(this);" <?= $wk_ts_is_lead ? '' : 'readonly' ?>>
                        </td>
                        <td>
                            <input type="date" class="form-control form-control-sm" style="width:120px;"
                                   data-field="rev_date" value="<?= wk_ts_h($row['rev_date']) ?>"
                                   onchange="wkTsUpdateTatRow(this); wkTsSaveRow(this);" <?= $wk_ts_is_lead ? '' : 'readonly' ?>>
                        </td>
                        <td>
                            <span class="badge <?= $tatCls ?> js-tat-badge"><?= $tatVal !== '' ? wk_ts_h($tatVal) : '—' ?></span>
                        </td>
                        <td>
                            <input type="text" class="form-control form-control-sm" style="width:95px;"
                                   data-field="journal" value="<?= wk_ts_h($row['journal']) ?>"
                                   onchange="wkTsSaveRow(this)" <?= $wk_ts_is_lead ? '' : 'readonly' ?>>
                        </td>
                        <td>
                            <input type="text" class="form-control form-control-sm fw-bold" style="width:120px;"
                                   data-field="article_id" value="<?= wk_ts_h($row['article_id']) ?>"
                                   onchange="wkTsSaveRow(this)" <?= $wk_ts_is_lead ? '' : 'readonly' ?>>
                        </td>
                        <td>
                            <input type="text" class="form-control form-control-sm" style="width:90px;"
                                   data-field="wk_pe" value="<?= wk_ts_h($row['wk_pe']) ?>"
                                   onchange="wkTsSaveRow(this)" <?= $wk_ts_is_lead ? '' : 'readonly' ?>>
                        </td>
                        <td>
                            <select class="form-select form-select-sm" style="width:145px;" data-field="remarks"
                                    onchange="wkTsSyncMoveButton(this.closest('tr')); wkTsSaveRow(this);">
                                <option value="">— Select —</option>
                                <?php foreach ($wk_ts_remarks_options as $rmOpt): ?>
                                    <option value="<?= wk_ts_h($rmOpt) ?>" <?= (strcasecmp((string)$row['remarks'], $rmOpt) === 0) ? 'selected' : '' ?>>
                                        <?= wk_ts_h($rmOpt) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td>
                            <div class="d-flex align-items-center gap-1" style="min-width:175px;">
                                <input type="text" class="form-control form-control-sm" data-field="notes"
                                       value="<?= wk_ts_h($row['notes']) ?>" placeholder="Notes..."
                                       onchange="wkTsSaveRow(this)">
                                <label class="btn btn-outline-secondary btn-sm mb-0 px-1 py-0" title="Attach file" style="cursor:pointer;line-height:22px;">
                                    <i class="fas fa-paperclip"></i>
                                    <input type="file" class="d-none" onchange="wkTsUploadRowNote(this, <?= $rowId ?>)">
                                </label>
                                <?php if (!empty($row['notes_file'])): ?>
                                    <a href="<?= wk_ts_h(wk_ts_note_href((string)$row['notes_file'])) ?>" target="_blank" class="btn btn-outline-primary btn-sm px-1 py-0 js-note-link" title="View Attachment" style="line-height:22px;">
                                        <i class="fas fa-file-alt"></i>
                                    </a>
                                <?php endif; ?>
                            </div>
                        </td>

                        <!-- Download Stage -->
                        <td class="uq-assign-cell <?= getUqAssignCellStateClass($dlUser, $dlStatus) ?>"
                            data-stage="download"
                            style="min-width:175px; <?= getUqAssignCellInlineStyle($dlUser, $dlStatus) ?>">
                            <?= renderUqAssignCellInner([
                                'assigned_user'              => $dlUser,
                                'assigned_name'              => $dlName,
                                'status'                     => $dlStatus,
                                'is_tl_or_subtl'             => $wk_ts_is_lead,
                                'allow_self_assign'          => true,
                                'only_assigned_can_complete' => true,
                                'completed_clean'            => true,
                                'show_pause_btn'             => false,
                                'is_paused'                  => $dlPaused,
                                'current_username'           => $wk_ts_curr_user,
                                'tms'                        => $wk_ts_tms,
                                'select_class'               => 'wk-ts-stage-select',
                                'assign_onchange'            => "wkTsAssignMember(this, {$rowId}, 'download')",
                                'ip_onchange'                => "wkTsToggleStageStatus(this, {$rowId}, 'download', 'In Progress')",
                                'done_onchange'              => "wkTsToggleStageStatus(this, {$rowId}, 'download', 'Completed')",
                                'placeholder'                => 'Need to Assign',
                            ]) ?>
                        </td>

                        <!-- Input Pages -->
                        <td>
                            <input type="number" min="0" step="1" inputmode="numeric" class="form-control form-control-sm text-center wk-ts-int-input" style="width:70px;"
                                   data-field="input_pages" value="<?= (int)$row['input_pages'] ?>"
                                   onchange="wkTsSaveRow(this)">
                        </td>

                        <!-- 9 Production TS Stages -->
                        <?php foreach ($wk_ts_all_stage_cols as $sc):
                            if ($sc['key'] === 'download') continue;
                            $sKey = $sc['key'];
                            $cCol = $sc['count_col'];
                            $stInfo   = is_array($stageMap[$sKey] ?? null) ? $stageMap[$sKey] : [];
                            $stUser   = trim((string)($stInfo['user'] ?? ''));
                            $stName   = trim((string)(($stInfo['name'] ?? '') ?: ($wk_ts_emp_map[$stUser] ?? $stUser)));
                            $stStatus = trim((string)($stInfo['status'] ?? 'Need to Assign'));
                            $stPaused = !empty($stInfo['is_paused']);
                            $workedStr = '';
                            if ($stStatus === 'Completed' && !empty($stInfo['start_ts']) && !empty($stInfo['end_ts'])) {
                                $wSec = max(0, (int)$stInfo['end_ts'] - (int)$stInfo['start_ts'] - (int)($stInfo['paused_sec'] ?? 0));
                                $workedStr = wk_ts_fmt_duration_hrs($wSec);
                            }
                        ?>
                            <td class="uq-assign-cell <?= getUqAssignCellStateClass($stUser, $stStatus) ?>"
                                data-stage="<?= wk_ts_h($sKey) ?>"
                                style="min-width:185px; <?= getUqAssignCellInlineStyle($stUser, $stStatus) ?>">
                                <?= renderUqAssignCellInner([
                                    'assigned_user'              => $stUser,
                                    'assigned_name'              => $stName,
                                    'status'                     => $stStatus,
                                    'is_tl_or_subtl'             => $wk_ts_is_lead,
                                    'allow_self_assign'          => true,
                                    'only_assigned_can_complete' => true,
                                    'completed_clean'            => true,
                                    'show_pause_btn'             => true,
                                    'is_paused'                  => $stPaused,
                                    'current_username'           => $wk_ts_curr_user,
                                    'tms'                        => $wk_ts_tms,
                                    'select_class'               => 'wk-ts-stage-select',
                                    'assign_onchange'            => "wkTsAssignMember(this, {$rowId}, '{$sKey}')",
                                    'ip_onchange'                => "wkTsToggleStageStatus(this, {$rowId}, '{$sKey}', 'In Progress')",
                                    'done_onchange'              => "wkTsToggleStageStatus(this, {$rowId}, '{$sKey}', 'Completed')",
                                    'pause_onclick'              => "wkTsToggleStagePause(this, {$rowId}, '{$sKey}')",
                                    'placeholder'                => 'Need to Assign',
                                ]) ?>
                                <?php if ($workedStr !== ''): ?>
                                    <div class="small text-white mt-1 js-stage-worked" style="font-size:10px;opacity:0.92;">Total: <?= wk_ts_h($workedStr) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <input type="number" min="0" step="1" inputmode="numeric" class="form-control form-control-sm text-center wk-ts-int-input" style="width:65px;"
                                       data-field="<?= wk_ts_h($cCol) ?>" value="<?= (int)($row[$cCol] ?? 0) ?>"
                                       onchange="wkTsSaveRow(this)">
                            </td>
                        <?php endforeach; ?>

                        <!-- Status / Upload / End TAT / Move / Delete -->
                        <td>
                            <select class="form-select form-select-sm" style="width:130px;" data-field="status" onchange="wkTsSaveRow(this)">
                                <option value="">— Select —</option>
                                <?php foreach ($wk_ts_status_options as $stOpt): ?>
                                    <option value="<?= wk_ts_h($stOpt) ?>" <?= ((string)$row['status'] === $stOpt) ? 'selected' : '' ?>><?= wk_ts_h($stOpt) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td>
                            <select class="form-select form-select-sm" style="width:140px;" data-field="uploaded_by"
                                    onchange="wkTsSyncMoveButton(this.closest('tr')); wkTsSaveRow(this);">
                                <option value="">— Select —</option>
                                <?php foreach ($wk_ts_employees as $emp): ?>
                                    <option value="<?= wk_ts_h($emp['username']) ?>" <?= (strcasecmp((string)$row['uploaded_by'], $emp['username']) === 0) ? 'selected' : '' ?>>
                                        <?= wk_ts_h($emp['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </td>
                        <td>
                            <input type="date" class="form-control form-control-sm" style="width:120px;" data-field="uploaded_dt"
                                   value="<?= wk_ts_h($row['uploaded_dt']) ?>"
                                   onchange="wkTsUpdateTatRow(this); wkTsSyncMoveButton(this.closest('tr')); wkTsSaveRow(this);">
                        </td>
                        <td>
                            <span class="badge bg-secondary js-end-tat-badge"><?= $endTatVal !== '' ? wk_ts_h($endTatVal) : '—' ?></span>
                        </td>
                        <td class="js-move-cell no-export">
                            <?php if ($isQueryReady): ?>
                                <button type="button" class="btn btn-warning btn-sm py-0 px-2 fw-semibold" onclick="wkTsMoveRow(<?= $rowId ?>, 'move_to_queries')">
                                    Move to Query
                                </button>
                            <?php elseif ($isUploadReady): ?>
                                <button type="button" class="btn btn-success btn-sm py-0 px-2 fw-semibold" onclick="wkTsMoveRow(<?= $rowId ?>, 'move_to_upload')">
                                    Move to Upload
                                </button>
                            <?php else: ?>
                                <button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" disabled title="Set Remarks = Query, or fill Uploaded By + Uploaded Date">
                                    —
                                </button>
                            <?php endif; ?>
                        </td>
                        <?php if ($wk_ts_can_delete): ?>
                        <td class="no-export">
                            <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2" title="Delete Job (TL Only)" onclick="wkTsDeleteRow(<?= $rowId ?>, this)">
                                <i class="fas fa-trash"></i>
                            </button>
                        </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
</div>

<div id="wkTsSavePill" class="wk-ts-save-pill"></div>

<?php if ($wk_ts_is_lead): ?>
<!-- Add Job Modal -->
<div class="modal fade" id="addWkTsJobModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <form method="POST" action="<?= wk_ts_h($selfPage) ?>" enctype="multipart/form-data" class="modal-content">
            <input type="hidden" name="action" value="add_job">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title"><i class="fas fa-plus-circle me-2"></i>Add WK-TS Job</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2">
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">WK</label>
                        <input type="text" name="wk_label" class="form-control form-control-sm" value="<?= wk_ts_h('W' . date('W')) ?>" placeholder="e.g. W36">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Rec. Date <span class="text-danger">*</span></label>
                        <input type="date" name="rec_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Revised Date</label>
                        <input type="date" name="rev_date" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Input Pages</label>
                        <input type="number" name="input_pages" min="0" step="1" inputmode="numeric" class="form-control form-control-sm wk-ts-int-input" value="0">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Article ID <span class="text-danger">*</span></label>
                        <input type="text" name="article_id" id="addTsArticleId" class="form-control form-control-sm" placeholder="e.g. IJMY_68_25" required oninput="wkTsAutoFillJournal(this.value)">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Journal <small class="text-muted">(Auto)</small></label>
                        <input type="text" name="journal" id="addTsJournal" class="form-control form-control-sm" placeholder="e.g. IJMY">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">WK PE</label>
                        <input type="text" name="wk_pe" class="form-control form-control-sm" placeholder="e.g. Kavita">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Remarks</label>
                        <select name="remarks" class="form-select form-select-sm">
                            <option value="">— Select —</option>
                            <?php foreach ($wk_ts_remarks_options as $rmOpt): ?>
                                <option value="<?= wk_ts_h($rmOpt) ?>"><?= wk_ts_h($rmOpt) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Download Assign</label>
                        <select name="download_emp" class="form-select form-select-sm">
                            <option value="">Need to Assign</option>
                            <?php foreach ($wk_ts_employees as $emp): ?>
                                <option value="<?= wk_ts_h($emp['username']) ?>"><?= wk_ts_h($emp['name']) ?> (<?= wk_ts_h($emp['username']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Attachment</label>
                        <input type="file" name="notes_file" class="form-control form-control-sm">
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Notes</label>
                        <textarea name="notes" class="form-control form-control-sm" rows="2" placeholder="Optional instructions or mail reference..."></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                <button type="submit" class="btn btn-success btn-sm"><i class="fas fa-save me-1"></i> Save Job</button>
            </div>
        </form>
    </div>
</div>

<!-- Import Excel Modal -->
<div class="modal fade" id="importWkTsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="<?= wk_ts_h($selfPage) ?>" enctype="multipart/form-data" class="modal-content">
            <input type="hidden" name="action" value="import_excel">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title"><i class="fas fa-file-import me-2"></i>Import WK-TS Jobs (.xlsx / .csv)</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-2">
                    Upload an Excel (<code>.xlsx</code>) or CSV (<code>.csv</code>) sheet containing at least the <strong>Article ID</strong> column.
                    Optional columns: <code>WK</code>, <code>Rec. Date</code>, <code>Revised Date</code>, <code>Journal</code>, <code>WK PE</code>, <code>Input Pages</code>, <code>Remarks</code>, <code>Notes</code>.
                </p>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Select File</label>
                    <input type="file" name="excel_file" accept=".xlsx,.csv" class="form-control form-control-sm" required>
                </div>
                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none" onclick="wkTsDownloadSampleCsv()">
                    <i class="fas fa-download me-1"></i> Download Sample CSV Template
                </button>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                <button type="submit" class="btn btn-warning btn-sm fw-semibold text-dark"><i class="fas fa-upload me-1"></i> Import Jobs</button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<script>
const WK_TS_ENDPOINT = <?= json_encode($selfPage) ?>;
const WK_TS_IS_LEAD = <?= $wk_ts_is_lead ? 'true' : 'false' ?>;
const WK_TS_CURR_USER = <?= json_encode($wk_ts_curr_user) ?>;

document.addEventListener('keydown', function (e) {
    if (e.target && e.target.classList && e.target.classList.contains('wk-ts-int-input')) {
        if (['e', 'E', '+', '-', '.'].includes(e.key)) {
            e.preventDefault();
        }
    }
});
document.addEventListener('input', function (e) {
    if (e.target && e.target.classList && e.target.classList.contains('wk-ts-int-input')) {
        const cleaned = e.target.value.replace(/[^0-9]/g, '');
        if (e.target.value !== cleaned) {
            e.target.value = cleaned;
        }
    }
});

function wkTsToast(ok, msg) {
    if (typeof showNotification === 'function') {
        showNotification(ok ? 'success' : 'danger', msg);
        return;
    }
    const pill = document.getElementById('wkTsSavePill');
    if (!pill) return;
    pill.textContent = msg;
    pill.style.backgroundColor = ok ? '#198754' : '#dc3545';
    pill.style.color = '#ffffff';
    pill.style.display = 'block';
    clearTimeout(pill._t);
    pill._t = setTimeout(() => { pill.style.display = 'none'; }, 2400);
}

let wkTsAddJournalManual = false;
document.getElementById('addTsJournal')?.addEventListener('input', function () {
    wkTsAddJournalManual = (this.value.trim() !== '');
});
function wkTsAutoFillJournal(articleId) {
    const jEl = document.getElementById('addTsJournal');
    if (!jEl || wkTsAddJournalManual) return;
    const raw = (articleId || '').trim();
    if (!raw) { jEl.value = ''; return; }
    const m = raw.match(/^([A-Za-z0-9]+)[_\-]/) || raw.match(/^([A-Za-z]+)/);
    if (m) jEl.value = m[1].toUpperCase();
}

function wkTsCalcDaysJs(targetStr, recStr, revStr) {
    const baseStr = (revStr || '').trim() || (recStr || '').trim();
    if (!baseStr || !targetStr) return '';
    const d1 = new Date(baseStr + 'T00:00:00');
    const d2 = new Date(targetStr + 'T00:00:00');
    if (isNaN(d1.getTime()) || isNaN(d2.getTime())) return '';
    return String(Math.round((d2 - d1) / 86400000));
}

function wkTsUpdateTatRow(el) {
    const tr = el.closest('tr');
    if (!tr) return;
    const rec = tr.querySelector('[data-field="rec_date"]')?.value || '';
    const rev = tr.querySelector('[data-field="rev_date"]')?.value || '';
    const upDt = tr.querySelector('[data-field="uploaded_dt"]')?.value || '';
    const today = new Date().toISOString().slice(0, 10);
    const tat = wkTsCalcDaysJs(today, rec, rev);
    const endTat = upDt ? wkTsCalcDaysJs(upDt, rec, rev) : '';

    const tatBadge = tr.querySelector('.js-tat-badge');
    if (tatBadge) {
        tatBadge.textContent = tat !== '' ? tat : '—';
        tatBadge.className = 'badge js-tat-badge ' + (tat !== '' && parseInt(tat, 10) > 7 ? 'bg-danger text-white' : 'bg-info text-dark');
    }
    const endBadge = tr.querySelector('.js-end-tat-badge');
    if (endBadge) {
        endBadge.textContent = endTat !== '' ? endTat : '—';
    }
}

function wkTsSyncMoveButton(tr) {
    if (!tr) return;
    const rowId = tr.dataset.rowId;
    const rem = (tr.querySelector('[data-field="remarks"]')?.value || '').trim().toLowerCase();
    const upBy = (tr.querySelector('[data-field="uploaded_by"]')?.value || '').trim();
    const upDt = (tr.querySelector('[data-field="uploaded_dt"]')?.value || '').trim();
    const cell = tr.querySelector('.js-move-cell');
    if (!cell) return;
    if (rem === 'query') {
        cell.innerHTML = `<button type="button" class="btn btn-warning btn-sm py-0 px-2 fw-semibold" onclick="wkTsMoveRow(${rowId}, 'move_to_queries')">Move to Query</button>`;
    } else if (upBy || upDt) {
        cell.innerHTML = `<button type="button" class="btn btn-success btn-sm py-0 px-2 fw-semibold" onclick="wkTsMoveRow(${rowId}, 'move_to_upload')">Move to Upload</button>`;
    } else {
        cell.innerHTML = `<button type="button" class="btn btn-outline-secondary btn-sm py-0 px-2" disabled title="Set Remarks = Query, or fill Uploaded By / Uploaded Date">—</button>`;
    }
}

function wkTsGetStageMap(tr) {
    try {
        return JSON.parse(tr.dataset.stageJson || '{}') || {};
    } catch (e) {
        return {};
    }
}

function wkTsSaveRow(elOrTr) {
    const tr = elOrTr?.tagName === 'TR' ? elOrTr : elOrTr?.closest('tr');
    if (!tr) return Promise.resolve();
    const fd = new FormData();
    fd.append('action', 'save_row');
    fd.append('id', tr.dataset.rowId);
    tr.querySelectorAll('[data-field]').forEach(inp => {
        fd.append(inp.dataset.field, inp.value);
    });
    fd.append('stage_data', tr.dataset.stageJson || '{}');

    return fetch(WK_TS_ENDPOINT, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            if (!res.ok) {
                wkTsToast(false, res.error || 'Failed to save row.');
                return res;
            }
            if (res.stage_data) {
                tr.dataset.stageJson = JSON.stringify(res.stage_data);
            }
            const jInp = tr.querySelector('[data-field="journal"]');
            if (jInp && res.journal !== undefined && !jInp.value) jInp.value = res.journal;
            wkTsSyncMoveButton(tr);
            wkTsToast(true, 'Saved');
            return res;
        })
        .catch(() => wkTsToast(false, 'Network error saving row.'));
}

function wkTsFmtDurJs(sec) {
    const s = Math.max(0, parseInt(sec || 0, 10) || 0);
    const h = Math.floor(s / 3600);
    const m = Math.floor((s % 3600) / 60);
    return h + 'h ' + String(m).padStart(2, '0') + 'm';
}

function wkTsCanUpdateStage(stObj) {
    if (WK_TS_IS_LEAD) return true;
    const assigned = String(stObj?.user || '').trim().toLowerCase();
    return assigned !== '' && assigned === String(WK_TS_CURR_USER || '').trim().toLowerCase();
}

function wkTsAssignMember(sel, rowId, stageKey) {
    const cell = sel.closest('td.uq-assign-cell');
    const tr = sel.closest('tr');
    if (!tr || !cell) return;
    const val = (sel.value || '').trim();
    const optTxt = sel.options[sel.selectedIndex]?.text || val;
    const dispName = optTxt.replace(/\s*\([^)]*\)\s*$/, '').trim() || val;

    cell.querySelector('.js-stage-worked')?.remove();
    const map = wkTsGetStageMap(tr);
    if (!val) {
        map[stageKey] = { user: '', name: '', status: 'Need to Assign', start_ts: 0, end_ts: 0, paused_sec: 0, is_paused: false, pause_start_ts: 0 };
        uqResetCellToUnassigned(cell);
    } else {
        map[stageKey] = {
            user: val,
            name: dispName,
            status: 'Assigned',
            start_ts: 0, end_ts: 0, paused_sec: 0, is_paused: false, pause_start_ts: 0
        };
        const ipOn   = `wkTsToggleStageStatus(this, ${rowId}, '${stageKey}', 'In Progress')`;
        const doneOn = `wkTsToggleStageStatus(this, ${rowId}, '${stageKey}', 'Completed')`;
        const pauseOn = stageKey === 'download' ? '' : `wkTsToggleStagePause(this, ${rowId}, '${stageKey}')`;
        uqOnMemberAssigned(cell, val, dispName, WK_TS_IS_LEAD, 'Assigned', ipOn, doneOn, true, pauseOn);
    }
    tr.dataset.stageJson = JSON.stringify(map);
    wkTsSaveRow(tr);
}

function wkTsToggleStageStatus(chk, rowId, stageKey, targetStatus) {
    const cell = chk.closest('td.uq-assign-cell');
    const tr = chk.closest('tr');
    if (!tr || !cell) return;
    const map = wkTsGetStageMap(tr);
    const cur = map[stageKey] || {};
    if (!cur.user) {
        chk.checked = false;
        wkTsToast(false, 'Assign an employee before changing status.');
        return;
    }
    if (!wkTsCanUpdateStage(cur)) {
        chk.checked = !chk.checked;
        wkTsToast(false, 'Only the assigned member or Team Lead can update this stage.');
        return;
    }
    if (targetStatus === 'Completed' && chk.checked && cur.is_paused) {
        chk.checked = false;
        wkTsToast(false, 'Please resume the paused timer before marking as Completed.');
        return;
    }

    let nextStatus = 'Assigned';
    if (targetStatus === 'Completed') {
        nextStatus = chk.checked ? 'Completed' : 'In Progress';
    } else if (targetStatus === 'In Progress') {
        nextStatus = chk.checked ? 'In Progress' : 'Assigned';
    }
    cur.status = nextStatus;
    delete cur.toggle_pause;
    map[stageKey] = cur;
    tr.dataset.stageJson = JSON.stringify(map);

    if (nextStatus === 'Completed') {
        uqSetCompletedCleanView(cell, cur.name || cur.user, cur.user, WK_TS_IS_LEAD);
    } else {
        cell.querySelector('.js-stage-worked')?.remove();
        uqSyncCheckboxesFromState(cell, nextStatus);
        const pBtn = cell.querySelector('.uq-btn-pause');
        if (pBtn) pBtn.disabled = (nextStatus !== 'In Progress');
    }
    wkTsSaveRow(tr).then(res => {
        if (nextStatus === 'Completed' && stageKey !== 'download' && res?.ok && res.stage_data?.[stageKey]) {
            const st = res.stage_data[stageKey];
            if (st.start_ts > 0 && st.end_ts > 0) {
                const wSec = Math.max(0, (parseInt(st.end_ts, 10) || 0) - (parseInt(st.start_ts, 10) || 0) - (parseInt(st.paused_sec, 10) || 0));
                let badge = cell.querySelector('.js-stage-worked');
                if (!badge) {
                    badge = document.createElement('div');
                    badge.className = 'small text-white mt-1 js-stage-worked';
                    badge.style.cssText = 'font-size:10px;opacity:0.92;';
                    cell.appendChild(badge);
                }
                badge.textContent = 'Total: ' + wkTsFmtDurJs(wSec);
            }
        }
    });
}

function wkTsToggleStagePause(btn, rowId, stageKey) {
    const cell = btn.closest('td.uq-assign-cell');
    const tr = btn.closest('tr');
    if (!tr || !cell) return;
    const map = wkTsGetStageMap(tr);
    const cur = map[stageKey] || {};
    if (!wkTsCanUpdateStage(cur)) {
        wkTsToast(false, 'Only the assigned member or Team Lead can pause or resume this stage.');
        return;
    }
    if (cur.status !== 'In Progress') {
        wkTsToast(false, 'Start In Progress before pausing.');
        return;
    }
    cur.toggle_pause = true;
    map[stageKey] = cur;
    tr.dataset.stageJson = JSON.stringify(map);

    wkTsSaveRow(tr).then(res => {
        if (res && res.ok && res.stage_data && res.stage_data[stageKey]) {
            const st = res.stage_data[stageKey];
            const paused = !!st.is_paused;
            btn.classList.toggle('is-paused', paused);
            btn.setAttribute('data-paused', paused ? '1' : '0');
            btn.title = paused ? 'Paused - Click to Resume' : 'Pause Timer';
            btn.innerHTML = `<i class="fas ${paused ? 'fa-play' : 'fa-pause'}"></i>`;
            const doneChk = cell.querySelector('.uq-chk-done');
            if (doneChk) doneChk.disabled = paused;
        }
    });
}

function wkTsUploadRowNote(inp, rowId) {
    const file = inp.files && inp.files[0];
    if (!file) return;
    const tr = inp.closest('tr');
    const fd = new FormData();
    fd.append('action', 'save_row');
    fd.append('id', rowId);
    tr.querySelectorAll('[data-field]').forEach(el => fd.append(el.dataset.field, el.value));
    fd.append('stage_data', tr.dataset.stageJson || '{}');
    fd.append('notes_file', file);

    fetch(WK_TS_ENDPOINT, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            if (!res.ok) {
                wkTsToast(false, res.error || 'Upload failed.');
                return;
            }
            wkTsToast(true, 'Attachment uploaded.');
            if (res.notes_file) {
                let link = tr.querySelector('.js-note-link');
                if (!link) {
                    link = document.createElement('a');
                    link.className = 'btn btn-outline-primary btn-sm px-1 py-0 js-note-link';
                    link.target = '_blank';
                    link.title = 'View Attachment';
                    link.style.lineHeight = '22px';
                    link.innerHTML = '<i class="fas fa-file-alt"></i>';
                    inp.closest('div').appendChild(link);
                }
                link.href = res.notes_file.indexOf('uploads/') === 0 ? ('../' + res.notes_file) : ('../uploads/wk_ts_notes/' + res.notes_file);
            }
        });
}

async function wkTsMoveRow(rowId, moveAction) {
    const tr = document.querySelector(`tr[data-row-id="${rowId}"]`);
    if (!tr) return;
    await wkTsSaveRow(tr);
    const fd = new FormData();
    fd.append('action', moveAction);
    fd.append('id', rowId);
    fd.append('remarks', tr.querySelector('[data-field="remarks"]')?.value || '');
    fd.append('uploaded_by', tr.querySelector('[data-field="uploaded_by"]')?.value || '');
    fd.append('uploaded_dt', tr.querySelector('[data-field="uploaded_dt"]')?.value || '');

    fetch(WK_TS_ENDPOINT, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            if (!res.ok) {
                wkTsToast(false, res.error || 'Unable to move job.');
                return;
            }
            wkTsToast(true, res.message || 'Moved.');
            tr.remove();
        });
}

<?php if ($wk_ts_can_delete): ?>
function wkTsDeleteRow(rowId, btn) {
    if (!confirm('Delete this TS job permanently?')) return;
    const fd = new FormData();
    fd.append('action', 'delete_job');
    fd.append('id', rowId);
    fetch(WK_TS_ENDPOINT, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(res => {
            if (!res.ok) {
                wkTsToast(false, res.error || 'Delete failed.');
                return;
            }
            btn.closest('tr')?.remove();
            wkTsToast(true, 'Job deleted.');
        });
}
<?php endif; ?>

function wkTsDownloadSampleCsv() {
    const sample = "WK,Rec. Date,Revised Date,Journal,Article ID,WK PE,Input Pages,Remarks,Notes\r\n" +
                   "W36,30-12-2026,31-12-2026,IJMY,IJMY_101_26,Kavita,28,New source,Sample import row\r\n";
    const blob = new Blob([sample], { type: 'text/csv;charset=utf-8;' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = 'wk_ts_import_template.csv';
    a.click();
}
</script>
