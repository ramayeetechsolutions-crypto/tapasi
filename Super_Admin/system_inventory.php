<?php
require 'db.php';
require_once __DIR__ . '/../includes/master_excel_helper.php';
require_once __DIR__ . '/../portal_table_reorder.php';
tapasi_ensure_display_order_column($mysqli, 'tbl_systems_v2');
ini_set('display_errors', 1);
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check login
if (!isset($_SESSION['uid'])) {
    header("Location: ../index.php");
    exit;
}

// Helper functions
function h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function cellVal($v) {
    $v = trim((string)$v);
    return $v !== '' ? h($v) : '<span class="text-muted">—</span>';
}

function redirect_with($params = []) {
    $base = 'system_inventory.php';
    if (!empty($params)) {
        $base .= '?' . http_build_query($params);
    }
    header("Location: $base");
    exit;
}

if (isset($_GET['export_excel'])) {
    $rows = [];
    $res = $mysqli->query("SELECT id_no, member_name, team, system_no, cabin_no, cpu, monitor, keyboard, mouse, headset, status FROM tbl_systems_v2 ORDER BY display_order ASC, id DESC");
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $rows[] = [$r['id_no'], $r['member_name'], $r['team'], $r['system_no'], $r['cabin_no'], $r['cpu'], $r['monitor'], $r['keyboard'], $r['mouse'], $r['headset'], $r['status']];
        }
    }
    tapasi_output_excel_xls('team_system_details_' . date('Ymd') . '.xls', ['ID No', 'Member Name', 'Team', 'System No', 'Cabin No', 'CPU', 'Monitor', 'Keyboard', 'Mouse', 'Headset', 'Status'], $rows);
}

// ---------------------------------------------------------
// HANDLE IMPORT LOGIC (XLSX)
// ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'import_excel') {
    if (isset($_FILES['excel_file']) && $_FILES['excel_file']['error'] === 0) {
        $libPath = __DIR__ . '/../simplexlsx-master/src/SimpleXLSX.php';
        if (!file_exists($libPath)) {
            redirect_with(['msg' => 'Excel import library not found', 'type' => 'danger']);
        }

        require_once $libPath;
        $xlsx = \Shuchkin\SimpleXLSX::parse($_FILES['excel_file']['tmp_name']);

        if ($xlsx) {
            $rows = $xlsx->rows();
            $imp = 0;
            $upd = 0;
            $remoteIp = $_SERVER['REMOTE_ADDR'] ?? '';

            foreach ($rows as $k => $r) {
                if ($k === 0) continue; // Skip Header row

                $id_no       = trim($r[0] ?? '');
                $member_name = trim($r[1] ?? '');
                $cabin_no    = trim($r[2] ?? '');
                $system_no   = trim($r[3] ?? '');
                $os          = trim($r[4] ?? '');
                $processor   = trim($r[5] ?? '');
                $ram         = trim($r[6] ?? '');
                $cpu         = trim($r[7] ?? '');
                $cpu_no      = trim($r[8] ?? '');
                $monitor     = trim($r[9] ?? '');
                $monitor_no  = trim($r[10] ?? '');
                $keyboard    = trim($r[11] ?? '');
                $keyboard_no = trim($r[12] ?? '');
                $mouse       = trim($r[13] ?? '');
                $mouse_no    = trim($r[14] ?? '');
                $remarks     = trim($r[15] ?? '');

                if ($system_no === '') continue;

                // Check if system exists
                $check = $mysqli->prepare("SELECT id FROM tbl_systems_v2 WHERE system_no = ?");
                $check->bind_param("s", $system_no);
                $check->execute();
                $exists = $check->get_result()->num_rows > 0;
                $check->close();

                if ($exists) {
                    $sql = "UPDATE tbl_systems_v2 SET id_no=?, member_name=?, cabin_no=?, os=?, processor=?, ram=?, cpu=?, cpu_no=?, monitor=?, monitor_no=?, keyboard=?, keyboard_no=?, mouse=?, mouse_no=?, remarks=?, updated_at=NOW(), updated_ip=? WHERE system_no=?";
                    $stmt = $mysqli->prepare($sql);
                    $stmt->bind_param("sssssssssssssssss", $id_no, $member_name, $cabin_no, $os, $processor, $ram, $cpu, $cpu_no, $monitor, $monitor_no, $keyboard, $keyboard_no, $mouse, $mouse_no, $remarks, $remoteIp, $system_no);
                    $stmt->execute();
                    $stmt->close();
                    $upd++;
                } else {
                    $sql = "INSERT INTO tbl_systems_v2 (id_no, member_name, cabin_no, system_no, os, processor, ram, cpu, cpu_no, monitor, monitor_no, keyboard, keyboard_no, mouse, mouse_no, remarks, created_at, created_ip) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?, NOW(), ?)";
                    $stmt = $mysqli->prepare($sql);
                    $stmt->bind_param("sssssssssssssssss", $id_no, $member_name, $cabin_no, $system_no, $os, $processor, $ram, $cpu, $cpu_no, $monitor, $monitor_no, $keyboard, $keyboard_no, $mouse, $mouse_no, $remarks, $remoteIp);
                    $stmt->execute();
                    $stmt->close();
                    $imp++;
                }
            }
            redirect_with(['msg' => "Import completed: $imp added, $upd updated.", 'type' => 'success']);
        } else {
            redirect_with(['msg' => 'Failed to parse Excel file.', 'type' => 'danger']);
        }
    }
}

