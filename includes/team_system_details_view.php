<?php
/**
 * Shared Team System Details view for Team Leader logins (xml & Team_Lead).
 * Expects $mysqli, session started, and caller's header.php in current directory.
 */
require_once __DIR__ . '/../portal_table_reorder.php';
tapasi_ensure_display_order_column($mysqli, 'tbl_systems_v2');

if (!function_exists('h')) {
    function h($s) {
        return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    }
}
if (!function_exists('cellVal')) {
    function cellVal($v) {
        $v = trim((string)$v);
        return $v !== '' ? h($v) : '<span class="text-muted">—</span>';
    }
}
if (!function_exists('redirect_with')) {
    function redirect_with($params = []) {
        $base = 'team_system_details.php';
        if (!empty($params)) {
            $base .= '?' . http_build_query($params);
        }
        header("Location: $base");
        exit;
    }
}

$tl_uid = (int)($_SESSION['uid'] ?? 0);
$tl_username = trim((string)($_SESSION['username'] ?? ''));
$tl_team_id = 0;
$tl_team_name = '';

if ($tl_uid > 0) {
    $tStmt = $mysqli->prepare("SELECT em.team_id, COALESCE(tm.team_name, '') AS team_name FROM employee_master em LEFT JOIN team_master tm ON em.team_id = tm.team_id WHERE em.employee_id = ? LIMIT 1");
    if ($tStmt) {
        $tStmt->bind_param("i", $tl_uid);
        $tStmt->execute();
        $tRes = $tStmt->get_result()->fetch_assoc();
        if ($tRes) {
            $tl_team_id = (int)($tRes['team_id'] ?? 0);
            $tl_team_name = trim((string)($tRes['team_name'] ?? ''));
        }
        $tStmt->close();
    }
}
if ($tl_team_id === 0 && $tl_username !== '') {
    $tStmt = $mysqli->prepare("SELECT em.team_id, COALESCE(tm.team_name, '') AS team_name FROM employee_master em LEFT JOIN team_master tm ON em.team_id = tm.team_id WHERE em.employee_username = ? LIMIT 1");
    if ($tStmt) {
        $tStmt->bind_param("s", $tl_username);
        $tStmt->execute();
        $tRes = $tStmt->get_result()->fetch_assoc();
        if ($tRes) {
            $tl_team_id = (int)($tRes['team_id'] ?? 0);
            $tl_team_name = trim((string)($tRes['team_name'] ?? ''));
        }
        $tStmt->close();
    }
}

// Fetch members of this TL's team for autocomplete / validation
$teamMembers = [];
$teamMemberMap = [];
if ($tl_team_id > 0) {
    $mStmt = $mysqli->prepare("SELECT employee_username, employee_name FROM employee_master WHERE team_id = ? ORDER BY employee_name ASC");
    if ($mStmt) {
        $mStmt->bind_param("i", $tl_team_id);
        $mStmt->execute();
        $mRes = $mStmt->get_result();
        while ($mr = $mRes->fetch_assoc()) {
            $uname = trim((string)$mr['employee_username']);
            $mname = trim((string)$mr['employee_name']);
            if ($uname !== '') {
                $teamMembers[] = ['username' => $uname, 'name' => $mname];
                $teamMemberMap[strtoupper($uname)] = $mname;
            }
        }
        $mStmt->close();
    }
}

