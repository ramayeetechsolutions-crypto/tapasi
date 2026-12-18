<?php
// Non Production tab partial for jobmgmt_ce.php (only for TPS004)
if (!isset($mysqli) || !($mysqli instanceof mysqli)) {
    return;
}

$np_current_user = trim((string)($_SESSION['username'] ?? ''));
if (strtoupper($np_current_user) !== 'TPS004') {
    return;
}

$np_target_emp_id = 'TPS004';

$np_process_options = [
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

// Handle AJAX process update before any HTML output
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['np_action'] ?? '') === 'update_process') {
    header('Content-Type: application/json');
    $id = (int)($_POST['id'] ?? 0);
    $process_name = trim((string)($_POST['process_name'] ?? ''));
    if ($id > 0 && in_array($process_name, $np_process_options, true)) {
        $stmt = $mysqli->prepare("UPDATE ce_non_production SET process_name = ? WHERE id = ? AND employee_username = ?");
        if ($stmt) {
            $stmt->bind_param("sis", $process_name, $id, $np_target_emp_id);
            $ok = $stmt->execute();
            $stmt->close();
            echo json_encode(['status' => $ok ? 'success' : 'error']);
            exit;
        }
    }
    echo json_encode(['status' => 'error']);
    exit;
}

if (defined('NP_AJAX_ONLY')) {
    return;
}

if (!isset($np_render_mode) || $np_render_mode === 'init') {
if (!function_exists('np_tab_h')) {
    function np_tab_h($s) {
        return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    }
}

$np_flash_msg = '';
$np_flash_type = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['np_action'])) {
    $np_action = $_POST['np_action'];

    if ($np_action === 'add_entry') {
        $entry_date = trim((string)($_POST['entry_date'] ?? ''));
        $process_name = trim((string)($_POST['process_name'] ?? ''));
        $start_time = trim((string)($_POST['start_time'] ?? ''));
        $end_time = trim((string)($_POST['end_time'] ?? ''));
        $remarks = trim((string)($_POST['remarks'] ?? ''));

        if ($entry_date === '' || $process_name === '' || $start_time === '' || $end_time === '') {
            $np_flash_msg = 'Please fill Date, Process, Start Time, and End Time.';
            $np_flash_type = 'danger';
        } elseif (!in_array($process_name, $np_process_options, true)) {
            $np_flash_msg = 'Invalid Process selected.';
            $np_flash_type = 'danger';
        } else {
            $stmt = $mysqli->prepare("INSERT INTO ce_non_production (entry_date, employee_username, process_name, start_time, end_time, remarks) VALUES (?, ?, ?, ?, ?, ?)");
            if ($stmt) {
                $stmt->bind_param("ssssss", $entry_date, $np_target_emp_id, $process_name, $start_time, $end_time, $remarks);
                if ($stmt->execute()) {
                    $np_flash_msg = 'Non-production entry added successfully.';
                    $np_flash_type = 'success';
                } else {
                    $np_flash_msg = 'Failed to add entry: ' . $stmt->error;
                    $np_flash_type = 'danger';
                }
                $stmt->close();
            }
        }
    } elseif ($np_action === 'delete_entry') {
        $id = (int)($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = $mysqli->prepare("DELETE FROM ce_non_production WHERE id = ? AND employee_username = ?");
            if ($stmt) {
                $stmt->bind_param("is", $id, $np_target_emp_id);
                if ($stmt->execute()) {
                    $np_flash_msg = 'Entry deleted.';
                    $np_flash_type = 'success';
                } else {
                    $np_flash_msg = 'Failed to delete entry.';
                    $np_flash_type = 'danger';
                }
                $stmt->close();
            }
        }
    }
}

// Filters: Date, Month, Year, Week
$np_filter_date = trim((string)($_GET['np_date'] ?? ''));
$np_filter_month = trim((string)($_GET['np_month'] ?? ''));
$np_filter_year = trim((string)($_GET['np_year'] ?? ''));
$np_filter_week = trim((string)($_GET['np_week'] ?? ''));

$np_where = ["employee_username = ?"];
$np_types = "s";
$np_params = [$np_target_emp_id];