// ---------------------------------------------------------
// CRUD OPERATIONS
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

        if ($action === 'add') {
            $sql = "INSERT INTO tbl_systems_v2 (" . implode(',', $fields) . ", created_at, created_ip) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?, NOW(), ?)";
            $stmt = $mysqli->prepare($sql);
            $stmt->bind_param(str_repeat('s', 16) . 's', ...array_values($v), ...[$remoteIp]);
        } else {
            $id = (int)($_POST['id'] ?? 0);
            $sql = "UPDATE tbl_systems_v2 SET id_no=?, member_name=?, cabin_no=?, system_no=?, os=?, processor=?, ram=?, cpu=?, cpu_no=?, monitor=?, monitor_no=?, keyboard=?, keyboard_no=?, mouse=?, mouse_no=?, remarks=?, updated_at=NOW(), updated_ip=? WHERE id=?";
            $stmt = $mysqli->prepare($sql);
            $stmt->bind_param(str_repeat('s', 16) . 'si', ...array_values($v), ...[$remoteIp, $id]);
        }
        $stmt->execute();
        $stmt->close();
        redirect_with(['msg' => 'System saved successfully.', 'type' => 'success']);
    }

    if ($action === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $mysqli->prepare("DELETE FROM tbl_systems_v2 WHERE id = ?");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $stmt->close();
        }
        redirect_with(['msg' => 'System deleted successfully.', 'type' => 'danger']);
    }
}