$teamJoinSql = "FROM tbl_systems_v2 s
                INNER JOIN employee_master em ON CONVERT(TRIM(s.id_no) USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(TRIM(em.employee_username) USING utf8mb4) COLLATE utf8mb4_unicode_ci
                LEFT JOIN team_master tm ON em.team_id = tm.team_id";

// ---------------------------------------------------------
// CRUD OPERATIONS (TEAM SCOPED)
// ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    if ($action === 'reorder') {
        tapasi_handle_reorder_post($mysqli, 'tbl_systems_v2', 'id');
    }
    $remoteIp = $_SERVER['REMOTE_ADDR'] ?? '';

    if ($action === 'add' || $action === 'edit') {
        $fields = ['id_no', 'member_name', 'cabin_no', 'system_no', 'os', 'processor', 'ram', 'cpu', 'cpu_no', 'monitor', 'monitor_no', 'keyboard', 'keyboard_no', 'mouse', 'mouse_no', 'remarks'];
        $v = [];
        foreach ($fields as $f) {
            $v[$f] = trim($_POST[$f] ?? '');
        }
        if ($v['id_no'] === '' || !isset($teamMemberMap[strtoupper($v['id_no'])])) {
            redirect_with(['msg' => 'Please enter a valid Employee ID from your team.', 'type' => 'danger']);
        }
        if ($v['member_name'] === '') {
            $v['member_name'] = $teamMemberMap[strtoupper($v['id_no'])];
        }

        if ($action === 'add') {
            $sql = "INSERT INTO tbl_systems_v2 (" . implode(',', $fields) . ", created_at, created_ip) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?, NOW(), ?)";
            $stmt = $mysqli->prepare($sql);
            $stmt->bind_param(str_repeat('s', 16) . 's', ...array_values($v), ...[$remoteIp]);
            $stmt->execute();
            $stmt->close();
        } else {
            $id = (int)($_POST['id'] ?? 0);
            $authStmt = $mysqli->prepare("SELECT s.id $teamJoinSql WHERE s.id = ? AND em.team_id = ? LIMIT 1");
            $authStmt->bind_param("ii", $id, $tl_team_id);
            $authStmt->execute();
            $allowed = $authStmt->get_result()->num_rows > 0;
            $authStmt->close();
            if (!$allowed) {
                redirect_with(['msg' => 'Unauthorized: system record does not belong to your team.', 'type' => 'danger']);
            }
            $sql = "UPDATE tbl_systems_v2 SET id_no=?, member_name=?, cabin_no=?, system_no=?, os=?, processor=?, ram=?, cpu=?, cpu_no=?, monitor=?, monitor_no=?, keyboard=?, keyboard_no=?, mouse=?, mouse_no=?, remarks=?, updated_at=NOW(), updated_ip=? WHERE id=?";
            $stmt = $mysqli->prepare($sql);
            $stmt->bind_param(str_repeat('s', 16) . 'si', ...array_values($v), ...[$remoteIp, $id]);
            $stmt->execute();
            $stmt->close();
        }
        redirect_with(['msg' => 'System saved successfully.', 'type' => 'success']);
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0 && $tl_team_id > 0) {
            $authStmt = $mysqli->prepare("SELECT s.id $teamJoinSql WHERE s.id = ? AND em.team_id = ? LIMIT 1");
            $authStmt->bind_param("ii", $id, $tl_team_id);
            $authStmt->execute();
            $allowed = $authStmt->get_result()->num_rows > 0;
            $authStmt->close();
            if (!$allowed) {
                redirect_with(['msg' => 'Unauthorized: system record does not belong to your team.', 'type' => 'danger']);
            }
            $stmt = $mysqli->prepare("DELETE FROM tbl_systems_v2 WHERE id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $stmt->close();
        }
        redirect_with(['msg' => 'System deleted successfully.', 'type' => 'danger']);
    }
}

// ---------------------------------------------------------
// SUMMARY STATS & FILTER OPTIONS (TEAM SCOPED)
// ---------------------------------------------------------
$stats = [
    'total' => 0,
    'assigned' => 0,
    'cabins' => 0,
    'unassigned' => 0,
];
$cabinsList = [];
$osList = [];

