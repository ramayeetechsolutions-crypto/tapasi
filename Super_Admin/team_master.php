<?php
require 'db.php';
require_once __DIR__ . '/../includes/master_excel_helper.php';
require_once __DIR__ . '/../portal_table_reorder.php';
tapasi_ensure_display_order_column($mysqli, 'team_master');
if (session_status() === PHP_SESSION_NONE) { 
    session_start(); 
}

// Helper functions
function h($s) { 
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); 
}

function formatDate($d) {
    if (empty($d) || $d === '0000-00-00' || $d === '0000-00-00 00:00:00') return '—';
    return date('d-m-Y', strtotime($d));
}

function redirect_with($params = []) {
    $base = 'team_master.php';
    if (!empty($params)) $base .= '?' . http_build_query($params);
    header("Location: $base");
    exit;
}

if (isset($_GET['export_excel'])) {
    $rows = [];
    $res = $mysqli->query("SELECT team_name, status, created_date FROM team_master ORDER BY display_order ASC, team_id ASC");
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $rows[] = [$r['team_name'], $r['status'], formatDate($r['created_date'])];
        }
    }
    tapasi_output_excel_xls('team_master_' . date('Ymd') . '.xls', ['Team Name', 'Status', 'Created Date'], $rows);
}

if (isset($_GET['sample_excel'])) {
    tapasi_output_csv('team_master_sample.csv', ['Team Name', 'Status'], [['XML', 'Active'], ['Image', 'Active']]);
}

// Handle POST actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    if ($action === 'reorder') {
        tapasi_handle_reorder_post($mysqli, 'team_master', 'team_id');
    }

    if ($action === 'import_excel') {
        if (empty($_FILES['excel_file']['tmp_name'])) {
            redirect_with(['msg' => 'Please select an Excel/CSV file.', 'type' => 'danger']);
        }
        $parsed = tapasi_parse_spreadsheet($_FILES['excel_file']['tmp_name'], $_FILES['excel_file']['name'] ?? '');
        if (!$parsed['ok']) {
            redirect_with(['msg' => $parsed['error'], 'type' => 'danger']);
        }
        $added = 0; $skipped = 0;
        foreach ($parsed['rows'] as $idx => $r) {
            if ($idx === 0) continue;
            $tname = trim((string)($r[0] ?? ''));
            $tstatus = ucfirst(strtolower(trim((string)($r[1] ?? 'Active'))));
            if ($tstatus !== 'Inactive') $tstatus = 'Active';
            if ($tname === '') { $skipped++; continue; }
            $chk = $mysqli->prepare("SELECT team_id FROM team_master WHERE team_name = ?");
            $chk->bind_param("s", $tname);
            $chk->execute();
            $chk->store_result();
            if ($chk->num_rows > 0) { $chk->close(); $skipped++; continue; }
            $chk->close();
            $ins = $mysqli->prepare("INSERT INTO team_master (team_name, status, created_date) VALUES (?, ?, NOW())");
            $ins->bind_param("ss", $tname, $tstatus);
            if ($ins->execute()) $added++; else $skipped++;
            $ins->close();
        }
        redirect_with(['msg' => "Import completed: $added added, $skipped skipped.", 'type' => $added > 0 ? 'success' : 'warning']);
    }
    
    if ($action === 'add' || $action === 'edit') {
        $team_name = trim($_POST['team_name'] ?? '');
        
        // Basic validation
        if ($team_name === '') {
            redirect_with(['msg' => 'Team Name is required.', 'type' => 'danger']);
        }
        
        if ($action === 'add') {
            // Check if team already exists
            $check_stmt = $mysqli->prepare("SELECT team_id FROM team_master WHERE team_name = ?");
            $check_stmt->bind_param("s", $team_name);
            $check_stmt->execute();
            $check_stmt->store_result();
            
            if ($check_stmt->num_rows > 0) {
                $check_stmt->close();
                redirect_with(['msg' => 'Team already exists.', 'type' => 'danger']);
            }
            $check_stmt->close();
            
            // Insert new team
            $stmt = $mysqli->prepare("INSERT INTO team_master (team_name, status, created_date) VALUES (?, 'Active', NOW())");
            $stmt->bind_param("s", $team_name);
            
            if ($stmt->execute()) {
                redirect_with(['msg' => "Team '$team_name' added successfully", 'type' => 'success']);
            } else {
                redirect_with(['msg' => 'Error adding team: ' . $stmt->error, 'type' => 'danger']);
            }
            $stmt->close();
        }
        
        if ($action === 'edit') {
            $team_id = (int)($_POST['team_id'] ?? 0);
            
            if ($team_id > 0) {
                // Check if team already exists (excluding current one)
                $check_stmt = $mysqli->prepare("SELECT team_id FROM team_master WHERE team_name = ? AND team_id != ?");
                $check_stmt->bind_param("si", $team_name, $team_id);
                $check_stmt->execute();
                $check_stmt->store_result();
                
                if ($check_stmt->num_rows > 0) {
                    $check_stmt->close();
                    redirect_with(['msg' => 'Team already exists.', 'type' => 'danger']);
                }
                $check_stmt->close();
                
                // Update team
                $stmt = $mysqli->prepare("UPDATE team_master SET team_name = ? WHERE team_id = ?");
                $stmt->bind_param("si", $team_name, $team_id);
                
                if ($stmt->execute()) {
                    redirect_with(['msg' => "Team updated successfully", 'type' => 'success']);
                } else {
                    redirect_with(['msg' => 'Error updating team: ' . $stmt->error, 'type' => 'danger']);
                }
                $stmt->close();
            }
        }
    }
    
    if ($action === 'delete') {
        $team_id = (int)($_POST['team_id'] ?? 0);
        $team_name = '';
        
        if ($team_id > 0) {
            // Get team name for message
            $res = $mysqli->prepare("SELECT team_name FROM team_master WHERE team_id = ?");
            $res->bind_param("i", $team_id);
            $res->execute();
            $res->bind_result($team_name);
            $res->fetch();
            $res->close();
            
            // Delete team
            $del = $mysqli->prepare("DELETE FROM team_master WHERE team_id = ?");
            $del->bind_param("i", $team_id);
            $del->execute();
            $del->close();
            
            redirect_with(['msg' => "Team '$team_name' deleted", 'type' => 'warning']);
        }
    }
    
    if ($action === 'toggle') {
        $team_id = (int)($_POST['team_id'] ?? 0);
        
        if ($team_id > 0) {
            $res = $mysqli->prepare("SELECT status, team_name FROM team_master WHERE team_id = ?");
            $res->bind_param("i", $team_id);
            $res->execute();
            $res->bind_result($current_status, $team_name);
            $res->fetch();
            $res->close();
            
            if ($team_name) {
                $newStatus = ($current_status === 'Active') ? 'Inactive' : 'Active';
                
                $upd = $mysqli->prepare("UPDATE team_master SET status = ? WHERE team_id = ?");
                $upd->bind_param("si", $newStatus, $team_id);
                $upd->execute();
                $upd->close();
                
                redirect_with(['msg' => "Team '$team_name' status changed to $newStatus", 'type' => 'info']);
            }
        }
    }
    
    redirect_with();
}

