<?php
// Start session BEFORE any output
if (session_status() === PHP_SESSION_NONE) { session_start(); }

require 'db.php'; 
require_once __DIR__ . '/../includes/master_excel_helper.php';
require_once __DIR__ . '/../portal_table_reorder.php';
tapasi_ensure_display_order_column($mysqli, 'process_master');

// ---------- Helpers ----------
function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function formatDate($d){ 
    return (!empty($d) && $d != '0000-00-00') ? date('d M, Y', strtotime($d)) : '—'; 
}
function redirect_with($params=[]){
    $base='process_master.php';
    if(!empty($params)) $base.='?'.http_build_query($params);
    header("Location: $base"); 
    exit;
}

if (isset($_GET['export_excel'])) {
    $rows = [];
    $res = $mysqli->query("SELECT process_name, process_description, status, created_date FROM process_master ORDER BY display_order ASC, process_id ASC");
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $rows[] = [$r['process_name'], $r['process_description'], $r['status'], formatDate($r['created_date'])];
        }
    }
    tapasi_output_excel_xls('process_master_' . date('Ymd') . '.xls', ['Process Name', 'Description', 'Status', 'Created Date'], $rows);
}

if (isset($_GET['sample_excel'])) {
    tapasi_output_csv('process_master_sample.csv', ['Process Name', 'Description', 'Status'], [['XML Conversion', 'Convert input files to XML', 'Active']]);
}

// ---------- Handle POST ----------
if($_SERVER['REQUEST_METHOD']==='POST'){
    $action = $_POST['action'] ?? '';
    if ($action === 'reorder') {
        tapasi_handle_reorder_post($mysqli, 'process_master', 'process_id');
    }
    if ($action === 'import_excel') {
        if (empty($_FILES['excel_file']['tmp_name'])) {
            redirect_with(['msg' => 'Please select an Excel/CSV file.', 'type' => 'danger']);
        }
        $parsed = tapasi_parse_spreadsheet($_FILES['excel_file']['tmp_name'], $_FILES['excel_file']['name'] ?? '');
        if (!$parsed['ok']) {
            redirect_with(['msg' => $parsed['error'], 'type' => 'danger']);
        }
        $added = 0; $skipped = 0; $creator = 'Super Admin';
        foreach ($parsed['rows'] as $idx => $r) {
            if ($idx === 0) continue;
            $pname = trim((string)($r[0] ?? ''));
            $pdesc = trim((string)($r[1] ?? ''));
            $pstatus = ucfirst(strtolower(trim((string)($r[2] ?? 'Active'))));
            if ($pstatus !== 'Inactive') $pstatus = 'Active';
            if ($pname === '') { $skipped++; continue; }
            $chk = $mysqli->prepare("SELECT process_id FROM process_master WHERE process_name = ?");
            $chk->bind_param("s", $pname);
            $chk->execute();
            $chk->store_result();
            if ($chk->num_rows > 0) { $chk->close(); $skipped++; continue; }
            $chk->close();
            $ins = $mysqli->prepare("INSERT INTO process_master (process_name, process_description, status, created_by, created_date) VALUES (?, ?, ?, ?, NOW())");
            $ins->bind_param("ssss", $pname, $pdesc, $pstatus, $creator);
            if ($ins->execute()) $added++; else $skipped++;
            $ins->close();
        }
        redirect_with(['msg' => "Import completed: $added added, $skipped skipped.", 'type' => $added > 0 ? 'success' : 'warning']);
    }
    $name   = trim($_POST['process_name'] ?? '');
    $desc   = trim($_POST['process_description'] ?? '');
    $creator = 'Super Admin';

    if(($action==='add' || $action==='edit') && $name==='') {
        redirect_with(['msg'=>'Process Name is required.','type'=>'danger']);
    }

    if($action==='add'){
        $status='Active';
        $stmt=$mysqli->prepare("INSERT INTO process_master (process_name,process_description,status,created_by,created_date) VALUES (?,?,?,?,NOW())");
        $stmt->bind_param("ssss", $name, $desc, $status, $creator);
        $stmt->execute(); 
        redirect_with(['msg'=>"Process '$name' created successfully",'type'=>'success']);
    }

    if($action==='edit'){
        $id=(int)($_POST['process_id']??0);
        $stmt=$mysqli->prepare("UPDATE process_master SET process_name=?,process_description=? WHERE process_id=?");
        $stmt->bind_param("ssi",$name,$desc,$id);
        $stmt->execute(); 
        redirect_with(['msg'=>"Process updated successfully",'type'=>'success']);
    }

    if($action==='delete'){
        $id=(int)($_POST['process_id']??0);
        $mysqli->query("DELETE FROM process_master WHERE process_id=$id");
        redirect_with(['msg'=>"Process removed",'type'=>'warning']);
    }

    if($action==='toggle'){
        $id=(int)($_POST['process_id']??0);
        $mysqli->query("UPDATE process_master SET status = IF(status='Active', 'Inactive', 'Active') WHERE process_id=$id");
        redirect_with(['msg'=>"Status updated",'type'=>'info']);
    }
}