if ($tl_team_id > 0) {
    $stStmt = $mysqli->prepare("
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN TRIM(COALESCE(s.member_name, '')) <> '' THEN 1 ELSE 0 END) AS assigned,
            COUNT(DISTINCT NULLIF(TRIM(s.cabin_no), '')) AS cabins
        $teamJoinSql
        WHERE em.team_id = ?
    ");
    if ($stStmt) {
        $stStmt->bind_param("i", $tl_team_id);
        $stStmt->execute();
        if ($sRow = $stStmt->get_result()->fetch_assoc()) {
            $stats['total'] = (int)$sRow['total'];
            $stats['assigned'] = (int)$sRow['assigned'];
            $stats['cabins'] = (int)$sRow['cabins'];
            $stats['unassigned'] = max(0, $stats['total'] - $stats['assigned']);
        }
        $stStmt->close();
    }

    $cabStmt = $mysqli->prepare("SELECT DISTINCT TRIM(s.cabin_no) AS cabin_no $teamJoinSql WHERE em.team_id = ? AND TRIM(COALESCE(s.cabin_no, '')) <> '' ORDER BY cabin_no ASC");
    if ($cabStmt) {
        $cabStmt->bind_param("i", $tl_team_id);
        $cabStmt->execute();
        $cabRes = $cabStmt->get_result();
        while ($c = $cabRes->fetch_assoc()) {
            $cabinsList[] = $c['cabin_no'];
        }
        $cabStmt->close();
    }

    $osStmt = $mysqli->prepare("SELECT DISTINCT TRIM(s.os) AS os $teamJoinSql WHERE em.team_id = ? AND TRIM(COALESCE(s.os, '')) <> '' ORDER BY os ASC");
    if ($osStmt) {
        $osStmt->bind_param("i", $tl_team_id);
        $osStmt->execute();
        $osRes = $osStmt->get_result();
        while ($o = $osRes->fetch_assoc()) {
            $osList[] = $o['os'];
        }
        $osStmt->close();
    }
}

// ---------------------------------------------------------
// FETCH DATA (TEAM SCOPED)
// ---------------------------------------------------------
$mode = $_GET['mode'] ?? 'view';
$editItem = null;
if ($mode === 'edit') {
    $editId = (int)($_GET['id'] ?? 0);
    $stmt = $mysqli->prepare("SELECT s.* $teamJoinSql WHERE s.id = ? AND em.team_id = ? LIMIT 1");
    $stmt->bind_param("ii", $editId, $tl_team_id);
    $stmt->execute();
    $editItem = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$editItem) {
        redirect_with(['msg' => 'System record not found in your team.', 'type' => 'danger']);
    }
}

$q = trim($_GET['q'] ?? '');
$cabinFilter = trim($_GET['cabin'] ?? '');
$osFilter = trim($_GET['os'] ?? '');

$where = ["em.team_id = ?"];
$types = 'i';
$params = [$tl_team_id];

if ($q !== '') {
    $like = '%' . $q . '%';
    $where[] = "(s.system_no LIKE ? OR s.id_no LIKE ? OR s.member_name LIKE ? OR s.cabin_no LIKE ? OR s.remarks LIKE ? OR tm.team_name LIKE ?)";
    $types .= 'ssssss';
    array_push($params, $like, $like, $like, $like, $like, $like);
}
if ($cabinFilter !== '') {
    $where[] = "TRIM(s.cabin_no) = ?";
    $types .= 's';
    $params[] = $cabinFilter;
}
if ($osFilter !== '') {
    $where[] = "TRIM(s.os) = ?";
    $types .= 's';
    $params[] = $osFilter;
}

