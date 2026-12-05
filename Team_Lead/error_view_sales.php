<?php
require 'db.php';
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
    $base = 'error_entry.php';
    if (!empty($params)) $base .= '?' . http_build_query($params);
    header("Location: $base");
    exit;
}

// Fetch dropdown data from master tables
$teams = $mysqli->query("SELECT team_name FROM team_master WHERE status = 'Active' ORDER BY team_name");
$employees = $mysqli->query("SELECT employee_name FROM employee_master WHERE status = 'Active' ORDER BY employee_name");
$clients = $mysqli->query("SELECT client_name FROM client_master WHERE status = 'Active' ORDER BY client_name");

// Get search and filter parameters
$q = trim($_GET['q'] ?? '');
$filter_client = trim($_GET['client_name'] ?? ($_GET['client'] ?? ''));
$filter_team = trim($_GET['team'] ?? '');
$filter_department = trim($_GET['department'] ?? '');
$filter_error_type = trim($_GET['error_type'] ?? '');
$filter_yn = trim($_GET['yn'] ?? '');
$filter_error_made_by = trim($_GET['error_made_by'] ?? '');
$filter_error_taken_by = trim($_GET['error_taken_by'] ?? '');
$filter_from_month = trim($_GET['from_month'] ?? '');
$filter_to_month = trim($_GET['to_month'] ?? '');
$sort = $_GET['sort'] ?? 'created_date';
$dir = strtolower($_GET['dir'] ?? 'desc');

// Build query
// Build query (Aliased so your HTML, Excel, and JS elements continue to work seamlessly)
$sql = "SELECT id, week, error_type, error_subtype, client_name AS client, yn, department, error_made_by AS employee, comment, created_date 
        FROM error_log WHERE status = 'Active'";
$cond = [];
$params = [];
$types = '';

if ($q !== '') {
    // Uses real table columns for searching
    $cond[] = "(client_name LIKE ? OR error_made_by LIKE ? OR error_taken_by LIKE ? OR error_type LIKE ? OR comment LIKE ? OR department LIKE ? OR team LIKE ?)";
    $like = "%$q%";
    $params = array_merge($params, [$like, $like, $like, $like, $like, $like, $like]);
    $types .= 'sssssss';
}

if ($filter_client !== '') {
    $cond[] = "client_name = ?";
    $params[] = $filter_client;
    $types .= 's';
}

if ($filter_team !== '') {
    $cond[] = "team = ?";
    $params[] = $filter_team;
    $types .= 's';
}

if ($filter_department !== '') {
    $cond[] = "department = ?";
    $params[] = $filter_department;
    $types .= 's';
}

if ($filter_error_type !== '') {
    $cond[] = "error_type = ?";
    $params[] = $filter_error_type;
    $types .= 's';
}

if ($filter_yn === 'Yes' || $filter_yn === 'No') {
    $cond[] = "yn = ?";
    $params[] = $filter_yn;
    $types .= 's';
}

if ($filter_error_made_by !== '') {
    $cond[] = "error_made_by = ?";
    $params[] = $filter_error_made_by;
    $types .= 's';
}

if ($filter_error_taken_by !== '') {
    $cond[] = "error_taken_by = ?";
    $params[] = $filter_error_taken_by;
    $types .= 's';
}

if ($filter_from_month !== '') {
    $cond[] = "DATE_FORMAT(error_date, '%Y-%m') >= ?";
    $params[] = $filter_from_month;
    $types .= 's';
}

if ($filter_to_month !== '') {
    $cond[] = "DATE_FORMAT(error_date, '%Y-%m') <= ?";
    $params[] = $filter_to_month;
    $types .= 's';
}

if (!empty($cond)) {
    $sql .= " AND " . implode(" AND ", $cond);
}

// Safely map 'client' sort direction to database column
$order_by_sort = ($sort === 'client') ? 'client_name' : $sort;
$sql .= " ORDER BY $order_by_sort $dir";

// Execute query
if (!empty($types)) {
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $entries = $stmt->get_result();
} else {
    $entries = $mysqli->query($sql);
}

