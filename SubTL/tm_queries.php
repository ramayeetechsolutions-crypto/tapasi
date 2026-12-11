<?php
require 'db.php';
session_start();
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// Get current user from session (make sure you set this during login)
$current_username = $_SESSION['username'] ?? '';
$employee_username = $current_username;

// Prepare SQL query to fetch employee_name
$sql = "SELECT `employee_name` FROM `employee_master` WHERE `employee_username` = ?";
$stmt = $mysqli->prepare($sql);
$stmt->bind_param("s", $employee_username);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $row = $result->fetch_assoc();
    $current_name = $row['employee_name'];
} else {
    $current_name = 'Unknown';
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
    $base = 'tm_queries.php';
    if (!empty($params)) $base .= '?' . http_build_query($params);
    header("Location: $base");
    exit;
}

// Handle POST action for adding queries only
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'add') {
        // Get data from form
        $employee_username = trim($_POST['employee_username'] ?? '');
        $name = trim($_POST['name'] ?? '');
        $query_date = $_POST['query_date'] ?? '';
        $query = trim($_POST['query'] ?? '');
        $client = trim($_POST['client'] ?? '');
        $issue = trim($_POST['issue'] ?? '');
        $article = trim($_POST['article'] ?? '');
        
        // Basic validation
        $errors = [];
        if ($employee_username === '') $errors[] = 'Employee Username is required';
        if ($name === '') $errors[] = 'Name is required';
        if ($query_date === '') $errors[] = 'Date is required';
        if ($query === '') $errors[] = 'Query is required';
        
        if (!empty($errors)) {
            redirect_with(['msg' => implode(', ', $errors), 'type' => 'danger']);
        }
        
        // Validate date format
        if (!strtotime($query_date)) {
            redirect_with(['msg' => 'Invalid date format', 'type' => 'danger']);
        }
        
        // Check if employee exists in employee_master
        $check_stmt = $mysqli->prepare("SELECT employee_id FROM employee_master WHERE employee_username = ? AND status = 'Active'");
        $check_stmt->bind_param("s", $employee_username);
        $check_stmt->execute();
        $check_stmt->store_result();
        
        if ($check_stmt->num_rows === 0) {
            $check_stmt->close();
            redirect_with(['msg' => 'Employee not found or inactive', 'type' => 'danger']);
        }
        $check_stmt->close();
        
        // Insert new query (Puthu columns add panniyachu)
        $stmt = $mysqli->prepare("INSERT INTO queries (employee_username, name, query_date, query, client, issue, article, status) VALUES (?, ?, ?, ?, ?, ?, ?, 'pending')");
        $stmt->bind_param("sssssss", $employee_username, $name, $query_date, $query, $client, $issue, $article);
        
        if ($stmt->execute()) {
            redirect_with(['msg' => "Query submitted successfully", 'type' => 'success']);
        } else {
            redirect_with(['msg' => 'Error submitting query: ' . $stmt->error, 'type' => 'danger']);
        }
        $stmt->close();
    }
    
    redirect_with();
}

// Get filter parameters
$date_from = $_GET['date_from'] ?? '';
$date_to = $_GET['date_to'] ?? '';

// Ensure query_received_date & ce_id columns exist
$chk_qr1 = $mysqli->query("SHOW COLUMNS FROM queries LIKE 'ce_id'");
if ($chk_qr1 && $chk_qr1->num_rows == 0) {
    $mysqli->query("ALTER TABLE queries ADD COLUMN ce_id INT NULL DEFAULT NULL");
}
$chk_qr2 = $mysqli->query("SHOW COLUMNS FROM queries LIKE 'query_received_date'");
if ($chk_qr2 && $chk_qr2->num_rows == 0) {
    $mysqli->query("ALTER TABLE queries ADD COLUMN query_received_date DATE NULL DEFAULT NULL");
}

// Build query to show only current user's queries (Added client, issue, article)
$sql = "SELECT q.id, q.employee_username, q.name, q.query_date, q.query, q.status, 
               q.admin_response, q.response_date, q.created_at,
               q.client, q.issue, q.article, q.query_received_date, q.ce_id
        FROM queries q
        WHERE q.employee_username = ?";
        
$params = [];
$types = 's';
$params[] = $current_username;

// Add date filters
if ($date_from !== '') {
    $sql .= " AND q.query_date >= ?";
    $params[] = $date_from;
    $types .= 's';
}