if ($np_filter_date !== '') {
    $np_where[] = "entry_date = ?";
    $np_types .= "s";
    $np_params[] = $np_filter_date;
}
if ($np_filter_month !== '' && is_numeric($np_filter_month) && (int)$np_filter_month >= 1 && (int)$np_filter_month <= 12) {
    $np_where[] = "MONTH(entry_date) = ?";
    $np_types .= "i";
    $np_params[] = (int)$np_filter_month;
}
if ($np_filter_year !== '' && is_numeric($np_filter_year) && strlen($np_filter_year) === 4) {
    $np_where[] = "YEAR(entry_date) = ?";
    $np_types .= "i";
    $np_params[] = (int)$np_filter_year;
}
if ($np_filter_week !== '' && preg_match('/^(\d{4})-W(\d{2})$/', $np_filter_week, $wk_m)) {
    $np_where[] = "YEARWEEK(entry_date, 3) = ?";
    $np_types .= "i";
    $np_params[] = (int)($wk_m[1] . $wk_m[2]);
}

$np_where_sql = implode(' AND ', $np_where);
$np_rows = [];
$np_total_seconds = 0;

$np_sql = "SELECT id, entry_date, employee_username, process_name, start_time, end_time, remarks
           FROM ce_non_production
           WHERE $np_where_sql
           ORDER BY entry_date DESC, start_time DESC, id DESC";
$np_stmt = $mysqli->prepare($np_sql);
if ($np_stmt) {
    $np_stmt->bind_param($np_types, ...$np_params);
    $np_stmt->execute();
    $np_res = $np_stmt->get_result();
    while ($r = $np_res->fetch_assoc()) {
        $st_ts = strtotime($r['entry_date'] . ' ' . $r['start_time']);
        $et_ts = strtotime($r['entry_date'] . ' ' . $r['end_time']);
        if ($st_ts && $et_ts && $et_ts > $st_ts) {
            $np_total_seconds += ($et_ts - $st_ts);
        }
        $np_rows[] = $r;
    }
    $np_stmt->close();
}

$np_total_hours_fmt = sprintf('%d:%02d hrs', intdiv($np_total_seconds, 3600), intdiv($np_total_seconds % 3600, 60));
$np_year_options = [];
$np_cur_yr = (int)date('Y');
for ($y = $np_cur_yr + 1; $y >= $np_cur_yr - 3; $y--) {
    $np_year_options[] = $y;
}
$np_months_map = [
    1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
    5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
    9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December'
];
if (isset($np_render_mode) && $np_render_mode === 'init') {
    return;
}
}
?>

<?php if (!isset($np_render_mode) || $np_render_mode === 'filter'): ?>
<!-- Non Production Filters (Date, Month, Year, Week) -->
<div class="card mb-3">
    <div class="card-body py-3">
        <form method="GET" class="row g-2 align-items-end">
            <input type="hidden" name="active_tab" value="nonProdPane">
            <div class="col-md-2 col-sm-6">
                <label class="form-label small fw-semibold mb-1">Date</label>
                <input type="date" name="np_date" class="form-control form-control-sm" value="<?= np_tab_h($np_filter_date) ?>">
            </div>
            <div class="col-md-2 col-sm-6">
                <label class="form-label small fw-semibold mb-1">Month</label>
                <select name="np_month" class="form-select form-select-sm">
                    <option value="">All Months</option>
                    <?php foreach ($np_months_map as $m_num => $m_name): ?>
                        <option value="<?= $m_num ?>" <?= ((string)$np_filter_month === (string)$m_num) ? 'selected' : '' ?>>
                            <?= np_tab_h($m_name) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 col-sm-6">
                <label class="form-label small fw-semibold mb-1">Year</label>
                <select name="np_year" class="form-select form-select-sm">
                    <option value="">All Years</option>
                    <?php foreach ($np_year_options as $yr): ?>
                        <option value="<?= $yr ?>" <?= ((string)$np_filter_year === (string)$yr) ? 'selected' : '' ?>>
                            <?= $yr ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2 col-sm-6">
                <label class="form-label small fw-semibold mb-1">Week</label>
                <input type="week" name="np_week" class="form-control form-control-sm" value="<?= np_tab_h($np_filter_week) ?>">
            </div>
            <div class="col-md-4 col-sm-12 d-flex align-items-center justify-content-between gap-2 flex-wrap">
                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm px-3">
                        <i class="fas fa-filter me-1"></i> Apply Filters
                    </button>
                    <a href="jobmgmt_ce.php?active_tab=nonProdPane" class="btn btn-outline-secondary btn-sm px-3">
                        <i class="fas fa-undo me-1"></i> Reset
                    </a>
                </div>
                <div class="d-flex gap-2">
                    <span class="badge bg-secondary">ID: <?= np_tab_h($np_target_emp_id) ?></span>
                    <span class="badge bg-warning text-dark">Total: <?= np_tab_h($np_total_hours_fmt) ?></span>
                </div>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php if (!isset($np_render_mode) || $np_render_mode === 'body'): ?>
