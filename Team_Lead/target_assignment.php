<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require 'db.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION['uid'])) {
    header("Location: ../index.php");
    exit;
}

// Ensure process_name column exists in weekly_targets
$check_wt_proc = $mysqli->query("SHOW COLUMNS FROM weekly_targets LIKE 'process_name'");
if ($check_wt_proc && $check_wt_proc->num_rows == 0) {
    $mysqli->query("ALTER TABLE weekly_targets ADD COLUMN process_name VARCHAR(100) NULL DEFAULT NULL AFTER tm_id");
}

function h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function getCurrentFiscalWeekAndYear() {
    $d = new DateTime('today');
    $y = (int)$d->format('Y');
    $m = (int)$d->format('n');
    $fy = ($m < 4) ? ($y - 1) : $y;
    $fiscalStart = new DateTime($fy . '-04-01');
    $cur = clone $fiscalStart;
    $sundays = 0;
    while ($cur < $d) {
        if ($cur->format('w') == 0) $sundays++;
        $cur->modify('+1 day');
    }
    $week = 1 + $sundays;
    // Monday-Saturday of current week
    $wStart = clone $d;
    if ($wStart->format('N') != 1) $wStart->modify('last monday');
    $wEnd = clone $wStart;
    $wEnd->modify('+5 days');
    return [$week, $fy, $wStart->format('Y-m-d'), $wEnd->format('Y-m-d')];
}

list($curr_week, $curr_fy, $curr_w_start, $curr_w_end) = getCurrentFiscalWeekAndYear();

$current_user = $_SESSION['username'] ?? '';
$current_user_id = (int)($_SESSION['uid'] ?? 0);
$stmt_u = $mysqli->prepare("SELECT employee_id, employee_name FROM employee_master WHERE employee_username = ? LIMIT 1");
if ($stmt_u) {
    $stmt_u->bind_param("s", $current_user);
    $stmt_u->execute();
    $u_row = $stmt_u->get_result()->fetch_assoc();
    if ($u_row) {
        $current_user_id = (int)$u_row['employee_id'];
    }
    $stmt_u->close();
}

$success_message = '';
$errors = [];

// Handle Matrix Save
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_matrix') {
    $targets_data = $_POST['targets'] ?? [];
    $mysqli->begin_transaction();
    try {
        foreach ($targets_data as $tm_username => $process_targets) {
            $tm_username = trim((string)$tm_username);
            if ($tm_username === '' || !is_array($process_targets)) continue;

            foreach ($process_targets as $proc_name => $limit) {
                $proc_name = trim((string)$proc_name);
                if ($proc_name === '') continue;
                $limit_str = trim((string)$limit);
                $limit_val = ($limit_str === '') ? 0 : max(0, (int)$limit_str);

                // Check latest target for this (tm_username, proc_name)
                $chk = $mysqli->prepare("SELECT id, target_limit, week_number, year FROM weekly_targets WHERE tm_id = ? AND process_name = ? ORDER BY id DESC LIMIT 1");
                $chk->bind_param("ss", $tm_username, $proc_name);
                $chk->execute();
                $res = $chk->get_result();
                $latest = $res->fetch_assoc();
                $chk->close();

                if ($latest) {
                    if ((int)$latest['target_limit'] !== $limit_val) {
                        // If latest row is in current fiscal week & year, update it; otherwise insert new week row
                        if ((int)$latest['week_number'] === $curr_week && (int)$latest['year'] === $curr_fy) {
                            $upd = $mysqli->prepare("UPDATE weekly_targets SET target_limit = ?, assigned_by = ?, assigned_date = NOW(), status = 'Active' WHERE id = ?");
                            $upd->bind_param("iii", $limit_val, $current_user_id, $latest['id']);
                            $upd->execute();
                            $upd->close();
                        } else {
                            $ins = $mysqli->prepare("INSERT INTO weekly_targets (tl_id, tm_id, process_name, target_limit, from_date, to_date, assigned_by, assigned_date, status, week_number, year) VALUES (0, ?, ?, ?, ?, ?, ?, NOW(), 'Active', ?, ?)");
                            $ins->bind_param("ssissiii", $tm_username, $proc_name, $limit_val, $curr_w_start, $curr_w_end, $current_user_id, $curr_week, $curr_fy);
                            $ins->execute();
                            $ins->close();
                        }
                    }
                } elseif ($limit_val > 0) {
                    $ins = $mysqli->prepare("INSERT INTO weekly_targets (tl_id, tm_id, process_name, target_limit, from_date, to_date, assigned_by, assigned_date, status, week_number, year) VALUES (0, ?, ?, ?, ?, ?, ?, NOW(), 'Active', ?, ?)");
                    $ins->bind_param("ssissiii", $tm_username, $proc_name, $limit_val, $curr_w_start, $curr_w_end, $current_user_id, $curr_week, $curr_fy);
                    $ins->execute();
                    $ins->close();
                }
            }
        }
        $mysqli->commit();
        $success_message = "Targets saved successfully!";
    } catch (Exception $e) {
        $mysqli->rollback();
        $errors[] = "Error saving targets: " . $e->getMessage();
    }
}