$mode = $_GET['mode'] ?? 'view';
$editProcess = null;
if($mode === 'edit' && isset($_GET['id'])){
    $stmt = $mysqli->prepare("SELECT * FROM process_master WHERE process_id=?");
    $stmt->bind_param("i", $_GET['id']); 
    $stmt->execute();
    $editProcess = $stmt->get_result()->fetch_assoc(); 
}

$processes = $mysqli->query("SELECT * FROM process_master ORDER BY (display_order IS NULL) ASC, display_order ASC, created_date DESC");
$process_rows = [];
$active_processes = 0;
$inactive_processes = 0;
if ($processes && $processes->num_rows > 0) {
    while ($pr = $processes->fetch_assoc()) {
        $process_rows[] = $pr;
        if (($pr['status'] ?? '') === 'Active') {
            $active_processes++;
        } else {
            $inactive_processes++;
        }
    }
}
$total_processes = count($process_rows);

require 'header.php';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- Google Fonts & Icons -->
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">

    <style>
        :root {
            --primary-bg: #f8fafc;
            --accent-color: #6366f1; /* Modern Indigo */
            --card-shadow: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
        }

        body {
            font-family: 'Inter', sans-serif;
            background-color: #f4f6f9;
            color: #1e293b;
        }

        /* KPI Summary Cards (scoped prefix to avoid custom_style.css overrides) */
        .pm-kpi-grid {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 16px;
            margin-bottom: 18px;
        }
        .pm-kpi-card {
            background: var(--card-bg, #ffffff);
            border: 1px solid #e2e8f0;
            border-left: 4px solid var(--accent, #4361ee);
            border-radius: 12px;
            padding: 14px 18px;
            display: flex;
            align-items: center;
            gap: 14px;
            box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
            transition: transform 0.18s ease, box-shadow 0.18s ease;
        }
        .pm-kpi-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 18px rgba(15, 23, 42, 0.08);
        }
        .pm-kpi-icon {
            width: 44px;
            height: 44px;
            border-radius: 10px;
            background: var(--icon-bg, #eef2ff);
            color: var(--accent, #4361ee);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.15rem;
            flex-shrink: 0;
        }
        .pm-kpi-label {
            font-size: 0.73rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #64748b;
            margin-bottom: 2px;
        }
        .pm-kpi-value {
            font-size: 1.4rem;
            font-weight: 700;
            color: #1e293b;
            line-height: 1.15;
        }

        /* Card & Toolbar */
        .card {
            border: none;
            border-radius: 12px;
            box-shadow: var(--card-shadow);
        }
        .pm-card {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 14px rgba(15, 23, 42, 0.05);
        }
        .pm-card-header {
            background: #5c646c;
            color: #ffffff !important;
            padding: 12px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
        }
        .pm-card-header h5,
        .pm-card-header > h5 > i {
            color: #ffffff !important;
        }
        .pm-toolbar {
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
            padding: 12px 20px;
        }
        .pm-table-wrap {
            max-height: 62vh;
            overflow: auto;
        }

        .pm-table thead th {
            position: sticky;
            top: 0;
            z-index: 3;
            background-color: #495057 !important;
            font-weight: 600;
            text-transform: uppercase;
            font-size: 0.75rem;
            letter-spacing: 0.04em;
            color: #ffffff !important;
            padding: 12px 16px;
            border-bottom: 2px solid #343a40;
            white-space: nowrap;
        }
        .pm-table tbody td {
            padding: 12px 16px;
            vertical-align: middle;
            border-bottom: 1px solid #edf2f7;
        }
        .pm-table tbody tr:hover {
            background-color: #f1f5f9 !important;
        }
        .pm-proc-cell {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .pm-proc-icon {
            width: 36px;
            height: 36px;
            border-radius: 10px;
            background: #eef2ff;
            color: #4361ee;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.95rem;
            flex-shrink: 0;
        }
        .pm-creator-chip {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 0.78rem;
            background: #f1f5f9;
            color: #334155;
            border: 1px solid #cbd5e1;
            padding: 2px 8px;
            border-radius: 6px;
            font-weight: 600;
        }

        /* Status Badges */
        .status-pill {
            padding: 4px 12px;
            border-radius: 50px;
            font-size: 0.75rem;
            font-weight: 600;
            border: 1px solid transparent;
            transition: 0.2s;
        }
        .status-active { background: #dcfce7; color: #166534; border-color: #bbf7d0; }
        .status-inactive { background: #fee2e2; color: #991b1b; border-color: #fecaca; }
        .status-pill:hover { opacity: 0.85; transform: translateY(-1px); }

        /* Action Buttons */
        .btn-action-edit {
            background: #eff6ff;
            color: #1d4ed8;
            border: 1px solid #bfdbfe;
            font-weight: 600;
            font-size: 0.78rem;
            padding: 4px 10px;
            border-radius: 6px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            transition: all 0.15s ease;
        }
        .btn-action-edit:hover {
            background: #1d4ed8;
            color: #fff;
            border-color: #1d4ed8;
        }
        .btn-action-delete {
            background: #fef2f2;
            color: #dc2626;
            border: 1px solid #fecaca;
            font-weight: 600;
            font-size: 0.78rem;
            padding: 4px 10px;
            border-radius: 6px;
            display: inline-flex;
            align-items: center;
            gap: 4px;
            transition: all 0.15s ease;
        }
        .btn-action-delete:hover {
            background: #dc2626;
            color: #fff;
            border-color: #dc2626;
        }
        @media (max-width: 768px) {
            .pm-kpi-grid { grid-template-columns: 1fr; }
        }

        /* Form Styling */
        .form-label { font-weight: 500; color: #334155; }
        .form-control {
            border-radius: 8px;
            padding: 10px 15px;
            border: 1px solid #e2e8f0;
        }
        .form-control:focus {
            border-color: var(--accent-color);
            box-shadow: 0 0 0 3px rgba(99, 102, 241, 0.1);
        }

        .page-header {
            background: var(--ash, #6c757d);
            color: white;
            padding: 12px 20px;
            border-radius: 12px;
            margin-bottom: 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
        }
        .page-header h3, .page-header h1, .page-header h2, .page-header h4, .page-header h5 {
            color: white !important;
        }
        .page-header p {
            color: rgba(255, 255, 255, 0.85) !important;
        }
    </style>
</head>
<body>

<div class="container-fluid px-4 mt-3 mb-5">
    
    <!-- Alert Messages -->
    <?php if(!empty($_GET['msg'])): ?>
        <div class="alert alert-<?= h($_GET['type'] ?? 'info') ?> alert-dismissible fade show border-0 shadow-sm" role="alert">
            <i class="fa-solid fa-circle-info me-2"></i> <?= h($_GET['msg']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if($mode === 'add' || $mode === 'edit'): ?>
        <!-- FORM VIEW -->
        <div class="row justify-content-center">
            <div class="col-lg-6">
                <div class="page-title-container" style="background-color: #6c757d !important; background: #6c757d !important; color: #ffffff !important; padding: 12px 20px !important; border-radius: 12px !important; margin-bottom: 20px !important; display: flex !important; justify-content: space-between !important; align-items: center !important;">
                    <h4 class="fw-bold mb-0 text-white" style="color: #ffffff !important; font-size: 1.25rem !important;"><i class="fa-solid <?= $mode==='edit'?'fa-pen-to-square':'fa-folder-plus' ?> me-2"></i><?= $mode === 'edit' ? 'Update Process' : 'New Process Definition' ?></h4>
                    <a href="process_master.php" class="btn btn-secondary btn-sm" style="margin-left: auto !important;"><i class="fas fa-arrow-left me-1"></i> Back to List</a>
                </div>
                <div class="card p-4 p-md-5">
                    <div class="text-center mb-4">
                        <div class="bg-light d-inline-block p-3 rounded-circle mb-3">
                            <i class="fa-solid <?= $mode==='edit'?'fa-pen-to-square':'fa-folder-plus' ?> fa-2x text-primary"></i>
                        </div>
                        <h4 class="fw-bold"><?= $mode === 'edit' ? 'Update Process' : 'New Process Definition' ?></h4>
                        <p class="text-muted small">Standardize your workflow by defining process details.</p>
                    </div>
                    
                    <form method="post">
                        <input type="hidden" name="action" value="<?= $mode === 'edit' ? 'edit' : 'add' ?>">
                        <?php if ($mode === 'edit'): ?>
                            <input type="hidden" name="process_id" value="<?= $editProcess['process_id'] ?>">
                        <?php endif; ?>

                        <div class="mb-3">
                            <label class="form-label">Process Name <span class="text-danger">*</span></label>
                            <input type="text" name="process_name" class="form-control" placeholder="e.g. Quality Inspection" required value="<?= h($editProcess['process_name'] ?? '') ?>">
                        </div>

                        <div class="mb-4">
                            <label class="form-label">Description</label>
                            <textarea name="process_description" rows="3" class="form-control" placeholder="Describe the steps or purpose..."><?= h($editProcess['process_description'] ?? '') ?></textarea>
                        </div>
                        
                        <div class="d-grid gap-2">
                            <button type="submit" class="btn btn-primary py-2 fw-semibold">
                                <?= $mode === 'edit' ? 'Update Details' : 'Save Process' ?>
                            </button>
                            <a href="process_master.php" class="btn btn-link text-muted text-decoration-none">Back to list</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>

    <?php else: ?>
        <!-- TABLE VIEW -->
        <div class="page-title-container" style="background: linear-gradient(135deg, #6c757d 0%, #525960 100%) !important; color: #ffffff !important; padding: 14px 22px !important; border-radius: 12px !important; margin-bottom: 18px !important; display: flex !important; justify-content: space-between !important; align-items: center !important; box-shadow: 0 4px 12px rgba(0,0,0,0.08);">
            <div>
                <h3 class="fw-bold mb-0 text-white" style="color: #ffffff !important; font-size: 1.25rem !important;"><i class="fas fa-cogs me-2" style="color: #ffffff !important;"></i>Process Master</h3>
                <p class="small mb-0" style="color: rgba(255, 255, 255, 0.85) !important;">Manage production workflow processes and status</p>
            </div>
            <div class="d-flex gap-2" style="margin-left: auto !important;">
                <a href="process_master.php?export_excel=1" class="btn btn-outline-light btn-sm px-3 py-2 fw-semibold shadow-sm" style="border-radius: 8px;"><i class="fas fa-file-excel me-1"></i> Export Excel</a>
                <button type="button" class="btn btn-info btn-sm px-3 py-2 fw-semibold text-white shadow-sm" style="border-radius: 8px;" data-bs-toggle="modal" data-bs-target="#importProcessModal"><i class="fas fa-file-import me-1"></i> Import Excel</button>
                <a href="process_master.php?mode=add" class="btn btn-success btn-sm px-3 py-2 fw-semibold shadow-sm" style="border-radius: 8px;">
                    <i class="fa fa-plus me-1"></i> Add Process
                </a>
            </div>
        </div>

        <!-- KPI Summary Row -->
        <div class="pm-kpi-grid">
            <div class="pm-kpi-card" style="--accent: #4361ee; --icon-bg: #e0e7ff; --card-bg: linear-gradient(135deg, #eef2ff 0%, #e0e7ff 100%);">
                <div class="pm-kpi-icon"><i class="fas fa-cogs"></i></div>
                <div>
                    <div class="pm-kpi-label">Total Processes</div>
                    <div class="pm-kpi-value"><?= $total_processes ?></div>
                </div>
            </div>
            <div class="pm-kpi-card" style="--accent: #10b981; --icon-bg: #d1fae5; --card-bg: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%);">
                <div class="pm-kpi-icon"><i class="fas fa-check-circle"></i></div>
                <div>
                    <div class="pm-kpi-label">Active Processes</div>
                    <div class="pm-kpi-value"><?= $active_processes ?></div>
                </div>
            </div>
            <div class="pm-kpi-card" style="--accent: #ef4444; --icon-bg: #fee2e2; --card-bg: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%);">
                <div class="pm-kpi-icon"><i class="fas fa-pause-circle"></i></div>
                <div>
                    <div class="pm-kpi-label">Inactive Processes</div>
                    <div class="pm-kpi-value"><?= $inactive_processes ?></div>
                </div>
            </div>
        </div>
        
        <div class="pm-card">
            <div class="pm-card-header">
                <h5 class="mb-0 fw-semibold d-flex align-items-center gap-2 text-white" style="font-size: 1rem; color: #ffffff !important;">
                    <i class="fas fa-list" style="color: #ffffff !important;"></i> All Processes
                </h5>
                <span class="badge bg-light text-dark px-3 py-2 rounded-pill fw-semibold" id="visibleProcessesBadge">
                    Showing <?= $total_processes ?> of <?= $total_processes ?>
                </span>
            </div>

            <!-- Live Search & Status Filter Toolbar -->
            <div class="pm-toolbar">
                <div class="row g-2 align-items-center">
                    <div class="col-md-5">
                        <div class="input-group input-group-sm">
                            <span class="input-group-text bg-white border-end-0 text-muted"><i class="fas fa-search"></i></span>
                            <input type="text" id="processSearchInput" class="form-control border-start-0" placeholder="Search process name, description, or creator...">
                        </div>
                    </div>
                    <div class="col-md-3">
                        <select id="processStatusFilter" class="form-select form-select-sm">
                            <option value="">All Status</option>
                            <option value="active">Active</option>
                            <option value="inactive">Inactive</option>
                        </select>
                    </div>
                    <div class="col-md-auto">
                        <button type="button" id="resetProcessFiltersBtn" class="btn btn-outline-secondary btn-sm px-3">
                            <i class="fas fa-undo me-1"></i> Reset
                        </button>
                    </div>
                </div>
            </div>

            <div class="pm-table-wrap">
                <table class="table table-hover pm-table mb-0" id="processMasterTable">
                    <thead>
                        <tr>
                            <th width="70" class="text-center">S.No</th>
                            <th>Process Details</th>
                            <th class="text-center">Status</th>
                            <th>Metadata</th>
                            <th width="170" class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if($total_processes > 0): $i=0; foreach($process_rows as $row): $i++;
                            $proc_name = $row['process_name'] ?? '';
                            $proc_desc = trim((string)($row['process_description'] ?? ''));
                            $proc_status = strtolower(trim((string)($row['status'] ?? '')));
                            $proc_creator = trim((string)($row['created_by'] ?? ''));
                            $search_blob = strtolower($proc_name . ' ' . $proc_desc . ' ' . $proc_creator);
                        ?>
                            <tr class="process-data-row reorder-row" data-id="<?= (int)$row['process_id'] ?>" draggable="true" data-search="<?= h($search_blob) ?>" data-status="<?= h($proc_status) ?>">
                                <td class="text-center text-muted fw-semibold sno-cell"><span class="drag-handle" title="Drag to reorder"><i class="fas fa-grip-vertical"></i></span><span class="sno-num"><?= $i ?></span></td>
                                <td>
                                    <div class="pm-proc-cell">
                                        <span class="pm-proc-icon"><i class="fas fa-sliders-h"></i></span>
                                        <div>
                                            <div class="fw-bold text-dark"><?= h($proc_name) ?></div>
                                            <div class="text-muted <?= $proc_desc === '' ? 'fst-italic' : '' ?>" style="font-size: 0.8rem;">
                                                <?= $proc_desc !== '' ? h($proc_desc) : 'No description provided' ?>
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="text-center">
                                    <form method="post" class="d-inline">
                                        <input type="hidden" name="action" value="toggle">
                                        <input type="hidden" name="process_id" value="<?= $row['process_id'] ?>">
                                        <button type="submit" class="status-pill <?= $row['status'] === 'Active' ? 'status-active' : 'status-inactive' ?>" onclick="return confirm('Change status?')">
                                            <i class="fa-solid fa-circle me-1" style="font-size: 0.5rem;"></i> <?= h($row['status']) ?>
                                        </button>
                                    </form>
                                </td>
                                <td>
                                    <div class="mb-1">
                                        <span class="pm-creator-chip"><i class="fa-regular fa-user text-muted"></i> <?= h($proc_creator !== '' ? $proc_creator : 'System') ?></span>
                                    </div>
                                    <div class="text-muted" style="font-size: 0.76rem;"><i class="fa-regular fa-calendar me-1"></i> <?= formatDate($row['created_date']) ?></div>
                                </td>
                                <td class="text-center">
                                    <div class="d-inline-flex align-items-center gap-1">
                                        <a href="process_master.php?mode=edit&id=<?= $row['process_id'] ?>" class="btn-action-edit" title="Edit">
                                            <i class="fa-solid fa-pen-to-square"></i> Edit
                                        </a>
                                        <form method="post" class="d-inline" onsubmit="return confirm('Delete this process?')">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="process_id" value="<?= $row['process_id'] ?>">
                                            <button class="btn-action-delete" title="Delete">
                                                <i class="fa-solid fa-trash-can"></i> Delete
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <tr id="noProcessMatchRow" style="display: none;">
                            <td colspan="5" class="text-center py-4 text-muted">
                                <i class="fas fa-search me-2"></i>No processes match your search or status filter.
                            </td>
                        </tr>
                        <?php else: ?>
                            <tr>
                                <td colspan="5" class="text-center py-5 text-muted">
                                    <i class="fa-solid fa-inbox fa-3x mb-3 opacity-25"></i>
                                    <p>No processes found. Click "Add Process" to start.</p>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

</div>

<?php tapasi_render_import_modal('importProcessModal', 'Import Processes', 'process_master.php?sample_excel=1', ['Process Name', 'Description', 'Status (Active/Inactive)']); ?>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    var searchInput = document.getElementById('processSearchInput');
    var statusFilter = document.getElementById('processStatusFilter');
    var resetBtn = document.getElementById('resetProcessFiltersBtn');
    var badge = document.getElementById('visibleProcessesBadge');
    var rows = document.querySelectorAll('#processMasterTable tbody tr.process-data-row');
    var noMatchRow = document.getElementById('noProcessMatchRow');
    var total = rows.length;

    function applyProcessFilters() {
        var q = searchInput ? searchInput.value.trim().toLowerCase() : '';
        var st = statusFilter ? statusFilter.value.trim().toLowerCase() : '';
        var visible = 0;

        rows.forEach(function(row) {
            var blob = row.getAttribute('data-search') || '';
            var rowSt = row.getAttribute('data-status') || '';
            var matchQ = !q || blob.indexOf(q) !== -1;
            var matchSt = !st || rowSt === st;
            var show = matchQ && matchSt;
            row.style.display = show ? '' : 'none';
            if (show) visible++;
        });

        if (badge) badge.textContent = 'Showing ' + visible + ' of ' + total;
        if (noMatchRow) noMatchRow.style.display = (total > 0 && visible === 0) ? '' : 'none';
    }

    if (searchInput) searchInput.addEventListener('input', applyProcessFilters);
    if (statusFilter) statusFilter.addEventListener('change', applyProcessFilters);
    if (resetBtn) {
        resetBtn.addEventListener('click', function() {
            if (searchInput) searchInput.value = '';
            if (statusFilter) statusFilter.value = '';
            applyProcessFilters();
        });
    }
});
</script>
<?php tapasi_render_drag_drop_table('#processMasterTable', 'process_master.php'); ?>
</body>
</html>