<?php if ($np_flash_msg !== ''): ?>
    <div class="alert alert-<?= np_tab_h($np_flash_type) ?> alert-dismissible fade show py-2 mb-3" role="alert">
        <?= np_tab_h($np_flash_msg) ?>
        <button type="button" class="btn-close py-2" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<!-- Add Non Production Entry -->
<div class="card mb-3">
    <div class="card-body py-3">
        <form method="POST" action="jobmgmt_ce.php?active_tab=nonProdPane" class="row g-2 align-items-end">
            <input type="hidden" name="np_action" value="add_entry">
            <div class="col-md-2 col-sm-6">
                <label class="form-label small fw-semibold mb-1">Date *</label>
                <input type="date" name="entry_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required>
            </div>
            <div class="col-md-1 col-sm-6">
                <label class="form-label small fw-semibold mb-1">ID</label>
                <input type="text" class="form-control form-control-sm bg-light fw-bold" value="<?= np_tab_h($np_target_emp_id) ?>" readonly>
            </div>
            <div class="col-md-3 col-sm-6">
                <label class="form-label small fw-semibold mb-1">Process *</label>
                <select name="process_name" class="form-select form-select-sm" required>
                    <option value="">-- Select Process --</option>
                    <?php foreach ($np_process_options as $opt): ?>
                        <option value="<?= np_tab_h($opt) ?>"><?= np_tab_h($opt) ?></option>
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
</div>

<!-- Non Production Table -->
<div class="card">
    <div class="card-body p-0">
        <div class="table-responsive" style="max-height:650px; overflow:auto;">
            <table class="table table-hover table-striped table-bordered align-middle mb-0">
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
                    <?php if (!empty($np_rows)): ?>
                        <?php foreach ($np_rows as $row): ?>
                            <tr>
                                <td class="fw-semibold text-nowrap"><?= date('d-M-Y', strtotime($row['entry_date'])) ?></td>
                                <td><span class="badge bg-secondary"><?= np_tab_h($row['employee_username']) ?></span></td>
                                <td>
                                    <select class="form-select form-select-sm" style="min-width: 210px;"
                                            onchange="updateNonProdProcess(<?= (int)$row['id'] ?>, this)">
                                        <?php foreach ($np_process_options as $opt): ?>
                                            <option value="<?= np_tab_h($opt) ?>" <?= ($row['process_name'] === $opt) ? 'selected' : '' ?>>
                                                <?= np_tab_h($opt) ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td class="text-nowrap"><?= date('g:i A', strtotime($row['start_time'])) ?></td>
                                <td class="text-nowrap"><?= date('g:i A', strtotime($row['end_time'])) ?></td>
                                <td><?= $row['remarks'] !== '' && $row['remarks'] !== null ? np_tab_h($row['remarks']) : '<span class="text-muted">-</span>' ?></td>
                                <td>
                                    <form method="POST" action="jobmgmt_ce.php?active_tab=nonProdPane" onsubmit="return confirm('Delete this entry?');" class="d-inline">
                                        <input type="hidden" name="np_action" value="delete_entry">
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
    formData.append('np_action', 'update_process');
    formData.append('id', id);
    formData.append('process_name', selectEl.value);

    selectEl.disabled = true;
    fetch('jobmgmt_ce.php', {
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
<?php endif; ?>
