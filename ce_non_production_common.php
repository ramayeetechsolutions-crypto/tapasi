<?php
// Shared Non Production page for CE Report (only for TPS004)
if (!headers_sent() && session_status() === PHP_SESSION_NONE) {
    session_start();
}

$current_user = trim((string)($_SESSION['username'] ?? ''));
if ($current_user === '') {
    echo "<div class='container mt-4'><div class='alert alert-danger'>Session expired. Please log in again.</div></div>";
    return;
}

if (strtoupper($current_user) !== 'TPS004') {
    echo "<div class='container mt-4'><div class='alert alert-danger'><i class='fas fa-lock me-2'></i>Access Denied: Non Production page is only available for TPS004.</div></div>";
    return;
}

$target_emp_id = 'TPS004';

$process_options = [
    'Word count updated',
    'File allocate',
    'Download',
    'Upload',
    'Download/Upload',
    'PDF to word converstion',
    'Word Problem',
    'KARE-Invoice',
    'Monthly Invoice',
    'Meeting report',
    'Monthly report',
    'Attendance Report',
    'Equation',
    'Preparing monthly report',
    'Mail related',
    'Asking for Query',
    'SS file status',
    'Meeting',
    'Break',
    'Others',
    'Common report updated',
];

// Ensure table exists
$mysqli->query("CREATE TABLE IF NOT EXISTS ce_non_production (
    id INT AUTO_INCREMENT PRIMARY KEY,
    entry_date DATE NOT NULL,
    employee_username VARCHAR(50) NOT NULL DEFAULT 'TPS004',
    process_name VARCHAR(150) NOT NULL,
    start_time TIME NOT NULL,
    end_time TIME NOT NULL,
    remarks TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_emp_date (employee_username, entry_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

function np_h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

// Handle POST actions (Add / Update Process / Delete)
$flash_msg = '';
$flash_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'add_entry') {
        $entry_date = trim((string)($_POST['entry_date'] ?? ''));
        $process_name = trim((string)($_POST['process_name'] ?? ''));
        $start_time = trim((string)($_POST['start_time'] ?? ''));
        $end_time = trim((string)($_POST['end_time'] ?? ''));
        $remarks = trim((string)($_POST['remarks'] ?? ''));

        if ($entry_date === '' || $process_name === '' || $start_time === '' || $end_time === '') {
            $flash_msg = 'Please fill Date, Process, Start Time, and End Time.';
            $flash_type = 'danger';
        } elseif (!in_array($process_name, $process_options, true)) {
            $flash_msg = 'Invalid Process selected.';
            $flash_type = 'danger';
        } else {
            $stmt = $mysqli->prepare("INSERT INTO ce_non_production (entry_date, employee_username, process_name, start_time, end_time, remarks) VALUES (?, ?, ?, ?, ?, ?)");
            if ($stmt) {
                $stmt->bind_param("ssssss", $entry_date, $target_emp_id, $process_name, $start_time, $end_time, $remarks);
                if ($stmt->execute()) {
                    $flash_msg = 'Non-production entry added successfully.';
                    $flash_type = 'success';
                } else {
                    $flash_msg = 'Failed to add entry: ' . $stmt->error;
                    $flash_type = 'danger';
                }
                $stmt->close();
            }
        }
    } elseif ($action === 'update_process') {
        header('Content-Type: application/json');
        $id = (int)($_POST['id'] ?? 0);
        $process_name = trim((string)($_POST['process_name'] ?? ''));
        if ($id > 0 && in_array($process_name, $process_options, true)) {
            $stmt = $mysqli->prepare("UPDATE ce_non_production SET process_name = ? WHERE id = ? AND employee_username = ?");
            if ($stmt) {
                $stmt->bind_param("sis", $process_name, $id, $target_emp_id);
                $ok = $stmt->execute();
                $stmt->close();
                echo json_encode(['status' => $ok ? 'success' : 'error']);
                exit;
            }
        }
        echo json_encode(['status' => 'error']);
        exit;
    } elseif ($action === 'delete_entry') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $mysqli->prepare("DELETE FROM ce_non_production WHERE id = ? AND employee_username = ?");
            if ($stmt) {
                $stmt->bind_param("is", $id, $target_emp_id);
                if ($stmt->execute()) {
                    $flash_msg = 'Entry deleted.';
                    $flash_type = 'success';
                } else {
                    $flash_msg = 'Failed to delete entry.';
                    $flash_type = 'danger';
                }
                $stmt->close();
            }
        }
    }
}