// Get mode
$mode = $_GET['mode'] ?? 'view';
$editTeam = null;

if ($mode === 'edit') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id > 0) {
        $stmt = $mysqli->prepare("SELECT team_id, team_name, status, created_date FROM team_master WHERE team_id = ? ");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $editTeam = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }
    if (!$editTeam) $mode = 'view';
}

// Get search and filter parameters
$q = trim($_GET['q'] ?? '');
$fstatus = $_GET['status'] ?? '';
$sort = $_GET['sort'] ?? 'display_order';
$sortable = ['display_order', 'team_id', 'team_name', 'created_date'];
if (!in_array($sort, $sortable, true)) $sort = 'display_order';
$defaultDir = ($sort === 'created_date') ? 'desc' : 'asc';
$dir = strtolower($_GET['dir'] ?? $defaultDir);
$dir = ($dir === 'desc') ? 'desc' : 'asc';

// Build query
$sql = "SELECT team_id, team_name, status, created_date FROM team_master";
$cond = [];
$params = [];
$types = '';

if ($q !== '') {
    $cond[] = "team_name LIKE ?";
    $like = "%$q%";
    $params[] = $like;
    $types .= 's';
}

if ($fstatus === 'Active' || $fstatus === 'Inactive') {
    $cond[] = "status = ?";
    $params[] = $fstatus;
    $types .= 's';
}

if (!empty($cond)) {
    $sql .= " WHERE " . implode(" AND ", $cond);
}

if ($sort === 'display_order') {
    $sql .= " ORDER BY (display_order IS NULL) ASC, display_order ASC, team_id ASC";
} else {
    $sql .= " ORDER BY $sort $dir";
}

// Execute query
if (!empty($types)) {
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $teams = $stmt->get_result();
} else {
    $teams = $mysqli->query($sql);
}

