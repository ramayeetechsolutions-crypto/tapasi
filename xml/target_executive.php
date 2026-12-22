<?php
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require 'db.php';
if (session_status() === PHP_SESSION_NONE) { 
    session_start(); 
}

// Check if user is logged in
if (!isset($_SESSION['uid'])) {
    header("Location: ../index.php");
    exit;
}

$current_user = $_SESSION['username'] ?? '';

// Get current user details
$sql = "SELECT `employee_name`, `employee_id`, `user_role_id` FROM `employee_master` WHERE `employee_username` = ?";
$stmt = $mysqli->prepare($sql);
$stmt->bind_param("s", $current_user);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $row = $result->fetch_assoc();
    $current_user_name = $row['employee_name'];
    $current_user_id = $row['employee_id'] ?? 0;
}
$stmt->close();

// Ensure daily_production_remarks_xml table exists (stores 1 remark + lock status per employee per date)
$mysqli->query("CREATE TABLE IF NOT EXISTS `daily_production_remarks_xml` (
    `id` INT(11) NOT NULL AUTO_INCREMENT,
    `tm_id` INT(11) NOT NULL,
    `target_date` DATE NOT NULL,
    `remarks` TEXT DEFAULT NULL,
    `is_locked` TINYINT(1) NOT NULL DEFAULT 1,
    `submitted_by` VARCHAR(50) DEFAULT NULL,
    `submitted_at` DATETIME DEFAULT NULL,
    `unlocked_by` VARCHAR(50) DEFAULT NULL,
    `unlocked_at` DATETIME DEFAULT NULL,
    `updated_by` VARCHAR(50) DEFAULT NULL,
    `updated_at` DATETIME DEFAULT NULL,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uniq_tm_date` (`tm_id`, `target_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// Ensure unlock request columns exist on existing table
$chk_ur = $mysqli->query("SHOW COLUMNS FROM `daily_production_remarks_xml` LIKE 'unlock_requested'");
if ($chk_ur && $chk_ur->num_rows === 0) {
    $mysqli->query("ALTER TABLE `daily_production_remarks_xml`
        ADD COLUMN `unlock_requested` TINYINT(1) NOT NULL DEFAULT 0 AFTER `is_locked`,
        ADD COLUMN `unlock_reason` VARCHAR(500) DEFAULT NULL AFTER `unlock_requested`,
        ADD COLUMN `unlock_requested_at` DATETIME DEFAULT NULL AFTER `unlock_reason`");
}
$chk_oh = $mysqli->query("SHOW COLUMNS FROM `daily_production_remarks_xml` LIKE 'others_hours'");
if ($chk_oh && $chk_oh->num_rows === 0) {
    $mysqli->query("ALTER TABLE `daily_production_remarks_xml` ADD COLUMN `others_hours` DECIMAL(6,2) NOT NULL DEFAULT 0 AFTER `remarks`");
}

$user_role_session = $_SESSION['role_name'] ?? '';
$is_tl_user = in_array($user_role_session, ['TL', 'Sub TL']);

// Helper to check if a date entry is locked for an employee
function isProductionLocked($mysqli, $tm_id, $date) {
    // Today (or future) is never locked for entry
    if ($date >= date('Y-m-d')) {
        return false;
    }

    // Past dates are locked by default unless explicitly unlocked by a TL
    $st = $mysqli->prepare("SELECT is_locked, unlocked_by FROM daily_production_remarks_xml WHERE tm_id = ? AND target_date = ? LIMIT 1");
    if ($st) {
        $st->bind_param("is", $tm_id, $date);
        $st->execute();
        $res = $st->get_result();
        if ($r = $res->fetch_assoc()) {
            $st->close();
            $is_unlocked_by_tl = ((int)$r['is_locked'] === 0 && !empty($r['unlocked_by']));
            return !$is_unlocked_by_tl;
        }
        $st->close();
    }

    // No row for a past date -> locked (must request TL unlock)
    return true;
}

// Helper functions
function h($s) { 
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); 
}

// Set target date filter (defaults to today)
$target_date = $_GET['target_date'] ?? date('Y-m-d');

// Handle form submission (Saving Completed Counts or Requesting Unlock)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'request_unlock') {
    $req_date = trim($_POST['target_date'] ?? '');
    $req_reason = trim($_POST['unlock_reason'] ?? '');
    if ($req_date !== '' && $current_user_id > 0) {
        $st_req = $mysqli->prepare("INSERT INTO daily_production_remarks_xml (tm_id, target_date, is_locked, unlock_requested, unlock_reason, unlock_requested_at)
                                    VALUES (?, ?, 1, 1, ?, NOW())
                                    ON DUPLICATE KEY UPDATE is_locked = 1, unlock_requested = 1, unlock_reason = VALUES(unlock_reason), unlock_requested_at = NOW()");
        if ($st_req) {
            $st_req->bind_param("iss", $current_user_id, $req_date, $req_reason);
            $st_req->execute();
            $st_req->close();
            $formatted_date = date('d M Y', strtotime($req_date));
            $success_message = "Unlock request for {$formatted_date} has been sent to your Team Leader.";
        }
    }
    $target_date = $req_date ?: $target_date;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'save_production') {
    $post_date = $_POST['target_date'];
    $completed_counts = $_POST['completed_counts'] ?? [];
    $post_remarks = trim($_POST['remarks'] ?? '');
    $post_others_hours = (isset($_POST['others_check']) && $_POST['others_check'] == '1')
        ? max(0, round((float)($_POST['others_hours'] ?? 0), 2))
        : 0;
    $is_today_post = ($post_date === date('Y-m-d'));

    if (!$is_tl_user && !$is_today_post && isProductionLocked($mysqli, $current_user_id, $post_date)) {
        $error_message = "This production entry is already submitted and locked. Please request your Team Leader to unlock it for editing.";
    } else {
        $mysqli->begin_transaction();
        try {
            foreach ($completed_counts as $proc_id => $achieved) {
                $proc_id = (int)$proc_id;
                $achieved = trim($achieved);
                
                // If empty, treat as 0
                $achieved_val = ($achieved === '') ? 0 : (int)$achieved;
                
                if ($achieved_val >= 0) {
                    // Check if a daily production record already exists for THIS DATE in the NEW TABLE
                    $check_stmt = $mysqli->prepare("SELECT id FROM daily_achieved_xml WHERE tm_id = ? AND process_id = ? AND target_date = ?");
                    $check_stmt->bind_param("iis", $current_user_id, $proc_id, $post_date);
                    $check_stmt->execute();
                    $res = $check_stmt->get_result();
                    
                    if ($res->num_rows > 0) {
                        // Update existing daily achieved record
                        $row = $res->fetch_assoc();
                        $upd_stmt = $mysqli->prepare("UPDATE daily_achieved_xml SET achieved_target = ? WHERE id = ?");
                        $upd_stmt->bind_param("ii", $achieved_val, $row['id']);
                        $upd_stmt->execute();
                        $upd_stmt->close();
                    } else {
                        // Insert new daily achieved record into the NEW TABLE
                        if ($achieved_val > 0) {
                            $ins_stmt = $mysqli->prepare("INSERT INTO daily_achieved_xml (tm_id, process_id, achieved_target, target_date, entry_date, status) VALUES (?, ?, ?, ?, NOW(), 'Active')");
                            $ins_stmt->bind_param("iiis", $current_user_id, $proc_id, $achieved_val, $post_date);
                            $ins_stmt->execute();
                            $ins_stmt->close();
                        }
                    }
                    $check_stmt->close();
                }
            }

            // Current date remains unlocked (is_locked = 0); past dates auto-lock after save (is_locked = 1)
            $save_lock_val = $is_today_post ? 0 : 1;
            $rem_stmt = $mysqli->prepare("INSERT INTO daily_production_remarks_xml (tm_id, target_date, remarks, others_hours, is_locked, unlock_requested, unlock_reason, unlock_requested_at, submitted_by, submitted_at)
                                          VALUES (?, ?, ?, ?, ?, 0, NULL, NULL, ?, NOW())
                                          ON DUPLICATE KEY UPDATE remarks = VALUES(remarks), others_hours = VALUES(others_hours), is_locked = VALUES(is_locked), unlock_requested = 0, unlock_reason = NULL, unlock_requested_at = NULL, submitted_by = VALUES(submitted_by), submitted_at = NOW()");
            if ($rem_stmt) {
                $rem_stmt->bind_param("issdis", $current_user_id, $post_date, $post_remarks, $post_others_hours, $save_lock_val, $current_user);
                $rem_stmt->execute();
                $rem_stmt->close();
            }

            $mysqli->commit();
            $formatted_date = date('d M Y', strtotime($post_date));
            if ($is_today_post) {
                $success_message = "Your completed job counts for {$formatted_date} have been saved! You can continue editing today's entry anytime.";
            } else {
                $success_message = "Your completed job counts for {$formatted_date} have been saved and locked successfully!";
            }
        } catch (Exception $e) {
            $mysqli->rollback();
            $errors[] = "Error saving production: " . $e->getMessage();
        }
    }
}

// Define Processes (25 columns in exact requested order)
$processes = [
    ['process_id' => 14, 'process_name' => 'NLM'],
    ['process_id' => 6,  'process_name' => 'JATS'],
    ['process_id' => 15, 'process_name' => 'Clockss'],
    ['process_id' => 16, 'process_name' => 'Scielo'],
    ['process_id' => 17, 'process_name' => 'EBSCO'],
    ['process_id' => 18, 'process_name' => 'XML Medium'],
    ['process_id' => 19, 'process_name' => 'XML Complex'],
    ['process_id' => 20, 'process_name' => 'XML QC'],
    ['process_id' => 4,  'process_name' => 'AOP'],
    ['process_id' => 21, 'process_name' => 'Pubmed'],
    ['process_id' => 22, 'process_name' => 'Biblat'],
    ['process_id' => 23, 'process_name' => 'DOAJ'],
    ['process_id' => 24, 'process_name' => 'OCR'],
    ['process_id' => 5,  'process_name' => 'DOAJ/Pubmed/Biblat/AOP QC'],
    ['process_id' => 13, 'process_name' => 'HTML'],
    ['process_id' => 25, 'process_name' => 'New HTML'],
    ['process_id' => 26, 'process_name' => 'Direct HTML'],
    ['process_id' => 27, 'process_name' => 'HTML QC'],
    ['process_id' => 11, 'process_name' => 'PMC JATS'],
    ['process_id' => 28, 'process_name' => 'PMC JATS Complex'],
    ['process_id' => 3,  'process_name' => 'PMC JATS QC'],
    ['process_id' => 10, 'process_name' => 'Word process'],
    ['process_id' => 8,  'process_name' => 'Table Medium'],
    ['process_id' => 29, 'process_name' => 'Table Complex'],
    ['process_id' => 9,  'process_name' => 'Table QC'],
];

// Combine Fixed Targets with Daily Production Data
$my_data = [];

// 1. Fetch Fixed Targets assigned by the TL from `daily_targets_xml` (Latest Target based on MAX id)
$query_fixed = "
    SELECT t1.process_id, t1.target_limit 
    FROM daily_targets_xml t1
    INNER JOIN (
        SELECT process_id, MAX(id) as latest_id 
        FROM daily_targets_xml 
        WHERE tm_id = ? 
        GROUP BY process_id
    ) t2 ON t1.id = t2.latest_id
";
$stmt_fixed = $mysqli->prepare($query_fixed);
$stmt_fixed->bind_param("i", $current_user_id);
$stmt_fixed->execute();
$res_fixed = $stmt_fixed->get_result();

while ($row = $res_fixed->fetch_assoc()) {
    $my_data[$row['process_id']] = [
        'limit' => $row['target_limit'],
        'achieved' => 0
    ];
}
$stmt_fixed->close();

// 2. Fetch Completed Targets (Achieved) for the Selected Date from `daily_achieved_xml`
$stmt_daily = $mysqli->prepare("SELECT process_id, achieved_target FROM daily_achieved_xml WHERE target_date = ? AND tm_id = ?");
$stmt_daily->bind_param("si", $target_date, $current_user_id);
$stmt_daily->execute();
$res_daily = $stmt_daily->get_result();

while ($row = $res_daily->fetch_assoc()) {
    if (!isset($my_data[$row['process_id']])) {
        $my_data[$row['process_id']] = ['limit' => 0];
    }
    $my_data[$row['process_id']]['achieved'] = $row['achieved_target'];
}
$stmt_daily->close();

// 3. Fetch single Remarks & Lock status for Selected Date
$existing_remarks = '';
$existing_others_hours = 0.0;
$has_remark_row = false;
$unlock_requested = 0;
$unlock_reason = '';
$is_today_selected = ($target_date === date('Y-m-d'));
$is_locked = isProductionLocked($mysqli, $current_user_id, $target_date);
$st_rem = $mysqli->prepare("SELECT remarks, others_hours, unlock_requested, unlock_reason FROM daily_production_remarks_xml WHERE tm_id = ? AND target_date = ? LIMIT 1");
if ($st_rem) {
    $st_rem->bind_param("is", $current_user_id, $target_date);
    $st_rem->execute();
    $res_rem = $st_rem->get_result();
    if ($r_rem = $res_rem->fetch_assoc()) {
        $existing_remarks = $r_rem['remarks'] ?? '';
        $existing_others_hours = (float)($r_rem['others_hours'] ?? 0);
        $unlock_requested = (int)($r_rem['unlock_requested'] ?? 0);
        $unlock_reason = $r_rem['unlock_reason'] ?? '';
        $has_remark_row = true;
    }
    $st_rem->close();
}
$can_edit = $is_tl_user || $is_today_selected || !$is_locked;

$pageTitle = "Daily Production Entry";
require 'header.php';
?>

<style>
    :root {
        --bg-color: #f5f7f9;
        --card-bg: #ffffff;
        --text-main: #333333;
        --text-muted: #6c757d;
        --border-light: #eaedf1;
        --border-input: #dce1e7;
        --accent-blue: #0d6efd;
        --cell-active-bg: #eef5ff;
    }

    body {
        background-color: var(--bg-color);
        font-family: 'Segoe UI', system-ui, -apple-system, sans-serif;
        color: var(--text-main);
    }

    .main-container {
        padding: 24px;
        max-width: 900px;
        margin: 0 auto;
        margin-top: 70px;
    }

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
    }
    .page-title-container h1, .page-title-container h4 {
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
        border-left: 4px solid var(--ash, #6c757d);
        display: flex;
        align-items: center;
        justify-content: space-between;
    }

    .table-container {
        background: var(--card-bg);
        border-radius: 8px;
        box-shadow: 0 2px 8px rgba(0,0,0,0.03);
        border: 1px solid var(--border-light);
        overflow: visible !important;
    }
    
    .table {
        margin-bottom: 0;
        border-collapse: separate;
        border-spacing: 0;
    }
    
    .table thead th {
        background-color: var(--ash, #6c757d) !important;
        color: #ffffff !important;
        font-weight: 600;
        font-size: 0.9rem;
        padding: 14px 16px;
        border-bottom: 2px solid var(--border-light);
        position: sticky;
        top: 70px;
        z-index: 10;
    }

    .table tbody td {
        vertical-align: middle;
        padding: 12px 16px;
        border-bottom: 1px solid var(--border-light);
        font-size: 0.95rem;
    }

    .process-name {
        font-weight: 600;
        color: #2c3e50;
    }

    .target-badge {
        background: #f8f9fa;
        border: 1px solid #dee2e6;
        padding: 6px 12px;
        border-radius: 6px;
        font-weight: 600;
        color: #495057;
        display: inline-block;
        min-width: 60px;
        text-align: center;
    }

    .target-input {
        width: 120px;
        height: 40px;
        border: 2px solid var(--border-input); 
        border-radius: 6px;
        text-align: center;
        font-size: 1rem;
        font-weight: 600;
        color: #0d6efd;
        transition: all 0.2s ease;
        outline: none;
    }

    .target-input:focus {
        border-color: var(--accent-blue);
        box-shadow: 0 0 0 3px rgba(13, 110, 253, 0.15);
        background-color: var(--cell-active-bg);
    }

    input[type="number"]::-webkit-outer-spin-button,
    input[type="number"]::-webkit-inner-spin-button {
        -webkit-appearance: none;
        margin: 0;
    }
    input[type="number"] { -moz-appearance: textfield; }

    .action-footer {
        background: #fff;
        padding: 20px 24px;
        border-top: 1px solid var(--border-light);
        display: flex;
        justify-content: space-between;
        align-items: center;
    }

    .total-row td {
        background-color: #fafbfc;
        font-weight: 700;
        font-size: 1.1rem;
        color: #2c3e50;
    }
</style>

<div class="main-container">
    
    <!-- Ash Page Header Banner (Matching Navbar Color) -->
    <div class="page-title-container">
        <h1 class="mb-0">
            <i class="fas fa-clipboard-check"></i> Daily Production Entry
        </h1>
    </div>

        <?php if(isset($success_message)): ?>
            <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm" role="alert">
                <i class="fas fa-check-circle me-2"></i><?= h($success_message) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <?php if (!empty($error_message)): ?>
            <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert">
                <i class="fas fa-exclamation-triangle me-2"></i><?= h($error_message) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Top Panel: Date Filter & User Info -->
        <div class="filter-panel">
            <div>
                <h5 class="mb-1 text-dark fw-bold"><?= h($current_user_name) ?></h5>
                <span class="text-muted small">Enter your completed jobs for the selected date.</span>
            </div>
            
            <div class="d-flex align-items-center gap-3 flex-wrap">
                <?php if (!$can_edit): ?>
                    <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2">
                        <i class="fas fa-lock me-1"></i> Submitted (View Only)
                    </span>
                <?php elseif (!$is_today_selected && $has_remark_row && !$is_locked): ?>
                    <span class="badge bg-warning-subtle text-warning border border-warning-subtle px-3 py-2">
                        <i class="fas fa-unlock me-1"></i> Unlocked by TL for Editing
                    </span>
                <?php endif; ?>
                <form method="get" class="d-flex align-items-center gap-3">
                    <div>
                        <label class="text-muted small fw-bold text-uppercase mb-1 d-block">Select Date</label>
                        <input type="date" name="target_date" class="form-control fw-bold shadow-sm" 
                               value="<?= h($target_date) ?>" onchange="this.form.submit()">
                    </div>
                </form>
            </div>
        </div>

        <!-- Main Data Grid -->
        <form method="post">
            <input type="hidden" name="action" value="save_production">
            <input type="hidden" name="target_date" value="<?= h($target_date) ?>">
            
            <div class="table-container">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th style="width: 50%;">Process Name</th>
                            <th style="width: 25%; text-align: center;">Fixed Assigned Target</th>
                            <th style="width: 25%; text-align: center;">Completed Count</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        $total_target = 0;
                        $total_achieved = 0;
                        
                        foreach($processes as $proc): 
                            $proc_id = $proc['process_id'];
                            $data = $my_data[$proc_id] ?? null;
                            
                            $limit = $data ? (int)$data['limit'] : 0;
                            $achieved = $data ? (int)$data['achieved'] : 0;
                            
                            $total_target += $limit;
                            $total_achieved += $achieved;
                        ?>
                        <tr>
                            <td class="process-name">
                                <i class="fas fa-layer-group text-muted me-2"></i> 
                                <?= h($proc['process_name']) ?>
                            </td>
                            <td class="text-center">
                                <span class="target-badge" title="Target Assigned by TL">
                                    <?= $limit > 0 ? $limit : '-' ?>
                                </span>
                            </td>
                            <td class="text-center">
                                <input type="number" 
                                       name="completed_counts[<?= $proc_id ?>]" 
                                       value="<?= $achieved > 0 ? $achieved : '' ?>" 
                                       class="target-input count-input <?= !$can_edit ? 'bg-light text-muted' : '' ?>" 
                                       min="0"
                                       placeholder="0"
                                       <?= !$can_edit ? 'readonly' : '' ?>>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        
                        <!-- Total Row -->
                        <tr class="total-row">
                            <td class="text-end pe-4">Total:</td>
                            <td class="text-center text-primary"><?= $total_target > 0 ? $total_target : '-' ?></td>
                            <td class="text-center text-success" id="grand_total"><?= $total_achieved ?></td>
                        </tr>
                    </tbody>
                </table>

                <!-- Others (Hours) Section Above Remarks -->
                <div class="p-3 border-top bg-white">
                    <div class="d-flex flex-wrap align-items-center gap-3">
                        <div class="form-check mb-0">
                            <input class="form-check-input" type="checkbox" id="othersCheck" name="others_check" value="1"
                                   <?= $existing_others_hours > 0 ? 'checked' : '' ?>
                                   <?= !$can_edit ? 'disabled' : '' ?>
                                   onchange="var b=document.getElementById('othersHoursBox'); if(this.checked){b.classList.remove('d-none'); document.getElementById('othersHoursInput').focus();}else{b.classList.add('d-none');}">
                            <label class="form-check-label fw-bold text-dark" for="othersCheck" style="cursor: pointer;">
                                Others
                            </label>
                        </div>
                        <div id="othersHoursBox" class="d-flex align-items-center gap-2 <?= $existing_others_hours > 0 ? '' : 'd-none' ?>">
                            <label for="othersHoursInput" class="form-label mb-0 small fw-semibold text-secondary">Hours:</label>
                            <input type="number" id="othersHoursInput" name="others_hours" step="0.5" min="0"
                                   class="form-control form-control-sm text-center <?= !$can_edit ? 'bg-light text-muted' : '' ?>"
                                   style="width: 100px;"
                                   placeholder="e.g. 2"
                                   value="<?= $existing_others_hours > 0 ? h(rtrim(rtrim(number_format($existing_others_hours, 2, '.', ''), '0'), '.')) : '' ?>"
                                   <?= !$can_edit ? 'readonly' : '' ?>>
                        </div>
                    </div>
                </div>

                <!-- Single Remarks Field -->
                <div class="p-3 border-top bg-white">
                    <label class="form-label fw-bold text-dark small text-uppercase mb-1">
                        <i class="fas fa-comment-alt me-1 text-primary"></i> Remarks
                    </label>
                    <input type="text" name="remarks" class="form-control <?= !$can_edit ? 'bg-light text-muted' : '' ?>" 
                           maxlength="500"
                           value="<?= h($existing_remarks) ?>" 
                           placeholder="Enter remarks for this date (optional)..."
                           <?= !$can_edit ? 'readonly' : '' ?>>
                </div>
                
                <!-- Bottom Action Bar -->
                <div class="action-footer flex-wrap gap-2">
                    <?php if ($can_edit): ?>
                        <div class="text-muted small">
                            <i class="fas fa-info-circle me-1 text-primary"></i> 
                            <?php if ($is_today_selected): ?>
                                Update your counts and remarks, then click save. Today's entry remains editable all day.
                            <?php else: ?>
                                Entry is unlocked for editing. Update your counts and remarks, then click save.
                            <?php endif; ?>
                        </div>
                        <button type="submit" class="btn btn-primary px-4 py-2 fw-semibold shadow-sm">
                            <i class="fas fa-save me-2"></i> Save Production
                        </button>
                    <?php else: ?>
                        <?php if ($unlock_requested === 1): ?>
                            <div class="text-warning-emphasis small fw-semibold">
                                <i class="fas fa-clock me-1 text-warning"></i> 
                                Unlock request sent to your Team Leader (Waiting for approval).
                                <?php if ($unlock_reason !== ''): ?>
                                    <span class="text-muted fw-normal ms-1">Reason: <?= h($unlock_reason) ?></span>
                                <?php endif; ?>
                            </div>
                        <?php else: ?>
                            <div class="text-danger small fw-semibold">
                                <i class="fas fa-lock me-1"></i> 
                                Past date production entry is locked. Request your Team Leader to unlock it for editing.
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <input type="text" id="unlockReasonInput" class="form-control form-control-sm" placeholder="Reason for unlock (optional)..." style="width: 230px;" maxlength="500">
                                <button type="button" class="btn btn-warning px-3 py-2 fw-semibold shadow-sm text-nowrap" onclick="submitUnlockRequest()">
                                    <i class="fas fa-unlock-alt me-1"></i> Request Unlock to TL
                                </button>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>
        </form>

        <form method="post" id="unlockRequestForm" class="d-none">
            <input type="hidden" name="action" value="request_unlock">
            <input type="hidden" name="target_date" value="<?= h($target_date) ?>">
            <input type="hidden" name="unlock_reason" id="unlockReasonHidden" value="">
        </form>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function submitUnlockRequest() {
            const reasonInp = document.getElementById('unlockReasonInput');
            const reasonHidden = document.getElementById('unlockReasonHidden');
            if (reasonInp && reasonHidden) {
                reasonHidden.value = reasonInp.value.trim();
            }
            document.getElementById('unlockRequestForm').submit();
        }
        document.addEventListener('DOMContentLoaded', function() {
            // Auto-hide success alerts
            setTimeout(() => {
                const alerts = document.querySelectorAll('.alert-success');
                alerts.forEach(alert => {
                    if(typeof bootstrap !== 'undefined'){
                        new bootstrap.Alert(alert).close();
                    }
                });
            }, 4000);

            // Live calculation of grand total
            const inputs = document.querySelectorAll('.count-input');
            const totalDisplay = document.getElementById('grand_total');
            
            inputs.forEach(input => {
                input.addEventListener('input', function() {
                    let total = 0;
                    inputs.forEach(inp => {
                        const val = parseInt(inp.value);
                        if(!isNaN(val)) total += val;
                    });
                    totalDisplay.textContent = total;
                });
            });
        });
    </script>
</body>
</html>