// Filters: Date, Month, Year, Week
$filter_date = trim((string)($_GET['filter_date'] ?? ''));
$filter_month = trim((string)($_GET['filter_month'] ?? ''));
$filter_year = trim((string)($_GET['filter_year'] ?? ''));
$filter_week = trim((string)($_GET['filter_week'] ?? ''));

$where_clauses = ["employee_username = ?"];
$bind_types = "s";
$bind_params = [$target_emp_id];

if ($filter_date !== '') {
    $where_clauses[] = "entry_date = ?";
    $bind_types .= "s";
    $bind_params[] = $filter_date;
}
if ($filter_month !== '' && is_numeric($filter_month) && (int)$filter_month >= 1 && (int)$filter_month <= 12) {
    $where_clauses[] = "MONTH(entry_date) = ?";
    $bind_types .= "i";
    $bind_params[] = (int)$filter_month;
}
if ($filter_year !== '' && is_numeric($filter_year) && strlen($filter_year) === 4) {
    $where_clauses[] = "YEAR(entry_date) = ?";
    $bind_types .= "i";
    $bind_params[] = (int)$filter_year;
}
if ($filter_week !== '' && preg_match('/^(\d{4})-W(\d{2})$/', $filter_week, $wk_m)) {
    $iso_year_week = $wk_m[1] . $wk_m[2];
    $where_clauses[] = "YEARWEEK(entry_date, 3) = ?";
    $bind_types .= "i";
    $bind_params[] = (int)$iso_year_week;
}

$where_sql = implode(' AND ', $where_clauses);
$rows = [];
$total_seconds = 0;

$sql = "SELECT id, entry_date, employee_username, process_name, start_time, end_time, remarks
        FROM ce_non_production
        WHERE $where_sql
        ORDER BY entry_date DESC, start_time DESC, id DESC";
$stmt = $mysqli->prepare($sql);
if ($stmt) {
    $stmt->bind_param($bind_types, ...$bind_params);
    $stmt->execute();
    $res = $stmt->get_result();
    while ($r = $res->fetch_assoc()) {
        $st_ts = strtotime($r['entry_date'] . ' ' . $r['start_time']);
        $et_ts = strtotime($r['entry_date'] . ' ' . $r['end_time']);
        if ($st_ts && $et_ts && $et_ts > $st_ts) {
            $total_seconds += ($et_ts - $st_ts);
        }
        $rows[] = $r;
    }
    $stmt->close();
}

$total_hours_fmt = sprintf('%d:%02d hrs', intdiv($total_seconds, 3600), intdiv($total_seconds % 3600, 60));

// Available years for Year filter
$year_options = [];
$cur_yr = (int)date('Y');
for ($y = $cur_yr + 1; $y >= $cur_yr - 3; $y--) {
    $year_options[] = $y;
}
$months_map = [
    1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
    5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
    9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December'
];
?>