// If query fails, show empty result
if (!$teams) {
    $teams = false;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Team Master</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        /* Ash Page Header Banner (Matching Navbar Color) */
        .page-title-container {
            background: var(--ash, #6c757d);
            color: white;
            padding: 12px 20px;
            border-radius: 12px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
            flex-wrap: wrap;
            gap: 15px;
        }

        .page-title-container h1,
        .page-title-container h2,
        .page-title-container h3,
        .page-title-container h4,
        .page-title-container h5,
        .page-title-container h6 {
            margin: 0;
            font-size: 1.25rem;
            font-weight: 600;
            color: white;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .page-title-container p {
            color: rgba(255, 255, 255, 0.85);
            margin: 0;
        }

        .page-title-container i {
            color: white;
        }

        body {
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .main-content { margin-top: 70px;
            padding: 20px;
            max-width: 1200px;
            margin: 0 auto;
        }
        .table th {
            background-color: var(--ash, #6c757d) !important;
            color: white;
            border: none;
        }
        .table td {
            vertical-align: middle;
        }
        .table tbody tr:hover td {
            background-color: #c4cbd3 !important;
            cursor: pointer;
        }
        .card {
            box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
            border: 1px solid rgba(0, 0, 0, 0.125);
        }
        .btn-group-sm > .btn {
            padding: 0.25rem 0.5rem;
        }
    </style>
</head>
<body>
    <?php require 'header.php'; ?>
    
    <div class="main-content">
        <?php if (!empty($_GET['msg'])): ?>
        <div class="alert alert-<?= h($_GET['type'] ?? 'info') ?> alert-dismissible fade show" role="alert">
            <?= h($_GET['msg']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <?php if($mode === 'add' || $mode === 'edit'): ?>
        
        <!-- Add/Edit Form -->
        <div class="page-title-container">
            <h4 class="mb-0 text-white"><i class="fas fa-users me-2"></i><?= $mode === 'edit' ? 'Edit Team' : 'Add New Team' ?></h4>
            <a href="team_master.php" class="btn btn-secondary btn-sm">
                <i class="fas fa-arrow-left me-1"></i> Back to List
            </a>
        </div>

        <div class="card">
            <div class="card-body">
                <form method="post" autocomplete="off">
                    <input type="hidden" name="action" value="<?= $mode ?>">
                    <?php if($mode === 'edit'): ?>
                    <input type="hidden" name="team_id" value="<?= (int)($editTeam['team_id'] ?? 0) ?>">
                    <?php endif; ?>

                    <div class="row">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label for="team_name" class="form-label">Team Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="team_name" name="team_name" 
                                       value="<?= h($editTeam['team_name'] ?? '') ?>" 
                                       placeholder="Enter team name" required>
                                <div class="form-text">Enter the name of the team (e.g., Development Team, Marketing Team)</div>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex gap-2 mt-4">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save me-1"></i>
                            <?= $mode === 'edit' ? 'Update Team' : 'Save Team' ?>
                        </button>
                        <a href="team_master.php" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                </form>
            </div>
        </div>

        <?php else: ?>

        <!-- View Mode -->
        <div class="page-title-container">
            <h4 class="mb-0 text-white"><i class="fas fa-users me-2"></i>Team Master</h4>
            <div class="d-flex gap-2">
                <a href="team_master.php?export_excel=1" class="btn btn-outline-light btn-sm"><i class="fas fa-file-excel me-1"></i> Export Excel</a>
                <button type="button" class="btn btn-info btn-sm text-white" data-bs-toggle="modal" data-bs-target="#importTeamModal"><i class="fas fa-file-import me-1"></i> Import Excel</button>
                <a href="team_master.php?mode=add" class="btn btn-success btn-sm">
                    <i class="fas fa-plus me-1"></i> Add Team
                </a>
            </div>
        </div>

        <!-- Search and Filter Form -->
        <div class="card mb-4">
            <div class="card-body">
                <form method="get" class="row g-2 align-items-center">
                    <div class="col-md-3 col-sm-6">
                        <input type="text" name="q" class="form-control form-control-sm" 
                               placeholder="Search teams..." value="<?= h($q) ?>">
                    </div>
                    <div class="col-md-2 col-sm-6">
                        <select name="status" class="form-select form-select-sm">
                            <option value="">All Status</option>
                            <option value="Active" <?= $fstatus === 'Active' ? 'selected' : '' ?>>Active</option>
                            <option value="Inactive" <?= $fstatus === 'Inactive' ? 'selected' : '' ?>>Inactive</option>
                        </select>
                    </div>
                    <div class="col-md-2 col-sm-6">
                        <select name="sort" class="form-select form-select-sm">
                            <option value="display_order" <?= $sort === 'display_order' ? 'selected' : '' ?>>Custom Order</option>
                            <option value="team_id" <?= $sort === 'team_id' ? 'selected' : '' ?>>Default Order</option>
                            <option value="team_name" <?= $sort === 'team_name' ? 'selected' : '' ?>>Sort by Name</option>
                            <option value="created_date" <?= $sort === 'created_date' ? 'selected' : '' ?>>Sort by Date</option>
                        </select>
                    </div>
                    <!-- <div class="col-md-2">
                        <select name="dir" class="form-select form-select-sm">
                            <option value="asc" <?= $dir === 'asc' ? 'selected' : '' ?>>Ascending</option>
                            <option value="desc" <?= $dir === 'desc' ? 'selected' : '' ?>>Descending</option>
                        </select>
                    </div> -->
                    <div class="col-md-auto col-sm-6 d-flex align-items-center gap-2">
                        <button type="submit" class="btn btn-primary btn-sm text-nowrap px-3" style="white-space: nowrap;">
                            <i class="fas fa-filter me-1"></i> Apply Filters
                        </button>
                        <a href="team_master.php" class="btn btn-outline-secondary btn-sm text-nowrap px-3" style="white-space: nowrap;">
                            <i class="fas fa-undo me-1"></i> Reset
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <!-- Teams Table -->
        <div class="card">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 team-master-table" id="teamMasterTable">
                        <thead class="table-light">
                            <tr>
                                <th width="50">S.NO</th>
                                <th>Team Name</th>
                                <th width="100">Status</th>
                                <th class="col-date">Created Date</th>
                                <th width="150" class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if($teams && $teams->num_rows > 0): $i=0;?>
                                <?php while($row = $teams->fetch_assoc()): $i=$i+1;?>
                                <tr data-id="<?= (int)$row['team_id'] ?>" draggable="true" class="reorder-row">
                                    <td class="fw-bold sno-cell"><span class="drag-handle" title="Drag to reorder"><i class="fas fa-grip-vertical"></i></span><span class="sno-num"><?= $i ?></span></td>
                                    <td>
                                        <span class="fw-semibold"><?= h($row['team_name']) ?></span>
                                    </td>
                                    <td>
                                        <form method="post" style="display:inline;">
                                            <input type="hidden" name="action" value="toggle">
                                            <input type="hidden" name="team_id" value="<?= (int)$row['team_id'] ?>">
                                            <button type="submit" class="btn btn-sm <?= $row['status'] === 'Active' ? 'btn-success' : 'btn-danger' ?>">
                                                <?= h($row['status']) ?>
                                            </button>
                                        </form>
                                    </td>
                                    <td>
                                        <small class="text-muted"><?= h(formatDate($row['created_date'])) ?></small>
                                    </td>
                                    <td class="text-center">
                                        <div class="btn-group btn-group-sm" role="group">
                                            <a href="team_master.php?mode=edit&id=<?= (int)$row['team_id'] ?>" 
                                               class="btn btn-warning" title="Edit Team">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <form method="post" style="display:inline;" 
                                                  onsubmit="return confirm('Are you sure you want to delete <?= h($row['team_name']) ?>?')">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="team_id" value="<?= (int)$row['team_id'] ?>">
                                                <button type="submit" class="btn btn-danger" title="Delete Team">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="5" class="text-center py-5">
                                        <div class="text-muted">
                                            <i class="fas fa-users fa-3x mb-3"></i>
                                            <h5>No teams found</h5>
                                            <p class="mb-0 mb-0 text-white-50 small">Get started by adding your first team.</p>
                                            <a href="team_master.php?mode=add" class="btn btn-primary mt-2">
                                                <i class="fas fa-plus me-1"></i> Add Team
                                            </a>
                                        </div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <?php endif; ?>
    </div>

    <?php tapasi_render_import_modal('importTeamModal', 'Import Teams', 'team_master.php?sample_excel=1', ['Team Name', 'Status (Active/Inactive)']); ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Auto-dismiss alerts after 5 seconds
        document.addEventListener('DOMContentLoaded', function() {
            const alerts = document.querySelectorAll('.alert');
            alerts.forEach(alert => {
                setTimeout(() => {
                    if (alert.isConnected) {
                        const bsAlert = new bootstrap.Alert(alert);
                        bsAlert.close();
                    }
                }, 5000);
            });

            // Filters are submitted via the Apply Filters button.
        });
    </script>
    <?php tapasi_render_drag_drop_table('#teamMasterTable', 'team_master.php'); ?>
</body>
</html>