// ---------------------------------------------------------
// SUMMARY STATS & FILTER OPTIONS
// ---------------------------------------------------------
$stats = [
    'total' => 0,
    'assigned' => 0,
    'cabins' => 0,
    'unassigned' => 0,
];
$statsRes = $mysqli->query("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN TRIM(COALESCE(member_name, '')) <> '' THEN 1 ELSE 0 END) AS assigned,
        COUNT(DISTINCT NULLIF(TRIM(cabin_no), '')) AS cabins
    FROM tbl_systems_v2
");
if ($statsRes && $sRow = $statsRes->fetch_assoc()) {
    $stats['total'] = (int)$sRow['total'];
    $stats['assigned'] = (int)$sRow['assigned'];
    $stats['cabins'] = (int)$sRow['cabins'];
    $stats['unassigned'] = max(0, $stats['total'] - $stats['assigned']);
}

$cabinsList = [];
$cabRes = $mysqli->query("SELECT DISTINCT TRIM(cabin_no) AS cabin_no FROM tbl_systems_v2 WHERE TRIM(COALESCE(cabin_no, '')) <> '' ORDER BY cabin_no ASC");
if ($cabRes) {
    while ($c = $cabRes->fetch_assoc()) {
        $cabinsList[] = $c['cabin_no'];
    }
}

$osList = [];
$osRes = $mysqli->query("SELECT DISTINCT TRIM(os) AS os FROM tbl_systems_v2 WHERE TRIM(COALESCE(os, '')) <> '' ORDER BY os ASC");
if ($osRes) {
    while ($o = $osRes->fetch_assoc()) {
        $osList[] = $o['os'];
    }
}

// ---------------------------------------------------------
// FETCH DATA
// ---------------------------------------------------------
$mode = $_GET['mode'] ?? 'view';
$editItem = null;
if ($mode === 'edit') {
    $editId = (int)($_GET['id'] ?? 0);
    $stmt = $mysqli->prepare("SELECT * FROM tbl_systems_v2 WHERE id = ?");
    $stmt->bind_param("i", $editId);
    $stmt->execute();
    $editItem = $stmt->get_result()->fetch_assoc();
    $stmt->close();
}

$teamsList = [];
$teamRes = $mysqli->query("SELECT team_id, team_name FROM team_master WHERE status = 'Active' ORDER BY team_name ASC");
if ($teamRes) {
    while ($tr = $teamRes->fetch_assoc()) {
        $teamsList[] = $tr;
    }
}

$q = trim($_GET['q'] ?? '');
$teamFilter = isset($_GET['team_id']) && $_GET['team_id'] !== '' ? (int)$_GET['team_id'] : '';
$cabinFilter = trim($_GET['cabin'] ?? '');
$osFilter = trim($_GET['os'] ?? '');

$where = [];
$types = '';
$params = [];

if ($q !== '') {
    $like = '%' . $q . '%';
    $where[] = "(s.system_no LIKE ? OR s.id_no LIKE ? OR s.member_name LIKE ? OR s.cabin_no LIKE ? OR s.remarks LIKE ? OR tm.team_name LIKE ?)";
    $types .= 'ssssss';
    array_push($params, $like, $like, $like, $like, $like, $like);
}
if ($teamFilter !== '') {
    $where[] = "em.team_id = ?";
    $types .= 'i';
    $params[] = $teamFilter;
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

$sql = "SELECT s.*, tm.team_name
        FROM tbl_systems_v2 s
        LEFT JOIN employee_master em ON CONVERT(TRIM(s.id_no) USING utf8mb4) COLLATE utf8mb4_unicode_ci = CONVERT(TRIM(em.employee_username) USING utf8mb4) COLLATE utf8mb4_unicode_ci
        LEFT JOIN team_master tm ON em.team_id = tm.team_id";
if (!empty($where)) {
    $sql .= " WHERE " . implode(" AND ", $where);
}
$sql .= " ORDER BY (s.display_order IS NULL) ASC, s.display_order ASC, s.id DESC";

if (!empty($params)) {
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $data = $stmt->get_result();
} else {
    $data = $mysqli->query($sql);
}
$filteredCount = $data ? $data->num_rows : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Team System Details - Super Admin</title>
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

        /* Header Banner */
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
            border-radius: 10px;
            background: rgba(255, 255, 255, 0.16);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            color: #fff !important;
        }
        .page-title-container h4 {
            margin: 0;
            font-size: 1.25rem;
            font-weight: 700;
            color: #fff !important;
        }
        .page-title-container p {
            margin: 2px 0 0;
            font-size: 0.82rem;
            color: rgba(255, 255, 255, 0.85) !important;
        }
        .btn-import-excel {
            background: #ffffff !important;
            color: #15803d !important;
            border: 1px solid rgba(255, 255, 255, 0.85) !important;
            font-weight: 600;
        }
        .btn-import-excel:hover {
            background: #f0fdf4 !important;
            color: #166534 !important;
        }

        /* Tinted KPI Card Backgrounds */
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

        /* Surface Cards */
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

        /* Filter Bar */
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

        /* Inventory Table */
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
        .col-nowrap {
            white-space: nowrap;
        }
        .col-member {
            min-width: 135px;
            font-weight: 500;
            color: #1e293b;
        }
        .col-remarks {
            min-width: 150px;
            max-width: 220px;
            font-size: 11.5px;
            color: #475569;
        }

        /* Sticky Left ID Column */
        html body table.inventory-table thead th.sticky-id {
            position: sticky !important;
            left: 0 !important;
            top: 0 !important;
            z-index: 120 !important;
            box-shadow: 4px 0 8px rgba(0, 0, 0, 0.12) !important;
        }
        html body table.inventory-table tbody td.sticky-id {
            position: sticky !important;
            left: 0 !important;
            z-index: 10 !important;
            background: #fff !important;
            box-shadow: 4px 0 8px rgba(15, 23, 42, 0.05) !important;
        }
        html body table.inventory-table tbody tr:hover td.sticky-id {
            background: #f8fafc !important;
        }

        /* Sticky Right Actions Column */
        html body table.inventory-table thead th.sticky-actions {
            position: sticky !important;
            right: 0 !important;
            top: 0 !important;
            z-index: 120 !important;
            box-shadow: -4px 0 8px rgba(0, 0, 0, 0.12) !important;
        }
        html body table.inventory-table tbody td.sticky-actions {
            position: sticky !important;
            right: 0 !important;
            z-index: 10 !important;
            background: #fff !important;
            box-shadow: -4px 0 8px rgba(15, 23, 42, 0.05) !important;
        }
        html body table.inventory-table tbody tr:hover td.sticky-actions {
            background: #f8fafc !important;
        }

        /* Data Badges */
        .badge-id {
            background: #f1f5f9;
            color: #334155;
            border: 1px solid #e2e8f0;
            font-weight: 600;
            font-size: 11.5px;
            padding: 3px 8px;
            border-radius: 6px;
            display: inline-block;
        }
        .badge-sys {
            background: #e0f2fe;
            color: #0369a1;
            font-weight: 700;
            font-size: 12px;
            padding: 3px 9px;
            border-radius: 6px;
            display: inline-block;
        }
        .badge-cabin {
            background: #fef3c7;
            color: #92400e;
            font-weight: 600;
            font-size: 11.5px;
            padding: 2px 8px;
            border-radius: 6px;
            display: inline-block;
        }
        .badge-ram {
            background: #dcfce7;
            color: #166534;
            font-weight: 600;
            font-size: 11.5px;
            padding: 2px 8px;
            border-radius: 6px;
            display: inline-block;
        }

        /* Action Buttons */
        .btn-action-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 30px;
            height: 30px;
            border-radius: 7px;
            border: 1px solid transparent;
            background: transparent;
            transition: all 0.16s ease;
            text-decoration: none;
        }
        .btn-action-icon.edit {
            color: #0d6efd;
            background: rgba(13, 110, 253, 0.08);
        }
        .btn-action-icon.edit:hover {
            background: #0d6efd;
            color: #fff;
            transform: translateY(-1px);
        }
        .btn-action-icon.delete {
            color: #dc3545;
            background: rgba(220, 53, 69, 0.08);
        }
        .btn-action-icon.delete:hover {
            background: #dc3545;
            color: #fff;
            transform: translateY(-1px);
        }

        /* Form Section Headings */
        .form-section-title {
            font-size: 0.8rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #475569;
            padding-bottom: 6px;
            border-bottom: 1px solid #e2e8f0;
            margin-top: 8px;
            margin-bottom: 2px;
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
                        <p>Changes sync directly with System Inventory across logins</p>
                    </div>
                </div>
                <a href="system_inventory.php" class="btn btn-light btn-sm fw-semibold">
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
                                <input type="text" name="<?= h($name) ?>" class="form-control form-control-sm" value="<?= h($editItem[$name] ?? '') ?>" <?= $name === 'system_no' ? 'required' : '' ?>>
                            </div>
                        <?php endforeach; ?>

                        <div class="col-12">
                            <div class="form-section-title"><i class="fas fa-microchip me-1 text-success"></i> Core Specifications</div>
                        </div>
                        <?php
                        $specFields = [
                            'os' => 'Operating System',
                            'processor' => 'Processor',
                            'ram' => 'RAM'
                        ];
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
                            'cpu' => 'CPU Model',
                            'cpu_no' => 'CPU No',
                            'monitor' => 'Monitor Model',
                            'monitor_no' => 'Monitor No',
                            'keyboard' => 'Keyboard Model',
                            'keyboard_no' => 'Keyboard No',
                            'mouse' => 'Mouse Model',
                            'mouse_no' => 'Mouse No'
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
                            <a href="system_inventory.php" class="btn btn-outline-secondary btn-sm px-3">Cancel</a>
                        </div>
                    </form>
                </div>
            </div>
        <?php else: ?>
            <!-- Page Banner -->
            <div class="page-title-container">
                <div class="page-hero-title">
                    <span class="page-hero-icon"><i class="fas fa-desktop"></i></span>
                    <div>
                        <h4>Team System Details</h4>
                        <p>Workstation hardware, peripherals, and employee system assignments</p>
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <a href="system_inventory.php?export_excel=1" class="btn btn-success btn-sm fw-semibold shadow-sm">
                        <i class="fas fa-file-excel me-1"></i> Export Excel
                    </a>
                    <button type="button" class="btn btn-import-excel btn-sm" data-bs-toggle="modal" data-bs-target="#importModal">
                        <i class="fas fa-file-import me-1"></i> Import Excel
                    </button>
                    <a href="system_inventory.php?mode=add" class="btn btn-primary btn-sm fw-semibold shadow-sm">
                        <i class="fas fa-plus me-1"></i> Add System
                    </a>
                </div>
            </div>

            <!-- KPI Cards -->
            <div class="sys-kpi-grid">
                <div class="sys-kpi-card kpi-blue" style="--kpi-accent: #2563eb; --kpi-accent-end: #1d4ed8;">
                    <div class="sys-kpi-icon">
                        <i class="fas fa-desktop"></i>
                    </div>
                    <div class="sys-kpi-body">
                        <div class="sys-kpi-label">Total Systems</div>
                        <div class="sys-kpi-value"><?= $stats['total'] ?></div>
                        <div class="sys-kpi-sub">Registered workstations</div>
                    </div>
                </div>
                <div class="sys-kpi-card kpi-green" style="--kpi-accent: #10b981; --kpi-accent-end: #059669;">
                    <div class="sys-kpi-icon">
                        <i class="fas fa-user-check"></i>
                    </div>
                    <div class="sys-kpi-body">
                        <div class="sys-kpi-label">Assigned Systems</div>
                        <div class="sys-kpi-value"><?= $stats['assigned'] ?></div>
                        <div class="sys-kpi-sub">Allocated to members</div>
                    </div>
                </div>
                <div class="sys-kpi-card kpi-amber" style="--kpi-accent: #f59e0b; --kpi-accent-end: #d97706;">
                    <div class="sys-kpi-icon">
                        <i class="fas fa-door-open"></i>
                    </div>
                    <div class="sys-kpi-body">
                        <div class="sys-kpi-label">Active Cabins</div>
                        <div class="sys-kpi-value"><?= $stats['cabins'] ?></div>
                        <div class="sys-kpi-sub">Distinct work cabins</div>
                    </div>
                </div>
                <div class="sys-kpi-card kpi-purple" style="--kpi-accent: #7c3aed; --kpi-accent-end: #6d28d9;">
                    <div class="sys-kpi-icon">
                        <i class="fas fa-box-open"></i>
                    </div>
                    <div class="sys-kpi-body">
                        <div class="sys-kpi-label">Unassigned</div>
                        <div class="sys-kpi-value"><?= $stats['unassigned'] ?></div>
                        <div class="sys-kpi-sub">Available / spare units</div>
                    </div>
                </div>
            </div>

            <!-- Filter Bar -->
            <div class="filter-card">
                <form method="get" class="row g-2 align-items-center">
                    <div class="col-md-3">
                        <div class="search-input-wrap">
                            <i class="fas fa-search"></i>
                            <input type="text" name="q" class="form-control form-control-sm" placeholder="Search system no, ID, member, cabin, or remarks..." value="<?= h($q) ?>">
                        </div>
                    </div>
                    <div class="col-6 col-md-2">
                        <select name="team_id" class="form-select form-select-sm">
                            <option value="">All Teams</option>
                            <?php foreach ($teamsList as $tmOpt): ?>
                                <option value="<?= (int)$tmOpt['team_id'] ?>" <?= $teamFilter === (int)$tmOpt['team_id'] ? 'selected' : '' ?>><?= h($tmOpt['team_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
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
                        <a href="system_inventory.php" class="btn btn-outline-secondary btn-sm text-nowrap">
                            <i class="fas fa-undo me-1"></i> Reset
                        </a>
                    </div>
                </form>
            </div>

            <!-- Inventory Table Card -->
            <div class="surface-card">
                <div class="surface-card-header">
                    <span><i class="fas fa-list me-2"></i>All Systems</span>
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
                                            <a href="system_inventory.php?mode=edit&id=<?= (int)$row['id'] ?>" class="btn-action-icon edit" title="Edit">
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
                                        No systems matched your filter criteria.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Import Modal -->
    <div class="modal fade" id="importModal" tabindex="-1">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <form method="post" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="import_excel">
                    <div class="modal-header text-white" style="background-color: #6c757d;">
                        <h5 class="modal-title fw-bold text-white">
                            <i class="fas fa-file-excel me-2"></i>Import Systems from Excel
                        </h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div class="row align-items-end g-3 mb-3">
                            <div class="col-md-8">
                                <label class="form-label fw-bold small text-secondary">Select Excel File (.xlsx)</label>
                                <input type="file" name="excel_file" class="form-control" accept=".xlsx" required>
                            </div>
                            <div class="col-md-4">
                                <button type="button" class="btn btn-outline-success w-100" onclick="downloadSample()">
                                    <i class="fas fa-download me-1"></i> Download Sample
                                </button>
                            </div>
                        </div>
                        <div class="alert alert-info py-2 px-3 small mb-0">
                            <strong>Column Order:</strong><br>
                            1. Id_no, 2. Member Name, 3. cabin_no, 4. system_no (Unique), 5. os, 6. processor, 7. RAM, 8. cpu, 9. cpu_no, 10. monitor, 11. monitor_no, 12. keyboard, 13. keyboard_no, 14. mouse, 15. mouse_no, 16. remarks
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-dark btn-sm px-3">
                            <i class="fas fa-upload me-1"></i> Start Import
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    function downloadSample() {
        const headers = ["Id_no", "Member Name", "cabin_no", "system_no", "os", "processor", "RAM", "cpu", "cpu_no", "monitor", "monitor_no", "keyboard", "keyboard_no", "mouse", "mouse_no", "remarks"];
        const data = ["ASSET-001", "Alice Smith", "C-101", "SYS-505", "Windows 11", "Intel i5", "16GB", "Dell Optiplex", "CPU-SN123", "Dell 24", "MON-SN456", "Logitech", "KBD-789", "Logitech", "MSE-000", "New System"];
        let csvContent = "data:text/csv;charset=utf-8,"
            + headers.join(",") + "\n"
            + data.join(",");
        const encodedUri = encodeURI(csvContent);
        const link = document.createElement("a");
        link.setAttribute("href", encodedUri);
        link.setAttribute("download", "system_inventory_sample.csv");
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    }
    </script>
<?php tapasi_render_drag_drop_table('#systemInventoryTable', 'system_inventory.php'); ?>
</body>
</html>