// Get unique values for filter dropdowns
$departments_from_master = $mysqli->query("SELECT team_name AS department_name FROM team_master WHERE status = 'Active' ORDER BY team_name");
$unique_clients = $mysqli->query("SELECT DISTINCT client_name AS client FROM error_log WHERE client_name != '' ORDER BY client_name");
$unique_made_by = $mysqli->query("SELECT DISTINCT error_made_by FROM error_log WHERE error_made_by != '' ORDER BY error_made_by");
$unique_taken_by = $mysqli->query("SELECT DISTINCT error_taken_by FROM error_log WHERE error_taken_by != '' ORDER BY error_taken_by");
$unique_months = $mysqli->query("SELECT DISTINCT DATE_FORMAT(error_date, '%Y-%m') as ym, DATE_FORMAT(error_date, '%M (%Y)') as label FROM error_log WHERE error_date IS NOT NULL AND YEAR(error_date) > 0 ORDER BY ym DESC");
// If query fails, show empty result
if (!$entries) {
    $entries = false;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Error Log Management</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
    <style>
        /* Ash Page Header Banner (Matching Navbar Color) */
        .page-title-container {
            background-color: #6c757d !important;
            background: #6c757d !important;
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
            color: #ffffff !important;
        }

        body {
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .main-content {
            padding: 20px;
            max-width: 1600px;
            margin: 0 auto;
        }
        /* Grid Table Styles - Matching xml/xml_unique_start.php (Horizontal lines only, no vertical lines) */
        .table {
            border-collapse: separate !important;
            border-spacing: 0 !important;
            width: 100% !important;
            margin-bottom: 0 !important;
        }
        
        .table th,
        .table thead th {
            background-color: #5e6b77 !important; 
            color: #ffffff !important;
            border-top: 1px solid #dee2e6 !important;
            border-bottom: 1px solid #dee2e6 !important;
            border-left: none !important;
            border-right: none !important;
            font-weight: 600;
            font-size: 12.5px;
            text-transform: uppercase;
            letter-spacing: 0.025em;
            padding: 8px 10px;
            white-space: nowrap;
            text-align: center;
            vertical-align: middle;
        }
        
        .table td,
        .table tbody td {
            vertical-align: middle;
            padding: 6px 10px;
            font-size: 12.5px;
            color: #334155;
            border-top: none !important;
            border-bottom: 1px solid #dee2e6 !important;
            border-left: none !important;
            border-right: none !important;
            text-align: center;
            white-space: nowrap;
        }
        
        /* Visible Zebra Striping matching xml/xml_unique_start.php */
        .table tbody tr:nth-child(even) td {
            background-color: #f2f4f6 !important;
        }
        
        .table tbody tr:nth-child(odd) td {
            background-color: #ffffff !important;
        }
        
        /* Full Row Hover Effect matching xml/xml_unique_start.php */
        .table tbody tr:hover td {
            background-color: #c4cbd3 !important;
            cursor: pointer;
            transition: background-color 0.1s ease;
        }
        
        .table tbody tr:hover td.sticky-assign-col,
        .table tbody tr:hover td.sticky-assign-cell {
            background-color: #e9ecef !important;
        }
        .table td {
            vertical-align: middle;
        }
        .card {
            box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
            border: 1px solid rgba(0, 0, 0, 0.125);
        }
        .btn-group-sm > .btn {
            padding: 0.25rem 0.5rem;
        }
        .form-label {
            font-weight: 500;
        }
        .select2-container--default .select2-selection--single {
            height: 38px;
            padding: 5px;
            border: 1px solid #ced4da;
        }
        .select2-container--default .select2-selection--multiple {
            border: 1px solid #ced4da;
        }
        .badge {
            font-size: 0.85em;
        }
        .table-responsive {
            overflow-x: auto;
        }
        .table {
            width: 100%;
            border-collapse: collapse;
        }
        .table th, .table td {
            border: 1px solid #dee2e6;
            padding: 8px;
        }
        /* Grid Table Styles - Matching xml/xml_unique_start.php (Horizontal lines only, no vertical lines) */
        .table {
            border-collapse: separate !important;
            border-spacing: 0 !important;
            width: 100% !important;
            margin-bottom: 0 !important;
        }
        
        .table th,
        .table thead th {
            background-color: #5e6b77 !important; 
            color: #ffffff !important;
            border-top: 1px solid #dee2e6 !important;
            border-bottom: 1px solid #dee2e6 !important;
            border-left: none !important;
            border-right: none !important;
            font-weight: 600;
            font-size: 12.5px;
            text-transform: uppercase;
            letter-spacing: 0.025em;
            padding: 8px 10px;
            white-space: nowrap;
            text-align: center;
            vertical-align: middle;
        }
        
        .table td,
        .table tbody td {
            vertical-align: middle;
            padding: 6px 10px;
            font-size: 12.5px;
            color: #334155;
            border-top: none !important;
            border-bottom: 1px solid #dee2e6 !important;
            border-left: none !important;
            border-right: none !important;
            text-align: center;
            white-space: nowrap;
        }
        
        /* Visible Zebra Striping matching xml/xml_unique_start.php */
        .table tbody tr:nth-child(even) td {
            background-color: #f2f4f6 !important;
        }
        
        .table tbody tr:nth-child(odd) td {
            background-color: #ffffff !important;
        }
        
        /* Full Row Hover Effect matching xml/xml_unique_start.php */
        .table tbody tr:hover td {
            background-color: #c4cbd3 !important;
            cursor: pointer;
            transition: background-color 0.1s ease;
        }
        
        .table tbody tr:hover td.sticky-assign-col,
        .table tbody tr:hover td.sticky-assign-cell {
            background-color: #e9ecef !important;
        }
        .table-striped tbody tr:nth-of-type(odd) {
            background-color: rgba(0, 0, 0, 0.02);
        }
        .table-hover tbody tr:hover {
            background-color: rgba(0, 0, 0, 0.04);
        }
    </style>
    <!-- Global Tapasi Stylesheet -->
    <link rel="stylesheet" href="../custom_style.css?v=<?= file_exists(__DIR__ . '/../custom_style.css') ? filemtime(__DIR__ . '/../custom_style.css') : 1 ?>">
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

        <!-- View Mode Only -->
        <div class="page-title-container" style="background-color: #6c757d !important; background: #6c757d !important; color: #ffffff !important;">
            <h4 class="mb-0 text-white" style="color: #ffffff !important;"><i class="fas fa-bug me-2"></i>Error Log Management</h4>
            <div>
                <button class="btn btn-outline-primary btn-sm" onclick="exportToExcel()">
                    <i class="fas fa-file-excel me-1"></i> Export Excel
                </button>
            </div>
        </div>

        <!-- Search and Filter Form -->
        <div class="card mb-4">
            <div class="card-body">
                <form method="get" class="row g-3 align-items-center" id="searchForm">
                    <div class="col-md-2">
                        <select name="client_name" class="form-select form-select-sm">
                            <option value="">Sort by Client</option>
                            <?php if($unique_clients && $unique_clients->num_rows > 0): $unique_clients->data_seek(0); while($client = $unique_clients->fetch_assoc()): ?>
                                <option value="<?= h($client['client']) ?>" <?= $filter_client === $client['client'] ? 'selected' : '' ?>><?= h($client['client']) ?></option>
                            <?php endwhile; endif; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="team" class="form-select form-select-sm">
                            <option value="">Sort by Team</option>
                            <option value="WK" <?= $filter_team === 'WK' ? 'selected' : '' ?>>WK</option>
                            <option value="UQ" <?= $filter_team === 'UQ' ? 'selected' : '' ?>>UQ</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="department" class="form-select form-select-sm">
                            <option value="">Sort by Dept</option>
                            <?php if($departments_from_master && $departments_from_master->num_rows > 0): $departments_from_master->data_seek(0); while($dept_row = $departments_from_master->fetch_assoc()): ?>
                                <option value="<?= h($dept_row['department_name']) ?>" <?= $filter_department === $dept_row['department_name'] ? 'selected' : '' ?>><?= h($dept_row['department_name']) ?></option>
                            <?php endwhile; endif; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="error_type" class="form-select form-select-sm">
                            <option value="">Sort by Error Types</option>
                            <?php 
                                $types_list = ['NA', 'Acknowledgement Issue', 'Technical Issue', 'Missed TAT'];
                                foreach($types_list as $type): 
                            ?>
                                <option value="<?= h($type) ?>" <?= $filter_error_type === $type ? 'selected' : '' ?>><?= h($type) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="yn" class="form-select form-select-sm">
                            <option value="">Sort by Y/N</option>
                            <option value="Yes" <?= $filter_yn === 'Yes' ? 'selected' : '' ?>>Yes</option>
                            <option value="No" <?= $filter_yn === 'No' ? 'selected' : '' ?>>No</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="error_made_by" class="form-select form-select-sm">
                            <option value="">Sort by Error Made By</option>
                            <?php if($unique_made_by && $unique_made_by->num_rows > 0): $unique_made_by->data_seek(0); while($mb = $unique_made_by->fetch_assoc()): ?>
                                <option value="<?= h($mb['error_made_by']) ?>" <?= $filter_error_made_by === $mb['error_made_by'] ? 'selected' : '' ?>><?= h($mb['error_made_by']) ?></option>
                            <?php endwhile; endif; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="error_taken_by" class="form-select form-select-sm">
                            <option value="">Sort by Error Taken By</option>
                            <?php if($unique_taken_by && $unique_taken_by->num_rows > 0): $unique_taken_by->data_seek(0); while($tb = $unique_taken_by->fetch_assoc()): ?>
                                <option value="<?= h($tb['error_taken_by']) ?>" <?= $filter_error_taken_by === $tb['error_taken_by'] ? 'selected' : '' ?>><?= h($tb['error_taken_by']) ?></option>
                            <?php endwhile; endif; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="from_month" class="form-select form-select-sm">
                            <option value="">From Month</option>
                            <?php if($unique_months && $unique_months->num_rows > 0): $unique_months->data_seek(0); while($m = $unique_months->fetch_assoc()): ?>
                                <option value="<?= h($m['ym']) ?>" <?= $filter_from_month === $m['ym'] ? 'selected' : '' ?>><?= h($m['label']) ?></option>
                            <?php endwhile; endif; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="to_month" class="form-select form-select-sm">
                            <option value="">To Month</option>
                            <?php if($unique_months && $unique_months->num_rows > 0): $unique_months->data_seek(0); while($m = $unique_months->fetch_assoc()): ?>
                                <option value="<?= h($m['ym']) ?>" <?= $filter_to_month === $m['ym'] ? 'selected' : '' ?>><?= h($m['label']) ?></option>
                            <?php endwhile; endif; ?>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex gap-1">
                        <button type="submit" class="btn btn-primary btn-sm flex-grow-1 text-nowrap">
                            <i class="fas fa-filter me-1"></i> Apply Filters
                        </button>
                        <a href="error_view_sales.php" class="btn btn-outline-secondary btn-sm flex-grow-1 text-nowrap">
                            <i class="fas fa-undo me-1"></i> Reset
                        </a>
                    </div>
                    <div class="col-md-4">
                        <span class="text-muted">
                            <i class="fas fa-info-circle me-1"></i>
                            <?php if($entries && $entries->num_rows > 0): ?>
                                <?= $entries->num_rows ?> entries found
                            <?php else: ?>
                                No entries found
                            <?php endif; ?>
                        </span>
                    </div>
                </form>
            </div>
        </div>

        <!-- Error Log Table -->
        <div class="card">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover table-bordered align-middle mb-0 table-striped" id="errorLogTable">
                        <thead>
                            <tr>
                                <th width="50">S.No</th>
                                <th width="100">Week</th>
                                <th width="120">Error Type</th>
                                <th width="120">Error Subtype</th>
                                <th>Client Name</th>
                                <th width="80">Y/N</th>
                                <th width="120">Department</th>
                                <th>Employee Name</th>
                                <th width="150">Comment</th>
                                <th width="120">Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if($entries && $entries->num_rows > 0): ?>
                                <?php $counter = 1; ?>
                                <?php while($row = $entries->fetch_assoc()): ?>
                                <tr>
                                    <td class="fw-bold"><?= $counter++ ?></td>
                                    <td>
                                        <span class="badge bg-primary"><?= h($row['week']) ?></span>
                                    </td>
                                    <td>
                                        <span class="fw-semibold"><?= h($row['error_type']) ?></span>
                                    </td>
                                    <td>
                                        <?php if(!empty($row['error_subtype'])): ?>
                                            <span class="badge bg-info text-dark"><?= h($row['error_subtype']) ?></span>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <span class="fw-semibold"><?= h($row['client']) ?></span>
                                    </td>
                                    <td>
                                        <?php if($row['yn'] === 'Yes'): ?>
                                            <span class="badge bg-success">Yes</span>
                                        <?php elseif($row['yn'] === 'No'): ?>
                                            <span class="badge bg-danger">No</span>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if(!empty($row['department'])): ?>
                                            <span class="badge bg-secondary"><?= h($row['department']) ?></span>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= h($row['employee'] ?: '—') ?></td>
                                    <td><?= h($row['comment'] ?: '—') ?></td>
                                    <td>
                                        <small class="text-muted"><?= h(formatDate($row['created_date'])) ?></small>
                                    </td>
                                </tr>
                                <?php endwhile; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="10" class="text-center py-5">
                                        <div class="text-muted">
                                            <i class="fas fa-clipboard-list fa-3x mb-3"></i>
                                            <h5>No error log entries found</h5>
                                            <p class="mb-0">No entries to display</p>
                                        </div>
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>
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

            // Initialize Select2 for filter dropdowns
            $('.select2-sm').select2({
                width: '100%',
                placeholder: 'Select',
                minimumResultsForSearch: 10
            });

            // Auto-submit form on filter changes
            const filterSelects = document.querySelectorAll('select[name="sort"]');
            filterSelects.forEach(select => {
                select.addEventListener('change', function() {
                    this.form.submit();
                });
            });
        });
        
        // Export to Excel function
        function exportToExcel() {
            const table = document.getElementById('errorLogTable');
            if (!table) return;
            
            // Create a new table for export
            const exportTable = document.createElement('table');
            
            // Clone the header row
            const originalHeader = table.rows[0];
            const exportHeader = document.createElement('tr');
            
            for (let i = 0; i < originalHeader.cells.length; i++) {
                const th = document.createElement('th');
                th.textContent = originalHeader.cells[i].textContent;
                exportHeader.appendChild(th);
            }
            exportTable.appendChild(exportHeader);
            
            // Process data rows
            const dataRows = table.querySelectorAll('tbody tr');
            dataRows.forEach(originalRow => {
                // Skip empty rows (no entries message)
                if (originalRow.cells.length <= 1) return;
                
                const exportRow = document.createElement('tr');
                
                for (let i = 0; i < originalRow.cells.length; i++) {
                    const td = document.createElement('td');
                    const originalCell = originalRow.cells[i];
                    
                    // Extract text content, handling badges and other HTML elements
                    let cellText = '';
                    
                    if (i === 0) { // S.No column
                        cellText = originalCell.textContent.trim();
                    } else if (i === 1) { // Week column (has badge)
                        const badge = originalCell.querySelector('.badge');
                        cellText = badge ? badge.textContent.trim() : originalCell.textContent.trim();
                    } else if (i === 3) { // Error Subtype column (has badge)
                        const badge = originalCell.querySelector('.badge');
                        cellText = badge ? badge.textContent.trim() : originalCell.textContent.trim();
                    } else if (i === 5) { // Y/N column (has badges)
                        const badge = originalCell.querySelector('.badge');
                        cellText = badge ? badge.textContent.trim() : originalCell.textContent.trim();
                    } else if (i === 6) { // Department column (has badge)
                        const badge = originalCell.querySelector('.badge');
                        cellText = badge ? badge.textContent.trim() : originalCell.textContent.trim();
                    } else if (i === 8) { // Date column (has small tag)
                        const small = originalCell.querySelector('small');
                        cellText = small ? small.textContent.trim() : originalCell.textContent.trim();
                    } else {
                        // For other columns, get the text content
                        if (originalCell.querySelector('.fw-semibold')) {
                            cellText = originalCell.querySelector('.fw-semibold').textContent.trim();
                        } else {
                            cellText = originalCell.textContent.trim();
                        }
                    }
                    
                    td.textContent = cellText;
                    exportRow.appendChild(td);
                }
                
                exportTable.appendChild(exportRow);
            });
            
            // Create worksheet
            const ws = XLSX.utils.table_to_sheet(exportTable);
            
            // Set column widths
            const wscols = [
                {wch: 8},   // S.No
                {wch: 15},  // Week
                {wch: 20},  // Error Type
                {wch: 20},  // Error Subtype
                {wch: 30},  // Client Name
                {wch: 10},  // Y/N
                {wch: 20},  // Department
                {wch: 25},  // Employee Name
                {wch: 40},  // Comment
                {wch: 15}   // Date
            ];
            ws['!cols'] = wscols;
            
            const wb = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(wb, ws, "Error Log");
            
            // Generate filename
            const date = new Date().toISOString().slice(0, 10);
            const filename = `Error_Log_${date}.xlsx`;
            
            XLSX.writeFile(wb, filename);
        }
        
        // Quick search in table (client-side)
        document.addEventListener('DOMContentLoaded', function() {
            const searchInput = document.querySelector('input[name="q"]');
            if (searchInput) {
                // Debounce function for performance
                let debounceTimer;
                searchInput.addEventListener('input', function() {
                    clearTimeout(debounceTimer);
                    debounceTimer = setTimeout(() => {
                        const searchTerm = this.value.toLowerCase();
                        const rows = document.querySelectorAll('#errorLogTable tbody tr');
                        
                        rows.forEach(row => {
                            const text = row.textContent.toLowerCase();
                            row.style.display = text.includes(searchTerm) ? '' : 'none';
                        });
                    }, 300);
                });
            }
        });
    </script>
</body>
</html>