// Fetch active UQ Team Members
$tms = [];
$tm_res = $mysqli->query("SELECT employee_id, employee_username, employee_name
                          FROM employee_master
                          WHERE status = 'Active'
                            AND (reporting_manager LIKE '%Bragadeeshwaran%' OR reporting_manager = 'T.G. Bragadeeshwaran')
                          ORDER BY employee_name ASC");
if ($tm_res) {
    while ($r = $tm_res->fetch_assoc()) {
        $tms[] = $r;
    }
}

$selected_tm_username = trim((string)($_GET['tm_id'] ?? ''));

// Filter displayed TMs if a specific TM is selected
$display_tms = $tms;
if ($selected_tm_username !== '') {
    $display_tms = array_values(array_filter($tms, function ($t) use ($selected_tm_username) {
        return $t['employee_username'] === $selected_tm_username;
    }));
}

// UQ Processes (ordered cleanly)
$uq_process_names = [
    'CE', 'LE', 'Front Matter-CE', 'Content-CE', 'Equation-CE', 'Table-CE',
    'Image-CE', 'Reference-CE', 'FQA-CE', 'Sub TL',
    'QC', 'PRE-PAG', 'PAG', 'TEMPLATE', 'TAB/IMG', 'AP', 'AP_CRX', 'CE-REF'
];

// Fetch latest target per (tm_id, process_name) from weekly_targets
$matrix_data = [];
$row_totals = [];
$wt_res = $mysqli->query("SELECT tm_id, process_name, target_limit FROM weekly_targets WHERE process_name IS NOT NULL AND process_name != '' ORDER BY id ASC");
if ($wt_res) {
    while ($w = $wt_res->fetch_assoc()) {
        $u = trim((string)$w['tm_id']);
        $p = trim((string)$w['process_name']);
        $matrix_data[$u][$p] = (int)$w['target_limit'];
    }
}
foreach ($display_tms as $tm) {
    $u = $tm['employee_username'];
    $sum = 0;
    foreach ($uq_process_names as $pn) {
        $sum += (int)($matrix_data[$u][$pn] ?? 0);
    }
    $row_totals[$u] = $sum;
}

require 'header.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Employee Target</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet" />
    <style>
        :root {
            --bg-color: #f4f6f9;
            --card-bg: #ffffff;
            --text-main: #333333;
            --text-muted: #6c757d;
            --border-light: #e0e0e0;
            --border-input: #ced4da;
            --accent-blue: #0d6efd;
            --cell-active-bg: #eef5ff;
            --cell-active-border: #b6d4fe;
        }
        body {
            background-color: var(--bg-color);
            font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
            color: var(--text-main);
        }
        .main-container {
            padding: 4px 16px 24px 16px;
            max-width: 100%;
            margin: 0 auto;
        }
        .page-title-container {
            background: #6c757d;
            color: white;
            padding: 12px 20px;
            border-radius: 12px;
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.08);
        }
        .page-title-container h4 {
            margin: 0;
            font-size: 1.15rem;
            font-weight: 600;
            color: white;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .filter-panel {
            background: var(--card-bg);
            border-radius: 8px;
            padding: 20px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.04);
            margin-bottom: 24px;
            border-left: 4px solid var(--accent-blue);
        }
        .filter-label {
            font-size: 0.75rem;
            font-weight: 700;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 6px;
        }
        .table-container {
            background: var(--card-bg);
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.03);
            overflow-x: auto;
            overflow-y: auto;
            max-height: calc(100vh - 280px);
            border: 1px solid var(--border-light);
        }
        .table {
            margin-bottom: 0;
            border-collapse: separate;
            border-spacing: 0;
            width: 100%;
        }
        .table thead th {
            background-color: #6c757d !important;
            color: #ffffff !important;
            font-weight: 600;
            font-size: 0.75rem;
            line-height: 1.2;
            border-bottom: 1px solid var(--border-light);
            border-right: 1px solid var(--border-light);
            padding: 8px 4px;
            text-align: center;
            vertical-align: middle;
            white-space: nowrap;
            position: sticky;
            top: 0;
            z-index: 10;
        }
        .table tbody td {
            vertical-align: middle;
            border-bottom: 1px solid var(--border-light);
            border-right: 1px solid var(--border-light);
            padding: 6px 4px;
        }
        .col-sno { width: 42px; text-align: center; font-weight: 600; color: #555; }
        .col-total { width: 64px; text-align: center; font-weight: 700; color: #2c3e50; }
        .col-name {
            width: 170px;
            min-width: 150px;
            border-right: 2px solid var(--border-light) !important;
        }
        .emp-name { font-weight: 600; color: #333; font-size: 0.88rem; line-height: 1.2; white-space: nowrap; }
        .emp-id { font-size: 0.72rem; color: #888; margin-top: 2px; }
        .target-cell { padding: 4px 3px !important; min-width: 72px; }
        .target-input {
            width: 100%;
            min-width: 60px;
            height: 32px;
            border: 1px solid var(--border-input);
            border-radius: 4px;
            text-align: center;
            font-size: 0.85rem;
            padding: 2px 3px;
            color: #333;
            background-color: #ffffff;
            outline: none;
        }
        .target-input.has-value {
            background-color: var(--cell-active-bg);
            border-color: var(--cell-active-border);
            font-weight: 600;
            color: #084298;
        }
        .action-footer {
            background: #ffffff;
            border: 1px solid var(--border-light);
            border-radius: 8px;
            padding: 12px 18px;
            margin-top: 14px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
        }
    </style>
</head>
<body>
    <div class="main-container">
        <div class="page-title-container">
            <h4><i class="fas fa-bullseye"></i> Employee Target</h4>
        </div>

        <?php if (!empty($success_message)): ?>
            <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm" role="alert">
                <i class="fas fa-check-circle me-2"></i><?= h($success_message) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm" role="alert">
                <i class="fas fa-exclamation-circle me-2"></i><?= h(implode(' ', $errors)) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Filter Panel -->
        <div class="filter-panel">
            <form method="get" class="row g-2 align-items-end">
                <div class="col-md">
                    <label class="filter-label">Team Member</label>
                    <select name="tm_id" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="">All Team Members (Latest Targets)</option>
                        <?php foreach ($tms as $tm): ?>
                            <option value="<?= h($tm['employee_username']) ?>" <?= $selected_tm_username === $tm['employee_username'] ? 'selected' : '' ?>>
                                <?= h($tm['employee_name']) ?> (<?= h($tm['employee_username']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-auto d-flex align-items-end gap-2">
                    <button type="submit" class="btn btn-primary btn-sm px-4 fw-semibold">
                        <i class="fas fa-filter me-1"></i> Apply Filters
                    </button>
                    <a href="target_assignment.php" class="btn btn-outline-secondary btn-sm px-4">
                        <i class="fas fa-undo me-1"></i> Reset
                    </a>
                </div>
            </form>
        </div>

        <?php if (empty($display_tms)): ?>
            <div class="text-center p-5 bg-white rounded shadow-sm">
                <i class="fas fa-users-slash fa-3x mb-3 text-muted"></i>
                <h5 class="text-secondary">No Team Members Found</h5>
            </div>
        <?php else: ?>
            <form method="post" id="matrixForm">
                <input type="hidden" name="action" value="save_matrix">
                <div class="table-container">
                    <table class="table table-hover">
                        <thead>
                            <tr>
                                <th class="col-sno">S.No</th>
                                <th class="col-total" title="Total Assigned Targets">Total</th>
                                <th class="col-name text-start ps-3">Team Member</th>
                                <?php foreach ($uq_process_names as $proc_name): ?>
                                    <th title="<?= h($proc_name) ?>"><?= h($proc_name) ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php $sno = 1; foreach ($display_tms as $tm):
                                $u = $tm['employee_username'];
                                $emp_total = $row_totals[$u] ?? 0;
                            ?>
                                <tr>
                                    <td class="col-sno"><?= $sno++ ?></td>
                                    <td class="col-total row-total" id="total_<?= h($u) ?>">
                                        <?= $emp_total > 0 ? $emp_total : '-' ?>
                                    </td>
                                    <td class="col-name ps-3">
                                        <div class="emp-name"><?= h($tm['employee_name']) ?></div>
                                        <div class="emp-id"><?= h($u) ?></div>
                                    </td>
                                    <?php foreach ($uq_process_names as $proc_name):
                                        $val = $matrix_data[$u][$proc_name] ?? '';
                                        $has_val = ($val !== '' && (int)$val > 0) ? 'has-value' : '';
                                    ?>
                                        <td class="target-cell">
                                            <input type="number"
                                                   name="targets[<?= h($u) ?>][<?= h($proc_name) ?>]"
                                                   value="<?= h($val) ?>"
                                                   class="target-input <?= $has_val ?>"
                                                   min="0"
                                                   placeholder="-"
                                                   data-emp="<?= h($u) ?>">
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="action-footer">
                    <div class="text-muted small">
                        <i class="fas fa-info-circle me-1 text-primary"></i>
                        Edit any cell directly and click Save. Totals update automatically.
                    </div>
                    <button type="submit" class="btn btn-primary px-5 py-2 fw-semibold">
                        <i class="fas fa-save me-2"></i> Save Targets
                    </button>
                </div>
            </form>
        <?php endif; ?>
    </div>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('.target-input').forEach(function(inp) {
                inp.addEventListener('input', function() {
                    const emp = this.getAttribute('data-emp');
                    const val = parseInt(this.value, 10) || 0;
                    if (val > 0) {
                        this.classList.add('has-value');
                    } else {
                        this.classList.remove('has-value');
                    }
                    let total = 0;
                    document.querySelectorAll('.target-input[data-emp="' + CSS.escape(emp) + '"]').forEach(function(i) {
                        total += parseInt(i.value, 10) || 0;
                    });
                    const totalEl = document.getElementById('total_' + emp);
                    if (totalEl) totalEl.textContent = total > 0 ? total : '-';
                });
            });
        });
    </script>
</body>
</html>