if ($date_to !== '') {
    $sql .= " AND q.query_date <= ?";
    $params[] = $date_to;
    $types .= 's';
}

$sql .= " ORDER BY q.query_date DESC";

// Execute query
$stmt = $mysqli->prepare($sql);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$queries = $stmt->get_result();

// If query fails, show empty result
if (!$queries) {
    $queries = false;
}

$query_rows = [];
$filter_clients = [];
$filter_issues = [];
$filter_articles = [];
$filter_reasons = [];
$filter_rec_dates = [];
if ($queries) {
    while ($qr = $queries->fetch_assoc()) {
        $query_rows[] = $qr;
        $c_v = trim((string)($qr['client'] ?? ''));
        if ($c_v !== '') $filter_clients[$c_v] = $c_v;
        $i_v = trim((string)($qr['issue'] ?? ''));
        if ($i_v !== '') $filter_issues[$i_v] = $i_v;
        $a_v = trim((string)($qr['article'] ?? ''));
        if ($a_v !== '') $filter_articles[$a_v] = $a_v;
        $r_v = trim((string)($qr['query'] ?? ''));
        if ($r_v !== '') $filter_reasons[$r_v] = $r_v;
        $rd_raw = !empty($qr['query_received_date']) ? $qr['query_received_date'] : (empty($qr['ce_id']) ? ($qr['created_at'] ?? $qr['query_date']) : '');
        $rd_v = $rd_raw !== '' ? trim((string)formatDate($rd_raw)) : '';
        if ($rd_v !== '' && $rd_v !== '—') $filter_rec_dates[$rd_v] = $rd_v;
    }
    natcasesort($filter_clients);
    natcasesort($filter_issues);
    natcasesort($filter_articles);
    natcasesort($filter_reasons);
    natcasesort($filter_rec_dates);
}
?>
<?php require 'header.php';?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Query Management System</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- Global Tapasi Stylesheet -->
    <link rel="stylesheet" href="../custom_style.css?v=<?= file_exists(__DIR__ . '/../custom_style.css') ? filemtime(__DIR__ . '/../custom_style.css') : 1 ?>">
    <style>
        body {
            background-color: #f5f7fa;
            margin: 0;
            padding: 0;
        }
        .main-content {
            padding: 0 16px 24px 16px;
            max-width: 100%;
            margin: 0;
        }
        .container-fluid {
            padding: 0;
        }
        .table th {
            background-color: #6c757d !important;
            color: #ffffff !important;
            border-color: #5a6268 !important;
            white-space: nowrap;
        }
        .table td {
            vertical-align: middle;
        }
        .card {
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.05);
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            margin-bottom: 20px;
            height: 100%;
        }
        .btn-group-sm > .btn {
            padding: 0.25rem 0.5rem;
        }
        .query-text {
            max-height: 100px;
            overflow: hidden;
            text-overflow: ellipsis;
            display: -webkit-box;
            -webkit-line-clamp: 3;
            -webkit-box-orient: vertical;
        }
        .status-badge {
            font-size: 0.75rem;
            padding: 0.25rem 0.5rem;
            border-radius: 0.25rem;
        }
        .status-pending { background-color: #ffc107; color: #000; }
        .status-in_progress { background-color: #0dcaf0; color: #000; }
        .status-resolved { background-color: #198754; color: #fff; }
        .user-info {
            background-color: #6c757d !important;
            color: white;
            padding: 14px 22px;
            border-radius: 12px;
            margin-bottom: 18px;
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.08);
        }
        .btn-submit {
            background: linear-gradient(135deg, #2563eb 0%, #1d4ed8 100%) !important;
            border: none !important;
            border-radius: 8px !important;
            color: #ffffff !important;
            width: 100%;
            padding: 10px 16px !important;
            font-size: 0.88rem !important;
            font-weight: 600 !important;
            box-shadow: 0 2px 6px rgba(37, 99, 235, 0.25);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .btn-submit:hover {
            background: linear-gradient(135deg, #1d4ed8 0%, #1e40af 100%) !important;
            color: #ffffff !important;
            transform: translateY(-1px);
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.35);
        }
        .form-section,
        .table-section {
            background: #ffffff;
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            padding: 22px;
            box-shadow: 0 2px 8px rgba(15, 23, 42, 0.05);
            height: 100%;
        }
        .section-title {
            color: #1e293b !important;
            border-bottom: 1px solid #e2e8f0;
            padding-bottom: 12px;
            margin-bottom: 18px;
            font-weight: 700 !important;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .section-title i {
            color: #2563eb;
        }
        .form-control:focus {
            border-color: #2563eb;
            box-shadow: 0 0 0 0.2rem rgba(37, 99, 235, 0.15);
        }
        .filter-card {
            background: #f8fafc;
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            padding: 14px 16px;
            margin-bottom: 18px;
        }
        .info-box {
            background: linear-gradient(135deg, #eef2ff 0%, #e0e7ff 100%) !important;
            border: 1px solid #e2e8f0;
            border-left: 4px solid #4361ee;
            color: #1e293b;
            padding: 12px 14px;
            border-radius: 10px;
            margin-bottom: 4px;
            text-align: left;
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        .info-box.info-box-name {
            background: linear-gradient(135deg, #ecfeff 0%, #cffafe 100%) !important;
            border-left-color: #06b6d4;
        }
        .info-box:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 10px rgba(15, 23, 42, 0.06);
        }
        .info-box h6 {
            margin: 0 0 3px 0;
            font-size: 0.72rem !important;
            font-weight: 600 !important;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: #64748b !important;
        }
        .info-box h6 i {
            color: #4361ee;
        }
        .info-box.info-box-name h6 i {
            color: #0891b2;
        }
        .info-box p {
            margin: 0;
            font-size: 0.92rem !important;
            font-weight: 700;
            color: #0f172a;
        }
        .queries-table-wrap {
            border: 1px solid #e2e8f0;
            border-radius: 10px;
            overflow-x: auto;
            overflow-y: auto;
            max-height: 500px;
        }
        .queries-table-wrap .table {
            width: 100% !important;
            margin-bottom: 0 !important;
        }
        .query-count-badge {
            font-size: 0.74rem !important;
            padding: 5px 10px !important;
            border-radius: 6px !important;
            font-weight: 600 !important;
        }
        @media (max-width: 768px) {
            .table-section {
                height: auto;
                margin-top: 20px;
            }
        }
    </style>
</head>
<body>
    <div class="main-content" style="padding-top: 0 !important; margin-top: 0 !important;">
        <!-- User Info Panel -->
        <div class="user-info d-flex justify-content-between align-items-center" style="background-color: #6c757d !important; background: #6c757d !important; color: #ffffff !important; padding: 12px 20px !important; border-radius: 12px !important; margin-top: 0 !important; margin-bottom: 20px !important;">
            <div>
                <h5 class="mb-0 text-white" style="color: #ffffff !important; font-size: 1.25rem !important;"><i class="fas fa-user-circle me-2" style="color: #ffffff !important;"></i>Welcome, <?= h($current_name) ?>!</h5>
                <small class="text-white opacity-75" style="color: rgba(255,255,255,0.85) !important;"><i class="fas fa-id-card me-1" style="color: #ffffff !important;"></i><?= h($current_username) ?> | Employee Query Portal</small>
            </div>
            <div>
                <button type="button" class="btn btn-primary fw-semibold shadow-sm" data-bs-toggle="modal" data-bs-target="#submitQueryModal">
                    <i class="fas fa-plus-circle me-1"></i> Submit New Query
                </button>
            </div>
        </div>
        
        <?php if (!empty($_GET['msg'])): ?>
        <div class="alert alert-<?= h($_GET['type'] ?? 'info') ?> alert-dismissible fade show" role="alert">
            <i class="fas fa-info-circle me-2"></i><?= h($_GET['msg']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <div class="container-fluid">
            <div class="row">
                <!-- Main Content: My Query History -->
                <div class="col-12">
                    <div class="table-section">
                        <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                            <h4 class="section-title mb-0 border-0 pb-0"><i class="fas fa-list me-1"></i>My Query History</h4>
                            <span class="badge bg-primary query-count-badge">
                                <?php if($queries): ?>
                                    <?= $queries->num_rows ?> query(ies)
                                <?php else: ?>
                                    0 queries
                                <?php endif; ?>
                            </span>
                        </div>
                        
                        <!-- Date & Column Filters -->
                        <div class="filter-card">
                            <form method="get" class="row g-2 align-items-end">
                                <div class="col-auto">
                                    <label for="date_from" class="form-label mb-1 text-nowrap"><i class="fas fa-calendar-minus me-1"></i> From Date</label>
                                    <input type="date" name="date_from" class="form-control form-control-sm" style="width: 130px;" 
                                           value="<?= h($date_from) ?>" max="<?= date('Y-m-d') ?>">
                                </div>
                                <div class="col-auto">
                                    <label for="date_to" class="form-label mb-1 text-nowrap"><i class="fas fa-calendar-plus me-1"></i> To Date</label>
                                    <input type="date" name="date_to" class="form-control form-control-sm" style="width: 130px;" 
                                           value="<?= h($date_to) ?>" max="<?= date('Y-m-d') ?>">
                                </div>
                                <div class="col-auto">
                                    <label class="form-label mb-1 text-nowrap">Client</label>
                                    <select class="form-select form-select-sm col-filter" data-col="1" style="width: 135px;">
                                        <option value="">All Clients</option>
                                        <?php foreach ($filter_clients as $opt): ?>
                                            <option value="<?= h($opt) ?>"><?= h($opt) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-auto">
                                    <label class="form-label mb-1 text-nowrap">Issue</label>
                                    <select class="form-select form-select-sm col-filter" data-col="2" style="width: 125px;">
                                        <option value="">All Issues</option>
                                        <?php foreach ($filter_issues as $opt): ?>
                                            <option value="<?= h($opt) ?>"><?= h($opt) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-auto">
                                    <label class="form-label mb-1 text-nowrap">Articles</label>
                                    <select class="form-select form-select-sm col-filter" data-col="3" style="width: 125px;">
                                        <option value="">All Articles</option>
                                        <?php foreach ($filter_articles as $opt): ?>
                                            <option value="<?= h($opt) ?>"><?= h($opt) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-auto">
                                    <label class="form-label mb-1 text-nowrap">Query Reason</label>
                                    <select class="form-select form-select-sm col-filter" data-col="4" style="width: 135px;">
                                        <option value="">All Reasons</option>
                                        <?php foreach ($filter_reasons as $opt): ?>
                                            <option value="<?= h($opt) ?>"><?= h($opt) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-auto">
                                    <label class="form-label mb-1 text-nowrap">Query Rec. Date</label>
                                    <select class="form-select form-select-sm col-filter" data-col="5" style="width: 130px;">
                                        <option value="">All Dates</option>
                                        <?php foreach ($filter_rec_dates as $opt): ?>
                                            <option value="<?= h($opt) ?>"><?= h($opt) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-auto d-flex align-items-center gap-2">
                                    <button type="submit" class="btn btn-primary btn-sm text-nowrap">
                                        <i class="fas fa-filter me-1"></i> Apply Filters
                                    </button>
                                    <a href="tm_queries.php" class="btn btn-outline-secondary btn-sm text-nowrap" title="Reset">
                                        <i class="fas fa-undo me-1"></i> Reset
                                    </a>
                                </div>
                            </form>
                        </div>

                        <!-- Queries Table -->
                        <div class="table-responsive queries-table-wrap">
                            <table class="table table-hover align-middle mb-0" id="queriesTable">
                                <thead class="sticky-top">
                                    <tr>
                                        <th width="120">Received Date</th>
                                        <th width="170" style="width: 170px; max-width: 180px;">Client</th>
                                        <th>Issue</th>
                                        <th>Articles</th>
                                        <th>Query Reason</th>
                                        <th width="150">Query Received Date</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if(count($query_rows) > 0): ?>
                                        <?php foreach($query_rows as $row): ?>
                                        <tr>
                                            <!-- Received Date -->
                                            <td>
                                                <small class="fw-bold text-muted"><?= h(formatDate($row['query_date'])) ?></small>
                                            </td>
                                            <!-- Client -->
                                            <td style="color: #0d6efd !important; font-weight: 600; max-width: 180px;"><?= h($row['client'] ?? '—') ?></td>
                                            <!-- Issue -->
                                            <td><?= h($row['issue'] ?? '—') ?></td>
                                            <!-- Articles -->
                                            <td><?= h($row['article'] ?? '—') ?></td>
                                            <!-- Query Reason -->
                                            <td>
                                                <div class="query-text" title="<?= h($row['query']) ?>">
                                                    <?= h($row['query']) ?>
                                                </div>
                                            </td>
                                            <!-- Query Received Date -->
                                            <td>
                                                <?php if (!empty($row['query_received_date'])): ?>
                                                    <small class="fw-bold text-success"><?= h(formatDate($row['query_received_date'])) ?></small>
                                                <?php elseif (!empty($row['ce_id'])): ?>
                                                    <small class="text-muted">—</small>
                                                <?php else: ?>
                                                    <small class="text-muted"><?= h(formatDate($row['created_at'] ?? $row['query_date'])) ?></small>
                                                <?php endif; ?>
                                            </td>
                                        </tr>

                                        <!-- Response Modal -->
                                        <?php if(!empty($row['admin_response'])): ?>
                                        <div class="modal fade" id="responseModal<?= $row['id'] ?>" tabindex="-1">
                                            <div class="modal-dialog modal-lg">
                                                <div class="modal-content">
                                                    <div class="modal-header bg-primary text-white">
                                                        <h5 class="modal-title">
                                                            <i class="fas fa-comment-alt me-2"></i>Response to Query #<?= $row['id'] ?>
                                                        </h5>
                                                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                                    </div>
                                                    <div class="modal-body">
                                                        <div class="row mb-4">
                                                            <div class="col-md-6">
                                                                <div class="card">
                                                                    <div class="card-header bg-light">
                                                                        <strong><i class="fas fa-user me-2"></i>Query Details</strong>
                                                                    </div>
                                                                    <div class="card-body">
                                                                        <p><strong>Date:</strong> <?= h(formatDate($row['query_date'])) ?></p>
                                                                        <p><strong>Status:</strong> 
                                                                            <span class="status-badge status-<?= h($row['status']) ?>">
                                                                                <?= ucfirst(str_replace('_', ' ', $row['status'])) ?>
                                                                            </span>
                                                                        </p>
                                                                        <?php if(!empty($row['response_date'])): ?>
                                                                        <p><strong>Responded:</strong> <?= h(formatDate($row['response_date'])) ?></p>
                                                                        <?php endif; ?>
                                                                    </div>
                                                                </div>
                                                            </div>
                                                        </div>
                                                        
                                                        <div class="mb-3">
                                                            <label class="form-label"><strong><i class="fas fa-question-circle me-2"></i>Your Query:</strong></label>
                                                            <div class="border p-3 bg-light rounded mb-3">
                                                                <?= nl2br(h($row['query'])) ?>
                                                            </div>
                                                        </div>
                                                        
                                                        <div class="mb-3">
                                                            <label class="form-label"><strong><i class="fas fa-reply me-2"></i>Admin Response:</strong></label>
                                                            <div class="border p-3 bg-success text-white rounded">
                                                                <?= nl2br(h($row['admin_response'])) ?>
                                                            </div>
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                                                            <i class="fas fa-times me-1"></i> Close
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="5" class="text-center py-5">
                                                <div class="text-muted">
                                                    <i class="fas fa-inbox fa-3x mb-3"></i>
                                                    <h5>No queries found</h5>
                                                    <p class="mb-0">You haven't submitted any queries yet.</p>
                                                    <small>Submit your first query using the form on the left.</small>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                        
                        <?php if($queries && $queries->num_rows > 0): ?>
                        <div class="mt-3 text-center">
                            <small class="text-muted">
                                <i class="fas fa-info-circle me-1"></i>
                                Showing <?= $queries->num_rows ?> query(ies)
                                <?php if($date_from || $date_to): ?>
                                    (filtered by date range)
                                <?php endif; ?>
                            </small>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Submit New Query Modal -->
    <div class="modal fade" id="submitQueryModal" tabindex="-1" aria-labelledby="submitQueryModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white">
                    <h5 class="modal-title" id="submitQueryModalLabel"><i class="fas fa-edit me-2"></i>Submit New Query</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <div class="info-box">
                                <h6><i class="fas fa-user me-1"></i> Username</h6>
                                <p><?= h($current_username) ?></p>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="info-box info-box-name">
                                <h6><i class="fas fa-id-badge me-1"></i> Name</h6>
                                <p><?= h($current_name) ?></p>
                            </div>
                        </div>
                    </div>

                    <form method="post" autocomplete="off">
                        <input type="hidden" name="action" value="add">
                        <input type="hidden" name="employee_username" value="<?= h($current_username) ?>">
                        <input type="hidden" name="name" value="<?= h($current_name) ?>">

                        <div class="mb-3">
                            <label for="query_date" class="form-label">
                                <i class="fas fa-calendar-alt me-2"></i>Query Date <span class="text-danger">*</span>
                            </label>
                            <input type="date" class="form-control" id="query_date" name="query_date"
                                   value="<?= date('Y-m-d') ?>" required max="<?= date('Y-m-d') ?>">
                        </div>

                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label class="form-label"><i class="fas fa-building me-1"></i>Client</label>
                                <input type="text" class="form-control" name="client" placeholder="Enter Client">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label"><i class="fas fa-book-open me-1"></i>Issue</label>
                                <input type="text" class="form-control" name="issue" placeholder="Enter Issue">
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label"><i class="fas fa-file-alt me-1"></i>Article</label>
                                <input type="text" class="form-control" name="article" placeholder="Enter Article">
                            </div>
                        </div>

                        <div class="mb-3">
                            <label for="query" class="form-label">
                                <i class="fas fa-comment-dots me-2"></i>Query Details <span class="text-danger">*</span>
                            </label>
                            <textarea class="form-control" id="query" name="query" rows="5"
                                      placeholder="Please describe your query in detail. Be specific about your issue or question for better assistance..."
                                      required></textarea>
                            <div class="form-text mt-1">
                                <i class="fas fa-lightbulb me-1"></i> Tips: Include specific details, error messages, and what you've tried.
                            </div>
                        </div>

                        <div class="d-flex justify-content-end gap-2 mt-3">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit" class="btn btn-submit">
                                <i class="fas fa-paper-plane me-2"></i> Submit Query
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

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

            // Set max date for all date inputs to today
            const dateInputs = document.querySelectorAll('input[type="date"]');
            const today = new Date().toISOString().split('T')[0];
            
            dateInputs.forEach(input => {
                input.max = today;
            });

            // Auto-fill current date if empty
            const queryDateInput = document.getElementById('query_date');
            if (queryDateInput && !queryDateInput.value) {
                queryDateInput.value = today;
            }

            // Form validation
            const queryForm = document.querySelector('form[method="post"]');
            if (queryForm) {
                queryForm.addEventListener('submit', function(e) {
                    const queryTextarea = document.getElementById('query');
                    if (queryTextarea && queryTextarea.value.trim().length < 10) {
                        e.preventDefault();
                        const alertDiv = document.createElement('div');
                        alertDiv.className = 'alert alert-warning alert-dismissible fade show';
                        alertDiv.innerHTML = `
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            Please provide more details in your query (at least 10 characters).
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        `;
                        queryForm.insertBefore(alertDiv, queryForm.firstChild);
                        queryTextarea.focus();
                        
                        // Auto-dismiss the new alert
                        setTimeout(() => {
                            if (alertDiv.isConnected) {
                                const bsAlert = new bootstrap.Alert(alertDiv);
                                bsAlert.close();
                            }
                        }, 5000);
                    }
                });
            }

            // Auto-resize textarea as user types
            const textarea = document.getElementById('query');
            if (textarea) {
                textarea.addEventListener('input', function() {
                    this.style.height = 'auto';
                    this.style.height = (this.scrollHeight) + 'px';
                });
            }

            // Scroll to top of table when filter is applied
            const filterForm = document.querySelector('form[method="get"]');
            if (filterForm) {
                filterForm.addEventListener('submit', function() {
                    const tableSection = document.querySelector('.table-section');
                    if (tableSection) {
                        tableSection.scrollTop = 0;
                    }
                });
            }

            // Column header live filters
            const colFilters = document.querySelectorAll('.filter-card .col-filter');
            const queriesTable = document.getElementById('queriesTable');
            const countBadge = document.querySelector('.query-count-badge');
            if (colFilters.length && queriesTable) {
                const applyColFilters = () => {
                    const filters = Array.from(colFilters).map(inp => ({
                        col: parseInt(inp.getAttribute('data-col'), 10),
                        val: inp.value.trim().toLowerCase()
                    }));
                    const rows = queriesTable.querySelectorAll('tbody tr');
                    let visibleCount = 0;
                    rows.forEach(row => {
                        const cells = row.cells;
                        if (cells.length < 6) return;
                        const match = filters.every(f => {
                            if (!f.val) return true;
                            const txt = (cells[f.col].innerText || cells[f.col].textContent || '').trim().toLowerCase();
                            return txt === f.val;
                        });
                        row.style.display = match ? '' : 'none';
                        if (match) visibleCount++;
                    });
                    if (countBadge) {
                        countBadge.textContent = visibleCount + ' query(ies)';
                    }
                };
                colFilters.forEach(sel => sel.addEventListener('change', applyColFilters));
            }
        });
    </script>
</body>
</html>