<style>
    .np-page-banner {
        background: var(--ash, #5e6b77);
        color: #ffffff;
        padding: 14px 20px;
        border-radius: 10px;
        margin-bottom: 18px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 10px;
    }
    .np-page-banner h4 {
        margin: 0;
        font-weight: 700;
        font-size: 1.15rem;
        color: #ffffff !important;
    }
    .np-card {
        background: #ffffff;
        border: 1px solid #e5e7eb;
        border-radius: 10px;
        box-shadow: 0 2px 6px rgba(0,0,0,0.04);
        margin-bottom: 18px;
    }
    .np-table thead th {
        background-color: #5e6b77 !important;
        color: #ffffff !important;
        font-size: 0.78rem;
        text-transform: uppercase;
        letter-spacing: 0.4px;
        border: none !important;
        white-space: nowrap;
        padding: 10px 12px;
    }
    .np-table tbody td {
        vertical-align: middle;
        font-size: 0.875rem;
        padding: 8px 12px;
    }
    .np-process-select {
        min-width: 210px;
        font-size: 0.85rem;
    }
</style>

<div class="container-fluid px-4 py-3">
    <div class="np-page-banner">
        <h4><i class="fas fa-clipboard-list me-2"></i>CE Report — Non Production</h4>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <span class="badge bg-light text-dark px-3 py-2">ID: <?= np_h($target_emp_id) ?></span>
            <span class="badge bg-info text-dark px-3 py-2">Entries: <?= count($rows) ?></span>
            <span class="badge bg-warning text-dark px-3 py-2">Total: <?= np_h($total_hours_fmt) ?></span>
            <a href="jobmgmt_ce.php" class="btn btn-light btn-sm fw-semibold ms-1">
                <i class="fas fa-arrow-left me-1"></i> Back to CE Report
            </a>
        </div>
    </div>

    <?php if ($flash_msg !== ''): ?>
        <div class="alert alert-<?= np_h($flash_type) ?> alert-dismissible fade show" role="alert">
            <?= np_h($flash_msg) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- Filters Card (Date, Month, Year, Week) -->
    <div class="np-card p-3">
        <form method="GET" class="row g-3 align-items-end">
            <div class="col-md-2 col-sm-6">
                <label class="form-label small fw-semibold mb-1">Date</label>
                <input type="date" name="filter_date" class="form-control form-control-sm" value="<?= np_h($filter_date) ?>">
            </div>
            <div class="col-md-2 col-sm-6">
                <label class="form-label small fw-semibold mb-1">Month</label>
                <select name="filter_month" class="form-select form-select-sm">
                    <option value="">All Months</option>
                    <?php foreach ($months_map as $m_num => $m_name): ?>
                        <option value="<?= $m_num ?>" <?= ((string)$filter_month === (string)$m_num) ? 'selected' : '' ?>>
                            <?= np_h($m_name) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 col-sm-6">
                <label class="form-label small fw-semibold mb-1">Year</label>
                <select name="filter_year" class="form-select form-select-sm">
                    <option value="">All Years</option>
                    <?php foreach ($year_options as $yr): ?>
                        <option value="<?= $yr ?>" <?= ((string)$filter_year === (string)$yr) ? 'selected' : '' ?>>
                            <?= $yr ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 col-sm-6">
                <label class="form-label small fw-semibold mb-1">Week</label>
                <input type="week" name="filter_week" class="form-control form-control-sm" value="<?= np_h($filter_week) ?>">
            </div>
            <div class="col-md-4 col-sm-12 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm px-3">
                    <i class="fas fa-filter me-1"></i> Apply Filters
                </button>
                <a href="<?= np_h(basename($_SERVER['PHP_SELF'])) ?>" class="btn btn-outline-secondary btn-sm px-3">
                    <i class="fas fa-undo me-1"></i> Reset
                </a>
            </div>
        </form>
    </div>

    <!-- Add Non-Production Entry Card -->
    <div class="np-card p-3">
        <h6 class="fw-bold mb-3 text-secondary"><i class="fas fa-plus-circle me-1"></i> Add Non Production Entry</h6>
        <form method="POST" class="row g-2 align-items-end">
            <input type="hidden" name="action" value="add_entry">
            <div class="col-md-2 col-sm-6">
                <label class="form-label small fw-semibold mb-1">Date *</label>
                <input type="date" name="entry_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required>
            </div>
            <div class="col-md-1 col-sm-6">
                <label class="form-label small fw-semibold mb-1">ID</label>
                <input type="text" class="form-control form-control-sm bg-light fw-bold" value="<?= np_h($target_emp_id) ?>" readonly>
            </div>
            <div class="col-md-3 col-sm-6">
                <label class="form-label small fw-semibold mb-1">Process *</label>
                <select name="process_name" class="form-select form-select-sm" required>
                    <option value="">-- Select Process --</option>
                    <?php foreach ($process_options as $opt): ?>
                        <option value="<?= np_h($opt) ?>"><?= np_h($opt) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-1 col-sm-6">
                <label class="form-label small fw-semibold mb-1">Start Time *</label>
                <input type="time" name="start_time" class="form-control form-control-sm" required>
            </div>
            <div class="col-md-1 col-sm-6">
                <label class="form-label small fw-semibold mb-1">End Time *</label>
                <input type="time" name="end_time" class="form-control form-control-sm" required>
            </div>
            <div class="col-md-3 col-sm-6">
                <label class="form-label small fw-semibold mb-1">Remarks</label>
                <input type="text" name="remarks" class="form-control form-control-sm" placeholder="Enter remarks">
            </div>
            <div class="col-md-1 col-sm-12">
                <button type="submit" class="btn btn-success btn-sm w-100">
                    <i class="fas fa-plus"></i> Add
                </button>
            </div>
        </form>
    </div>

    <!-- Non Production Table -->
    <div class="np-card overflow-hidden">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 np-table">
                <thead>
                    <tr>
                        <th>Date</th>
                        <th>ID</th>
                        <th>Process</th>
                        <th>Start Time</th>
                        <th>End Time</th>
                        <th>Remarks</th>
                        <th style="width: 80px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($rows)): ?>
                        <?php foreach ($rows as $row): ?>
                            <tr>
                                <td class="fw-semibold text-nowrap"><?= date('d-M-Y', strtotime($row['entry_date'])) ?></td>
                                <td><span class="badge bg-secondary"><?= np_h($row['employee_username']) ?></span></td>
                                <td>
                                    <select class="form-select form-select-sm np-process-select"
                                            onchange="updateNonProdProcess(<?= (int)$row['id'] ?>, this)">
                                        <?php foreach ($process_options as $opt): ?>
                                            <option value="<?= np_h($opt) ?>" <?= ($row['process_name'] === $opt) ? 'selected' : '' ?>>
                                                <?= np_h($opt) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td class="text-nowrap"><?= date('g:i A', strtotime($row['start_time'])) ?></td>
                                <td class="text-nowrap"><?= date('g:i A', strtotime($row['end_time'])) ?></td>
                                <td><?= $row['remarks'] !== '' && $row['remarks'] !== null ? np_h($row['remarks']) : '<span class="text-muted">-</span>' ?></td>
                                <td>
                                    <form method="POST" onsubmit="return confirm('Delete this entry?');" class="d-inline">
                                        <input type="hidden" name="action" value="delete_entry">
                                        <input type="hidden" name="id" value="<?= (int)$row['id'] ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm" title="Delete">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="text-center py-4 text-muted">No non-production records found.</td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
function updateNonProdProcess(id, selectEl) {
    const formData = new FormData();
    formData.append('action', 'update_process');
    formData.append('id', id);
    formData.append('process_name', selectEl.value);

    selectEl.disabled = true;
    fetch(window.location.href, {
        method: 'POST',
        body: formData
    })
    .then(r => r.json())
    .then(data => {
        selectEl.disabled = false;
        if (data.status === 'success') {
            selectEl.classList.add('border-success');
            setTimeout(() => selectEl.classList.remove('border-success'), 1200);
        } else {
            alert('Failed to update process.');
        }
    })
    .catch(() => {
        selectEl.disabled = false;
        alert('Error updating process.');
    });
}
</script>