$sql = "SELECT s.*, tm.team_name $teamJoinSql WHERE " . implode(" AND ", $where) . " ORDER BY (s.display_order IS NULL) ASC, s.display_order ASC, s.id DESC";
$stmt = $mysqli->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$data = $stmt->get_result();
$filteredCount = $data ? $data->num_rows : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Team System Details</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../custom_style.css?v=<?= file_exists(__DIR__ . '/../custom_style.css') ? filemtime(__DIR__ . '/../custom_style.css') : 1 ?>">
    <style>
        body {
            background: #f4f6f9;
            font-family: 'Inter', 'Segoe UI', system-ui, -apple-system, sans-serif;
        }
        .main-content {
            padding: 22px 26px;
            margin-top: 70px;
        }
        .page-title-container {
            background: linear-gradient(135deg, #5d666e 0%, #6c757d 100%) !important;
            color: #fff !important;
            padding: 16px 22px !important;
            border-radius: 14px !important;
            margin-bottom: 20px !important;
            display: flex !important;
            flex-wrap: wrap;
            justify-content: space-between !important;
            align-items: center !important;
            gap: 12px;
            box-shadow: 0 4px 14px rgba(108, 117, 125, 0.22);
        }
        .page-hero-title {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .page-hero-icon {
            width: 42px;
            height: 42px;
            border-radius: 11px;
            background: rgba(255, 255, 255, 0.16);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            color: #fff;
        }
        .page-hero-title h4 {
            margin: 0;
            font-weight: 700;
            font-size: 1.15rem;
            color: #fff;
        }
        .page-hero-title p {
            margin: 2px 0 0;
            font-size: 0.8rem;
            color: rgba(255, 255, 255, 0.82);
        }
        .btn-import-excel {
            background: #fff !important;
            color: #198754 !important;
            border: 1px solid #d1e7dd !important;
            font-weight: 600;
        }
        .btn-import-excel:hover {
            background: #f0fdf4 !important;
            color: #166534 !important;
        }
        html body .sys-kpi-grid .sys-kpi-card.kpi-blue {
            background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%) !important;
            border-color: #bfdbfe !important;
        }
        html body .sys-kpi-grid .sys-kpi-card.kpi-green {
            background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%) !important;
            border-color: #a7f3d0 !important;
        }
        html body .sys-kpi-grid .sys-kpi-card.kpi-amber {
            background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%) !important;
            border-color: #fde68a !important;
        }
        html body .sys-kpi-grid .sys-kpi-card.kpi-purple {
            background: linear-gradient(135deg, #f5f3ff 0%, #ede9fe 100%) !important;
            border-color: #ddd6fe !important;
        }
        .surface-card {
            background: #fff;
            border: 1px solid #e9ecef;
            border-radius: 14px;
            box-shadow: 0 3px 14px rgba(15, 23, 42, 0.04);
            overflow: hidden;
        }
        .surface-card-header {
            background: #6c757d;
            color: #fff;
            padding: 12px 18px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-weight: 600;
            font-size: 0.95rem;
        }
        .count-pill {
            background: #fff;
            color: #334155;
            font-size: 0.75rem;
            font-weight: 700;
            padding: 4px 12px;
            border-radius: 999px;
        }
        .filter-card {
            background: #fff;
            border: 1px solid #e9ecef;
            border-radius: 12px;
            padding: 12px 16px;
            margin-bottom: 18px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.03);
        }
        .search-input-wrap {
            position: relative;
        }
        .search-input-wrap i {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            font-size: 0.85rem;
        }
        .search-input-wrap input {
            padding-left: 34px;
        }
        .inventory-table-wrap {
            max-height: 66vh;
            overflow: auto;
        }
        .inventory-table {
            width: 100%;
            font-size: 12px;
            margin-bottom: 0;
            border-collapse: separate;
            border-spacing: 0;
        }
        html body table.inventory-table thead {
            position: static !important;
        }
        html body table.inventory-table thead th {
            background-color: #6c757d !important;
            color: #fff !important;
            white-space: nowrap;
            text-transform: uppercase;
            font-size: 10.5px;
            font-weight: 700;
            letter-spacing: 0.4px;
            padding: 10px 8px;
            border-bottom: 1px solid #5a6268;
            position: sticky !important;
            top: 0 !important;
            z-index: 100 !important;
        }
        .inventory-table tbody td {
            padding: 8px 8px;
            vertical-align: middle;
            border-bottom: 1px solid #eef2f6;
            background: #fff;
            color: #334155;
        }
        .inventory-table tbody tr:hover td {
            background-color: #f8fafc;
        }
        .col-nowrap { white-space: nowrap; }
        .col-member { min-width: 135px; font-weight: 500; color: #1e293b; }
        .col-remarks { min-width: 150px; max-width: 220px; font-size: 11.5px; color: #475569; }
        html body table.inventory-table thead th.sticky-id {
            position: sticky !important; left: 0 !important; top: 0 !important; z-index: 120 !important;
            box-shadow: 4px 0 8px rgba(0, 0, 0, 0.12) !important;
        }
        html body table.inventory-table tbody td.sticky-id {
            position: sticky !important; left: 0 !important; z-index: 10 !important;
            background: #fff !important; box-shadow: 4px 0 8px rgba(15, 23, 42, 0.05) !important;
        }
        html body table.inventory-table tbody tr:hover td.sticky-id { background: #f8fafc !important; }
        html body table.inventory-table thead th.sticky-actions {
            position: sticky !important; right: 0 !important; top: 0 !important; z-index: 120 !important;
            box-shadow: -4px 0 8px rgba(0, 0, 0, 0.12) !important;
        }
        html body table.inventory-table tbody td.sticky-actions {
            position: sticky !important; right: 0 !important; z-index: 10 !important;
            background: #fff !important; box-shadow: -4px 0 8px rgba(15, 23, 42, 0.05) !important;
        }
        html body table.inventory-table tbody tr:hover td.sticky-actions { background: #f8fafc !important; }
        .badge-id { background: #f1f5f9; color: #334155; border: 1px solid #e2e8f0; font-weight: 600; font-size: 11.5px; padding: 3px 8px; border-radius: 6px; display: inline-block; }
        .badge-sys { background: #e0f2fe; color: #0369a1; font-weight: 700; font-size: 12px; padding: 3px 9px; border-radius: 6px; display: inline-block; }
        .badge-cabin { background: #fef3c7; color: #92400e; font-weight: 600; font-size: 11.5px; padding: 2px 8px; border-radius: 6px; display: inline-block; }
        .badge-ram { background: #dcfce7; color: #166534; font-weight: 600; font-size: 11.5px; padding: 2px 8px; border-radius: 6px; display: inline-block; }
        .btn-action-icon {
            display: inline-flex; align-items: center; justify-content: center;
            width: 30px; height: 30px; border-radius: 7px; border: 1px solid transparent;
            background: transparent; transition: all 0.16s ease; text-decoration: none;
        }
        .btn-action-icon.edit { color: #0d6efd; background: rgba(13, 110, 253, 0.08); }
        .btn-action-icon.edit:hover { background: #0d6efd; color: #fff; transform: translateY(-1px); }
        .btn-action-icon.delete { color: #dc3545; background: rgba(220, 53, 69, 0.08); }
        .btn-action-icon.delete:hover { background: #dc3545; color: #fff; transform: translateY(-1px); }
        .form-section-title {
            font-size: 0.8rem; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px;
            color: #475569; padding-bottom: 6px; border-bottom: 1px solid #e2e8f0; margin-top: 8px; margin-bottom: 2px;
        }
    </style>
</head>
<body>
    <?php require 'header.php'; ?>

    <div class="main-content container-fluid">
        <?php if (!empty($_GET['msg'])): ?>
            <div class="alert alert-<?= h($_GET['type'] ?? 'info') ?> alert-dismissible fade show shadow-sm">
                <?= h($_GET['msg']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if ($mode === 'add' || $mode === 'edit'): ?>
            <div class="page-title-container">
                <div class="page-hero-title">
                    <span class="page-hero-icon"><i class="fas fa-desktop"></i></span>
                    <div>
                        <h4><?= $mode === 'edit' ? 'Edit System Record' : 'Add New System' ?></h4>
                        <p>Team: <?= h($tl_team_name ?: ('Team ' . $tl_team_id)) ?></p>
                    </div>
                </div>
                <a href="team_system_details.php" class="btn btn-light btn-sm fw-semibold">
                    <i class="fas fa-arrow-left me-1"></i> Back to Inventory
                </a>
            </div>

            <div class="surface-card">
                <div class="surface-card-header">
                    <span><i class="fas fa-sliders-h me-2"></i><?= $mode === 'edit' ? 'Update Hardware & Assignment Details' : 'New System Details' ?></span>
                </div>
                <div class="card-body p-4">
                    <form method="post" class="row g-3">
                        <input type="hidden" name="action" value="<?= h($mode) ?>">
                        <?php if ($editItem): ?>
                            <input type="hidden" name="id" value="<?= (int)$editItem['id'] ?>">
                        <?php endif; ?>

                        <div class="col-12">
                            <div class="form-section-title"><i class="fas fa-user-tag me-1 text-primary"></i> Assignment &amp; Location</div>
                        </div>
                        <datalist id="teamMembersList">
                            <?php foreach ($teamMembers as $tmItem): ?>
                                <option value="<?= h($tmItem['username']) ?>"><?= h($tmItem['name']) ?></option>
                            <?php endforeach; ?>
                        </datalist>
                        <?php
                        $assignFields = [
                            'id_no' => 'ID No',
                            'member_name' => 'Member Name',
                            'cabin_no' => 'Cabin No',
                            'system_no' => 'System No'
                        ];
                        foreach ($assignFields as $name => $label): ?>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold text-secondary"><?= h($label) ?></label>
                                <input type="text"
                                       name="<?= h($name) ?>"
                                       id="field_<?= h($name) ?>"
                                       class="form-control form-control-sm"
                                       value="<?= h($editItem[$name] ?? '') ?>"
                                       <?= $name === 'id_no' ? 'list="teamMembersList" required' : '' ?>
                                       <?= $name === 'system_no' ? 'required' : '' ?>>
                            </div>
                        <?php endforeach; ?>

                        <div class="col-12">
                            <div class="form-section-title"><i class="fas fa-microchip me-1 text-success"></i> Core Specifications</div>
                        </div>
                        <?php
                        $specFields = ['os' => 'Operating System', 'processor' => 'Processor', 'ram' => 'RAM'];
                        foreach ($specFields as $name => $label): ?>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold text-secondary"><?= h($label) ?></label>
                                <input type="text" name="<?= h($name) ?>" class="form-control form-control-sm" value="<?= h($editItem[$name] ?? '') ?>">
                            </div>
                        <?php endforeach; ?>

                        <div class="col-12">
                            <div class="form-section-title"><i class="fas fa-keyboard me-1 text-info"></i> Peripherals &amp; Serial Numbers</div>
                        </div>
                        <?php
                        $peripheralFields = [
                            'cpu' => 'CPU Model', 'cpu_no' => 'CPU No',
                            'monitor' => 'Monitor Model', 'monitor_no' => 'Monitor No',
                            'keyboard' => 'Keyboard Model', 'keyboard_no' => 'Keyboard No',
                            'mouse' => 'Mouse Model', 'mouse_no' => 'Mouse No'
                        ];
                        foreach ($peripheralFields as $name => $label): ?>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold text-secondary"><?= h($label) ?></label>
                                <input type="text" name="<?= h($name) ?>" class="form-control form-control-sm" value="<?= h($editItem[$name] ?? '') ?>">
                            </div>
                        <?php endforeach; ?>

                        <div class="col-12">
                            <div class="form-section-title"><i class="fas fa-sticky-note me-1 text-warning"></i> Remarks</div>
                        </div>
                        <div class="col-12">
                            <textarea name="remarks" rows="2" class="form-control form-control-sm" placeholder="Optional hardware notes, movement history, or remarks..."><?= h($editItem['remarks'] ?? '') ?></textarea>
                        </div>

                        <div class="col-12 mt-4 d-flex gap-2">
                            <button type="submit" class="btn btn-primary btn-sm px-4">
                                <i class="fas fa-save me-1"></i> Save System
                            </button>
                            <a href="team_system_details.php" class="btn btn-outline-secondary btn-sm px-3">Cancel</a>
                        </div>
                    </form>
                </div>
            </div>
        <?php else: ?>
            <div class="page-title-container">
                <div class="page-hero-title">
                    <span class="page-hero-icon"><i class="fas fa-desktop"></i></span>
                    <div>
                        <h4>Team System Details<?= $tl_team_name !== '' ? ' - ' . h($tl_team_name) : '' ?></h4>
                        <p>Workstation hardware, peripherals, and employee system assignments for your team</p>
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <a href="team_system_details.php?mode=add" class="btn btn-primary btn-sm fw-semibold shadow-sm">
                        <i class="fas fa-plus me-1"></i> Add System
                    </a>
                </div>
            </div>

            <div class="sys-kpi-grid">
                <div class="sys-kpi-card kpi-blue" style="--kpi-accent: #2563eb; --kpi-accent-end: #1d4ed8;">
                    <div class="sys-kpi-icon"><i class="fas fa-desktop"></i></div>
                    <div class="sys-kpi-body">
                        <div class="sys-kpi-label">Total Systems</div>
                        <div class="sys-kpi-value"><?= $stats['total'] ?></div>
                        <div class="sys-kpi-sub">Team workstations</div>
                    </div>
                </div>
                <div class="sys-kpi-card kpi-green" style="--kpi-accent: #10b981; --kpi-accent-end: #059669;">
                    <div class="sys-kpi-icon"><i class="fas fa-user-check"></i></div>
                    <div class="sys-kpi-body">
                        <div class="sys-kpi-label">Assigned Systems</div>
                        <div class="sys-kpi-value"><?= $stats['assigned'] ?></div>
                        <div class="sys-kpi-sub">Allocated to members</div>
                    </div>
                </div>
                <div class="sys-kpi-card kpi-amber" style="--kpi-accent: #f59e0b; --kpi-accent-end: #d97706;">
                    <div class="sys-kpi-icon"><i class="fas fa-door-open"></i></div>
                    <div class="sys-kpi-body">
                        <div class="sys-kpi-label">Active Cabins</div>
                        <div class="sys-kpi-value"><?= $stats['cabins'] ?></div>
                        <div class="sys-kpi-sub">Distinct work cabins</div>
                    </div>
                </div>
                <div class="sys-kpi-card kpi-purple" style="--kpi-accent: #7c3aed; --kpi-accent-end: #6d28d9;">
                    <div class="sys-kpi-icon"><i class="fas fa-box-open"></i></div>
                    <div class="sys-kpi-body">
                        <div class="sys-kpi-label">Unassigned</div>
                        <div class="sys-kpi-value"><?= $stats['unassigned'] ?></div>
                        <div class="sys-kpi-sub">Available / spare units</div>
                    </div>
                </div>
            </div>

            <div class="filter-card">
                <form method="get" class="row g-2 align-items-center">
                    <div class="col-md-4">
                        <div class="search-input-wrap">
                            <i class="fas fa-search"></i>
                            <input type="text" name="q" class="form-control form-control-sm" placeholder="Search system no, ID, member, cabin, or remarks..." value="<?= h($q) ?>">
                        </div>
                    </div>
                    <div class="col-6 col-md-2">
                        <select name="cabin" class="form-select form-select-sm">
                            <option value="">All Cabins</option>
                            <?php foreach ($cabinsList as $c): ?>
                                <option value="<?= h($c) ?>" <?= $cabinFilter === $c ? 'selected' : '' ?>>Cabin <?= h($c) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <select name="os" class="form-select form-select-sm">
                            <option value="">All OS</option>
                            <?php foreach ($osList as $o): ?>
                                <option value="<?= h($o) ?>" <?= $osFilter === $o ? 'selected' : '' ?>><?= h($o) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-auto d-flex align-items-center gap-2">
                        <button type="submit" class="btn btn-primary btn-sm text-nowrap">
                            <i class="fas fa-filter me-1"></i> Apply Filters
                        </button>
                        <a href="team_system_details.php" class="btn btn-outline-secondary btn-sm text-nowrap">
                            <i class="fas fa-undo me-1"></i> Reset
                        </a>
                    </div>
                </form>
            </div>

            <div class="surface-card">
                <div class="surface-card-header">
                    <span><i class="fas fa-list me-2"></i>Team Systems</span>
                    <span class="count-pill">Showing <?= $filteredCount ?> of <?= $stats['total'] ?></span>
                </div>
                <div class="inventory-table-wrap">
                    <table class="table inventory-table align-middle" id="systemInventoryTable">
                        <thead>
                            <tr>
                                <th>S.No</th>
                                <th class="sticky-id">Emp ID</th>
                                <th>Employee Name</th>
                                <th>Team</th>
                                <th>Cabin</th>
                                <th>System No</th>
                                <th>OS</th>
                                <th>Processor</th>
                                <th>RAM</th>
                                <th>CPU</th>
                                <th>CPU No</th>
                                <th>Monitor</th>
                                <th>Monitor No</th>
                                <th>Keyboard</th>
                                <th>Keyboard No</th>
                                <th>Mouse</th>
                                <th>Mouse No</th>
                                <th>Remarks</th>
                                <th class="text-center sticky-actions">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($data && $data->num_rows > 0): $sno = 0; ?>
                                <?php while ($row = $data->fetch_assoc()): $sno++; ?>
                                <tr data-id="<?= (int)$row['id'] ?>" draggable="true" class="reorder-row">
                                    <td class="col-nowrap text-muted fw-semibold sno-cell"><span class="drag-handle" title="Drag to reorder"><i class="fas fa-grip-vertical"></i></span><span class="sno-num"><?= $sno ?></span></td>
                                    <td class="col-nowrap sticky-id">
                                        <?= trim((string)$row['id_no']) !== '' ? '<span class="badge-id">' . h($row['id_no']) . '</span>' : '<span class="text-muted">—</span>' ?>
                                    </td>
                                    <td class="col-member"><?= cellVal($row['member_name']) ?></td>
                                    <td class="col-nowrap">
                                        <?= trim((string)($row['team_name'] ?? '')) !== '' ? '<span class="badge bg-light text-dark border">' . h($row['team_name']) . '</span>' : '<span class="text-muted">—</span>' ?>
                                    </td>
                                    <td class="col-nowrap">
                                        <?= trim((string)$row['cabin_no']) !== '' ? '<span class="badge-cabin">' . h($row['cabin_no']) . '</span>' : '<span class="text-muted">—</span>' ?>
                                    </td>
                                    <td class="col-nowrap">
                                        <?= trim((string)$row['system_no']) !== '' ? '<span class="badge-sys">' . h($row['system_no']) . '</span>' : '<span class="text-muted">—</span>' ?>
                                    </td>
                                    <td class="col-nowrap"><?= cellVal($row['os']) ?></td>
                                    <td class="col-nowrap"><?= cellVal($row['processor']) ?></td>
                                    <td class="col-nowrap">
                                        <?= trim((string)$row['ram']) !== '' ? '<span class="badge-ram">' . h($row['ram']) . '</span>' : '<span class="text-muted">—</span>' ?>
                                    </td>
                                    <td class="col-nowrap"><?= cellVal($row['cpu']) ?></td>
                                    <td class="col-nowrap"><?= cellVal($row['cpu_no']) ?></td>
                                    <td class="col-nowrap"><?= cellVal($row['monitor']) ?></td>
                                    <td class="col-nowrap"><?= cellVal($row['monitor_no']) ?></td>
                                    <td class="col-nowrap"><?= cellVal($row['keyboard']) ?></td>
                                    <td class="col-nowrap"><?= cellVal($row['keyboard_no']) ?></td>
                                    <td class="col-nowrap"><?= cellVal($row['mouse']) ?></td>
                                    <td class="col-nowrap"><?= cellVal($row['mouse_no']) ?></td>
                                    <td class="col-remarks"><?= cellVal($row['remarks']) ?></td>
                                    <td class="text-center col-nowrap sticky-actions">
                                        <div class="d-flex justify-content-center gap-1">
                                            <a href="team_system_details.php?mode=edit&id=<?= (int)$row['id'] ?>" class="btn-action-icon edit" title="Edit">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <form method="post" onsubmit="return confirm('Delete this system?')" style="display:inline;">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                                <button type="submit" class="btn-action-icon delete" title="Delete">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="19" class="text-center text-muted py-5">
                                        <i class="fas fa-desktop fa-2x mb-2 d-block opacity-50"></i>
                                        No team systems matched your filter criteria.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    const teamMemberNames = <?= json_encode($teamMemberMap) ?>;
    const idNoInput = document.getElementById('field_id_no');
    const memberNameInput = document.getElementById('field_member_name');
    if (idNoInput && memberNameInput) {
        idNoInput.addEventListener('change', function() {
            const key = this.value.trim().toUpperCase();
            if (teamMemberNames[key] && memberNameInput.value.trim() === '') {
                memberNameInput.value = teamMemberNames[key];
            }
        });
    }
    </script>
<?php tapasi_render_drag_drop_table('#systemInventoryTable', 'team_system_details.php'); ?>
</body>
</html>
