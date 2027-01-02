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
$employee_username = $current_user;

// Get current user details
$sql = "SELECT `employee_name`,`employee_id`,`user_role_id` FROM `employee_master` WHERE `employee_username` = ?";
$stmt = $mysqli->prepare($sql);
$stmt->bind_param("s", $employee_username);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $row = $result->fetch_assoc();
    $current_user_name = $row['employee_name'];
    $current_user_id = $row['employee_id'] ?? 0;
    $current_user_role = $row['user_role_id'] ?? 0;
}

// Helper functions
function h($s) { 
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); 
}

// Get TLs for dropdown
$tls = [];
if ($current_user_role == 3) {
    $stmt = $mysqli->prepare("SELECT employee_id, employee_name, employee_username FROM employee_master 
                             WHERE user_role_id = 3 AND status = 'Active' 
                             ORDER BY employee_name");
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $tls[] = $row;
    }
    $stmt->close();
}

$selected_tl_id = isset($_GET['tl_id']) ? (int)$_GET['tl_id'] : 0;
if ($current_user_role == 3 && $selected_tl_id == 0) {
    $selected_tl_id = $current_user_id; 
} elseif ($current_user_role < 3) {
    $selected_tl_id = $current_user_id;
}

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $post_action = $_POST['action'];

    if ($post_action === 'save_matrix') {
        $targets_data = $_POST['targets'] ?? [];
        
        $mysqli->begin_transaction();
        try {
            foreach ($targets_data as $tm_id => $process_targets) {
                $tm_id = (int)$tm_id; 
                foreach ($process_targets as $proc_id => $limit) {
                    $proc_id = (int)$proc_id;
                    $limit = trim($limit);
                    // Empty ah iruntha 0 nu vechikanum, appo thaan history delete aagathu
                    $limit_val = ($limit === '') ? 0 : (int)$limit;
                    
                    if ($limit_val >= 0) {
                        // Check latest target for this employee and process
                        $check_stmt = $mysqli->prepare("SELECT id, target_limit FROM daily_targets_xml WHERE tm_id = ? AND process_id = ? ORDER BY id DESC LIMIT 1");
                        $check_stmt->bind_param("ii", $tm_id, $proc_id);
                        $check_stmt->execute();
                        $res = $check_stmt->get_result();

                        if ($res->num_rows > 0) {
                            $row = $res->fetch_assoc();
                            // Target number maari iruntha mattum puthu row (R1, R2) insert aagum
                            if ($row['target_limit'] != $limit_val) {
                                $ins_stmt = $mysqli->prepare("INSERT INTO daily_targets_xml (tl_id, tm_id, process_id, target_limit, assigned_by, assigned_date, status) VALUES (?, ?, ?, ?, ?, NOW(), 'Active')");
                                $ins_stmt->bind_param("iiiii", $selected_tl_id, $tm_id, $proc_id, $limit_val, $current_user_id);
                                $ins_stmt->execute();
                                $ins_stmt->close();
                            }
                        } else {
                            // First time assign pandrappa, 0 va iruntha insert panna theva illa (> 0 mattum)
                            if ($limit_val > 0) {
                                $ins_stmt = $mysqli->prepare("INSERT INTO daily_targets_xml (tl_id, tm_id, process_id, target_limit, assigned_by, assigned_date, status) VALUES (?, ?, ?, ?, ?, NOW(), 'Active')");
                                $ins_stmt->bind_param("iiiii", $selected_tl_id, $tm_id, $proc_id, $limit_val, $current_user_id);
                                $ins_stmt->execute();
                                $ins_stmt->close();
                            }
                        }
                        $check_stmt->close();
                    }
                }
            }
            $mysqli->commit();
            $success_message = "Fixed targets saved successfully!";
        } catch (Exception $e) {
            $mysqli->rollback();
            $errors[] = "Error saving targets: " . $e->getMessage();
        }
    } elseif ($post_action === 'add_revision') {
        $tm_id = (int)($_POST['rev_tm_id'] ?? 0);
        $process_targets = $_POST['rev_targets'] ?? [];

        if ($tm_id > 0 && !empty($process_targets)) {
            $mysqli->begin_transaction();
            try {
                // Ensure a unique timestamp for this revision batch
                $max_stmt = $mysqli->prepare("SELECT MAX(assigned_date) AS max_date FROM daily_targets_xml WHERE tl_id = ? AND tm_id = ?");
                $max_stmt->bind_param("ii", $selected_tl_id, $tm_id);
                $max_stmt->execute();
                $max_res = $max_stmt->get_result()->fetch_assoc();
                $max_stmt->close();

                $rev_date = date('Y-m-d H:i:s');
                if (!empty($max_res['max_date']) && strtotime($rev_date) <= strtotime($max_res['max_date'])) {
                    $rev_date = date('Y-m-d H:i:s', strtotime($max_res['max_date']) + 1);
                }

                $inserted_count = 0;
                foreach ($process_targets as $proc_id => $limit) {
                    $proc_id = (int)$proc_id;
                    $limit = trim($limit);
                    $limit_val = ($limit === '') ? 0 : (int)$limit;

                    if ($limit_val >= 0) {
                        $check_stmt = $mysqli->prepare("SELECT id, target_limit FROM daily_targets_xml WHERE tm_id = ? AND process_id = ? ORDER BY id DESC LIMIT 1");
                        $check_stmt->bind_param("ii", $tm_id, $proc_id);
                        $check_stmt->execute();
                        $res = $check_stmt->get_result();

                        $should_insert = false;
                        if ($res->num_rows > 0) {
                            $row = $res->fetch_assoc();
                            if ($row['target_limit'] != $limit_val) {
                                $should_insert = true;
                            }
                        } else {
                            if ($limit_val > 0) {
                                $should_insert = true;
                            }
                        }
                        $check_stmt->close();

                        if ($should_insert) {
                            $ins_stmt = $mysqli->prepare("INSERT INTO daily_targets_xml (tl_id, tm_id, process_id, target_limit, assigned_by, assigned_date, status) VALUES (?, ?, ?, ?, ?, ?, 'Active')");
                            $ins_stmt->bind_param("iiiiis", $selected_tl_id, $tm_id, $proc_id, $limit_val, $current_user_id, $rev_date);
                            $ins_stmt->execute();
                            $ins_stmt->close();
                            $inserted_count++;
                        }
                    }
                }
                $mysqli->commit();
                if ($inserted_count > 0) {
                    $success_message = "Revision added successfully!";
                } else {
                    $errors[] = "No target values were changed. Revision was not created.";
                }
            } catch (Exception $e) {
                $mysqli->rollback();
                $errors[] = "Error adding revision: " . $e->getMessage();
            }
        }
    } elseif ($post_action === 'edit_revision') {
        $tm_id = (int)($_POST['rev_tm_id'] ?? 0);
        $rev_date = trim($_POST['rev_date'] ?? '');
        $process_targets = $_POST['rev_targets'] ?? [];

        if ($tm_id > 0 && $rev_date !== '' && !empty($process_targets)) {
            $mysqli->begin_transaction();
            try {
                // Get values already stored specifically in this revision batch
                $batch_stmt = $mysqli->prepare("SELECT id, process_id, target_limit FROM daily_targets_xml WHERE tl_id = ? AND tm_id = ? AND assigned_date = ?");
                $batch_stmt->bind_param("iis", $selected_tl_id, $tm_id, $rev_date);
                $batch_stmt->execute();
                $batch_res = $batch_stmt->get_result();
                $existing_in_batch = [];
                while ($b_row = $batch_res->fetch_assoc()) {
                    $existing_in_batch[(int)$b_row['process_id']] = [
                        'id' => (int)$b_row['id'],
                        'limit' => (int)$b_row['target_limit']
                    ];
                }
                $batch_stmt->close();

                // Get state prior to this revision so we only insert newly changed processes
                $prev_stmt = $mysqli->prepare("SELECT process_id, target_limit FROM daily_targets_xml WHERE tl_id = ? AND tm_id = ? AND assigned_date < ? ORDER BY id ASC");
                $prev_stmt->bind_param("iis", $selected_tl_id, $tm_id, $rev_date);
                $prev_stmt->execute();
                $prev_res = $prev_stmt->get_result();
                $prev_state = [];
                while ($p_row = $prev_res->fetch_assoc()) {
                    $prev_state[(int)$p_row['process_id']] = (int)$p_row['target_limit'];
                }
                $prev_stmt->close();

                foreach ($process_targets as $proc_id => $limit) {
                    $proc_id = (int)$proc_id;
                    $limit = trim($limit);
                    $limit_val = ($limit === '') ? 0 : (int)$limit;

                    if (isset($existing_in_batch[$proc_id])) {
                        // Update existing row in this revision without creating a new revision
                        if ($existing_in_batch[$proc_id]['limit'] != $limit_val) {
                            $upd_stmt = $mysqli->prepare("UPDATE daily_targets_xml SET target_limit = ?, assigned_by = ? WHERE id = ?");
                            $upd_stmt->bind_param("iii", $limit_val, $current_user_id, $existing_in_batch[$proc_id]['id']);
                            $upd_stmt->execute();
                            $upd_stmt->close();
                        }
                    } else {
                        // Process was inherited from an earlier revision; insert into this revision only if changed
                        $prev_val = $prev_state[$proc_id] ?? 0;
                        if ($limit_val != $prev_val && ($limit_val > 0 || isset($prev_state[$proc_id]))) {
                            $ins_stmt = $mysqli->prepare("INSERT INTO daily_targets_xml (tl_id, tm_id, process_id, target_limit, assigned_by, assigned_date, status) VALUES (?, ?, ?, ?, ?, ?, 'Active')");
                            $ins_stmt->bind_param("iiiiis", $selected_tl_id, $tm_id, $proc_id, $limit_val, $current_user_id, $rev_date);
                            $ins_stmt->execute();
                            $ins_stmt->close();
                        }
                    }
                }
                $mysqli->commit();
                $success_message = "Revision updated successfully!";
            } catch (Exception $e) {
                $mysqli->rollback();
                $errors[] = "Error updating revision: " . $e->getMessage();
            }
        }
    } elseif ($post_action === 'delete_revision') {
        $tm_id = (int)($_POST['rev_tm_id'] ?? 0);
        $rev_date = trim($_POST['rev_date'] ?? '');

        if ($tm_id > 0 && $rev_date !== '') {
            $mysqli->begin_transaction();
            try {
                $del_stmt = $mysqli->prepare("DELETE FROM daily_targets_xml WHERE tl_id = ? AND tm_id = ? AND assigned_date = ?");
                $del_stmt->bind_param("iis", $selected_tl_id, $tm_id, $rev_date);
                $del_stmt->execute();
                $del_stmt->close();
                $mysqli->commit();
                $success_message = "Revision deleted successfully!";
            } catch (Exception $e) {
                $mysqli->rollback();
                $errors[] = "Error deleting revision: " . $e->getMessage();
            }
        }
    }
}

// Fetch TMs
$tms = [];
$tl_name_for_query = $current_user_name;

if ($current_user_role == 3 && $selected_tl_id != $current_user_id) {
    foreach ($tls as $t) {
        if ($t['employee_id'] == $selected_tl_id) {
            $tl_name_for_query = $t['employee_name'];
            break;
        }
    }
}

$stmt = $mysqli->prepare("SELECT employee_id, employee_name, employee_username FROM employee_master WHERE reporting_manager = ? AND status = 'Active' ORDER BY employee_name");
$stmt->bind_param("s", $tl_name_for_query);
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $tms[] = $row;
}
$stmt->close();

// Define Processes (26 columns in exact requested order)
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
    ['process_id' => 31, 'process_name' => 'OCR QC'],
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

// Fetch existing fixed target matrix data
$matrix_data = [];
$row_totals = [];
$tm_revisions = [];
$temp_history = [];

$selected_tm_id = isset($_GET['tm_id']) ? (int)$_GET['tm_id'] : 0;

if (!empty($tms) && !empty($processes)) {
    // Fetch order by assigned_date, ID for chronological history
    $target_query = "SELECT tm_id, process_id, target_limit, assigned_date FROM daily_targets_xml WHERE tl_id = ? ORDER BY assigned_date ASC, id ASC";
    $stmt = $mysqli->prepare($target_query);
    $stmt->bind_param("i", $selected_tl_id);
    $stmt->execute();
    $res = $stmt->get_result();
    
    while ($row = $res->fetch_assoc()) {
        $tm = $row['tm_id'];
        $proc = $row['process_id'];
        $limit = $row['target_limit'];
        $date = $row['assigned_date'];

        $matrix_data[$tm][$proc] = ['limit' => $limit];
        $temp_history[$tm][$date][$proc] = $limit;
    }
    $stmt->close();

    foreach ($temp_history as $tm => $dates) {
        $current_state = []; // Maintains all previous targets
        foreach ($dates as $date => $procs) {
            foreach ($procs as $p => $l) {
                $current_state[$p] = $l; // Updates only the changed ones
            }
            $tm_revisions[$tm][] = [
                'date' => $date,
                'data' => $current_state
            ]; // Saves the full snapshot along with assigned/revised date
        }
    }

    foreach ($matrix_data as $tm => $procs) {
        $row_totals[$tm] = 0;
        foreach ($procs as $data) {
            $row_totals[$tm] += $data['limit'];
        }
    }
}
$pageTitle = "Employee Target";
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
            margin-top: 0;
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
        .form-control, .form-select {
            border-color: var(--border-input);
            box-shadow: none !important;
            font-size: 0.95rem;
        }

        .table-container {
            background: var(--card-bg);
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.03);
            overflow-x: auto;
            overflow-y: auto;
            width: 100%;
            max-height: calc(100vh - 280px);
            border: 1px solid var(--border-light);
            position: relative;
        }
        
        .table {
            margin-bottom: 0;
            border-collapse: separate;
            border-spacing: 0;
            width: max-content;
            min-width: 100%;
        }
        
        #targetMatrixTable thead th {
            background-color: var(--ash, #6c757d) !important;
            color: #ffffff !important;
            font-weight: 600;
            font-size: 0.75rem;
            line-height: 1.2;
            border-bottom: 1px solid var(--border-light);
            border-right: 1px solid var(--border-light);
            padding: 8px 4px;
            text-align: center;
            vertical-align: middle;
            white-space: normal;
            position: sticky;
            top: 0;
            z-index: 20;
        }

        #targetMatrixTable tbody td {
            vertical-align: middle;
            border-bottom: 1px solid var(--border-light);
            border-right: 1px solid var(--border-light);
            padding: 6px 4px;
        }

        #targetMatrixTable th.col-sno,
        #targetMatrixTable td.col-sno {
            position: sticky !important;
            left: 0px !important;
            width: 52px !important;
            min-width: 52px !important;
            max-width: 52px !important;
            box-sizing: border-box !important;
            text-align: center;
            font-weight: 600;
            color: #555;
            white-space: nowrap !important;
        }
        #targetMatrixTable th.col-total,
        #targetMatrixTable td.col-total {
            position: sticky !important;
            left: 52px !important;
            width: 64px !important;
            min-width: 64px !important;
            max-width: 64px !important;
            box-sizing: border-box !important;
            text-align: center;
            font-weight: 700;
            color: #2c3e50;
            white-space: nowrap !important;
        }
        #targetMatrixTable th.col-name,
        #targetMatrixTable td.col-name {
            position: sticky !important;
            left: 116px !important;
            width: 175px !important;
            min-width: 175px !important;
            max-width: 175px !important;
            box-sizing: border-box !important;
            border-right: 2px solid var(--border-light) !important;
            box-shadow: 3px 0 6px -2px rgba(0,0,0,0.10);
            white-space: nowrap !important;
            overflow: hidden !important;
            text-overflow: ellipsis !important;
        }

        #targetMatrixTable thead th.sticky-col {
            position: sticky !important;
            top: 0 !important;
            z-index: 120 !important;
            background-color: var(--ash, #6c757d) !important;
            color: #ffffff !important;
        }
        #targetMatrixTable tbody td.sticky-col {
            position: sticky !important;
            z-index: 10 !important;
            background-color: #ffffff !important;
        }
        #targetMatrixTable tbody tr:hover td.sticky-col {
            background-color: #f8f9fa !important;
        }
        #targetMatrixTable thead th:not(.sticky-col),
        #targetMatrixTable tbody td.target-cell {
            min-width: 82px;
        }

        .emp-name { font-weight: 600; color: #333; font-size: 0.88rem; line-height: 1.2; }
        .emp-id { font-size: 0.72rem; color: #888; margin-top: 2px; }

        .target-cell { padding: 4px 3px !important; background: transparent; }
        
        .target-input {
            width: 100%;
            min-width: 0;
            height: 32px;
            border: 1px solid var(--border-input); 
            border-radius: 4px;
            text-align: center;
            font-size: 0.85rem;
            padding: 2px 3px;
            color: #333;
            background-color: #ffffff;
            transition: all 0.2s ease;
            outline: none;
        }

        .target-input:hover { border-color: #adb5bd; }
        .target-input:focus {
            background-color: var(--cell-active-bg);
            border-color: var(--accent-blue);
            box-shadow: 0 0 0 2px rgba(13, 110, 253, 0.15);
        }

        .target-input.has-value {
            background-color: var(--cell-active-bg);
            border-color: var(--cell-active-border);
            color: #052c65;
            font-weight: 500;
        }

        input[type="number"]::-webkit-outer-spin-button,
        input[type="number"]::-webkit-inner-spin-button {
            -webkit-appearance: none;
            margin: 0;
        }
        input[type="number"] { -moz-appearance: textfield; }

        .action-footer {
            background: #fff;
            padding: 16px 24px;
            border-radius: 8px;
            box-shadow: 0 -2px 10px rgba(0,0,0,0.05);
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-top: 20px;
        }
        
        ::-webkit-scrollbar { width: 8px; height: 8px; }
        ::-webkit-scrollbar-track { background: #f1f1f1; border-radius: 4px; }
        ::-webkit-scrollbar-thumb { background: #c1c1c1; border-radius: 4px; }
        ::-webkit-scrollbar-thumb:hover { background: #a8a8a8; }
    </style>
    
    <div class="main-container">
        
        <!-- Ash Page Header Banner (Matching Navbar Color) -->
        <div class="page-title-container">
            <h1 class="mb-0">
                <i class="fas fa-bullseye"></i> Employee Target
            </h1>
        </div>

        <?php if(isset($success_message)): ?>
            <div class="alert alert-success alert-dismissible fade show border-0 shadow-sm" role="alert">
                <i class="fas fa-check-circle me-2"></i><?= h($success_message) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if(!empty($errors)): ?>
            <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm" role="alert">
                <i class="fas fa-exclamation-circle me-2"></i><?= h(implode(' ', $errors)) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Filter Panel -->
        <div class="filter-panel">
            <form method="get" class="row g-2 align-items-end">
                <?php if($current_user_role == 3): ?>
                <div class="col-md">
                    <label class="filter-label">Team Member</label>
                    <select name="tm_id" class="form-select form-select-sm" onchange="this.form.submit()">
                        <option value="0">All Team Members (Latest Targets)</option>
                        <?php foreach($tms as $tm): ?>
                            <option value="<?= $tm['employee_id'] ?>" <?= $selected_tm_id == $tm['employee_id'] ? 'selected' : '' ?>>
                                <?= h($tm['employee_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                
                <div class="col-md-auto d-flex align-items-end gap-2">
                    <button type="submit" class="btn btn-primary btn-sm px-4 fw-semibold">
                            <i class="fas fa-filter me-1"></i> Apply Filters
                        </button>
                    <a href="target_assignment.php" class="btn btn-outline-secondary btn-sm px-4"><i class="fas fa-undo me-1"></i> Reset</a>
                </div>
            </form>
        </div>

        <?php if(empty($tms)): ?>
            <div class="text-center p-5 bg-white rounded shadow-sm">
                <i class="fas fa-users-slash fa-3x mb-3 text-muted"></i>
                <h5 class="text-secondary">No Team Members Found</h5>
            </div>
        <?php else: ?>
            <form method="post" id="matrixForm">
                <input type="hidden" name="action" value="save_matrix">
                
                <!-- Main Data Grid -->
                <div class="table-container">
                    <table id="targetMatrixTable" class="table table-hover">
                        <thead>
                            <tr>
                                <th class="sticky-col col-sno">S.No</th>
                                <th class="sticky-col col-total" title="Total Assigned Targets">Total</th>
                                <th class="sticky-col col-name text-start ps-3">Team Member</th>
                                
                                <?php foreach($processes as $proc): ?>
                                    <th title="<?= h($proc['process_name']) ?>">
                                        <?= h($proc['process_name']) ?>
                                    </th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            $sno = 1; 

                            if ($selected_tm_id > 0) {
                                // ----- FILTER VIEW: SPECIFIC MEMBER HISTORY -----
                                $revisions = $tm_revisions[$selected_tm_id] ?? [];
                                $has_existing_targets = !empty($revisions);
                                $selected_tm_name = '';
                                foreach ($tms as $t) {
                                    if ($t['employee_id'] == $selected_tm_id) {
                                        $selected_tm_name = $t['employee_name']; break;
                                    }
                                }

                                if (empty($revisions)) $revisions[0] = [];

                                foreach ($revisions as $idx => $rev_item):
                                    $rev_data = isset($rev_item['data']) ? $rev_item['data'] : $rev_item;
                                    $rev_date = $rev_item['date'] ?? '';
                                    $label = ($idx == 0) ? "Assigned Target" : "R" . $idx . ": Revised Target " . $idx;
                                    $is_latest = ($idx == count($revisions) - 1);
                                    
                                    $emp_total = 0;
                                    foreach ($rev_data as $val) $emp_total += (int)$val;
                            ?>
                                <tr class="revision-row" data-rev-date="<?= h($rev_date) ?>" data-rev-label="<?= h($label) ?>" style="<?= !$is_latest ? 'background-color:#fcfcfc;' : '' ?>">
                                    <td class="sticky-col col-sno"><?= $sno++ ?></td>
                                    <td class="sticky-col col-total rev-row-total"><?= $emp_total > 0 ? $emp_total : '-' ?></td>
                                    <td class="sticky-col col-name ps-3">
                                        <div class="emp-name"><?= h($selected_tm_name) ?></div>
                                        <div class="emp-id text-primary fw-bold"><?= $label ?></div>
                                        <?php if ($idx > 0 && !empty($rev_date)): ?>
                                            <div class="text-secondary small fw-normal" style="font-size: 11px;">
                                                <i class="far fa-calendar-alt me-1"></i><?= date('d-M-Y', strtotime($rev_date)) ?>
                                            </div>
                                        <?php endif; ?>
                                        <?php if ($has_existing_targets && $rev_date !== ''): ?>
                                            <div class="mt-1 d-flex gap-1 rev-view-actions">
                                                <button type="button" class="btn btn-outline-primary btn-sm py-0 px-2 btn-edit-rev" style="font-size: 11px;">
                                                    <i class="fas fa-edit me-1"></i>Edit
                                                </button>
                                                <?php if ($idx > 0): ?>
                                                    <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2 btn-delete-rev" style="font-size: 11px;">
                                                        <i class="fas fa-trash-alt me-1"></i>Delete
                                                    </button>
                                                <?php endif; ?>
                                            </div>
                                            <div class="mt-1 d-none gap-1 rev-edit-actions">
                                                <button type="button" class="btn btn-success btn-sm py-0 px-2 btn-save-rev" style="font-size: 11px;">
                                                    <i class="fas fa-check me-1"></i>Save
                                                </button>
                                                <button type="button" class="btn btn-secondary btn-sm py-0 px-2 btn-cancel-rev" style="font-size: 11px;">
                                                    <i class="fas fa-times me-1"></i>Cancel
                                                </button>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    
                                    <?php foreach($processes as $proc): 
                                        $target_val = $rev_data[$proc['process_id']] ?? '';
                                        $display_val = ($target_val !== '') ? $target_val : '';
                                        $has_value_class = ($target_val !== '' && $target_val > 0) ? 'has-value' : '';
                                    ?>
                                    <td class="target-cell">
                                        <?php if (!$has_existing_targets): ?>
                                            <input type="number" name="targets[<?= $selected_tm_id ?>][<?= $proc['process_id'] ?>]" value="<?= h($display_val) ?>" class="target-input <?= $has_value_class ?>" min="0" placeholder="-" data-empid="<?= $selected_tm_id ?>">
                                        <?php else: ?>
                                            <input type="number" value="<?= h($display_val) ?>" data-orig="<?= h($display_val) ?>" data-procid="<?= $proc['process_id'] ?>" class="target-input rev-input <?= $has_value_class ?>" min="0" placeholder="-" disabled style="background-color: transparent; border: 1px dashed #ccc; color:#888;">
                                        <?php endif; ?>
                                    </td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php 
                                endforeach; 
                            } else {
                                // ----- DEFAULT VIEW: ALL MEMBERS LATEST TARGET -----
                                foreach($tms as $tm): 
                                    $emp_total = $row_totals[$tm['employee_id']] ?? 0;
                            ?>
                                <tr>
                                    <td class="sticky-col col-sno"><?= $sno++ ?></td>
                                    <td class="sticky-col col-total row-total" id="total_<?= $tm['employee_id'] ?>">
                                        <?= $emp_total > 0 ? $emp_total : '-' ?>
                                    </td>
                                    <td class="sticky-col col-name ps-3">
                                        <div class="emp-name"><?= h($tm['employee_name']) ?></div>
                                        <div class="emp-id"><?= h($tm['employee_username']) ?></div>
                                    </td>
                                    
                                    <?php foreach($processes as $proc): 
                                        $cell_data = $matrix_data[$tm['employee_id']][$proc['process_id']] ?? null;
                                        $target_val = $cell_data ? $cell_data['limit'] : '';
                                        $display_val = ($target_val !== '') ? $target_val : '';
                                        $has_value_class = ($target_val !== '' && $target_val > 0) ? 'has-value' : '';
                                    ?>
                                    <td class="target-cell">
                                        <input type="number" name="targets[<?= $tm['employee_id'] ?>][<?= $proc['process_id'] ?>]" value="<?= h($display_val) ?>" class="target-input <?= $has_value_class ?>" min="0" placeholder="-" data-empid="<?= $tm['employee_id'] ?>">
                                    </td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php 
                                endforeach; 
                            }
                            ?>
                        </tbody>
                    </table>
                </div>
                
                <!-- Bottom Action Bar -->
                <div class="action-footer">
                    <?php if ($selected_tm_id > 0 && !empty($tm_revisions[$selected_tm_id])): ?>
                        <div class="text-muted small">
                            <i class="fas fa-info-circle me-1 text-primary"></i>
                            Click <strong>Revision</strong> to add a new revision row, or use <strong>Edit / Delete</strong> on any revision.
                        </div>
                        <button type="button" id="btnAddRevision" class="btn btn-primary px-4 py-2 fw-semibold">
                            <i class="fas fa-plus me-2"></i> Revision
                        </button>
                    <?php else: ?>
                        <div class="text-muted small">
                            <i class="fas fa-info-circle me-1 text-primary"></i> 
                            Empty cells clear targets. The table updates totals automatically.
                        </div>
                        <button type="submit" class="btn btn-primary px-5 py-2 fw-semibold">
                            <i class="fas fa-save me-2"></i> Save Fixed Assignments
                        </button>
                    <?php endif; ?>
                </div>
            </form>

            <?php if ($selected_tm_id > 0): ?>
            <form method="post" id="revisionActionForm" class="d-none">
                <input type="hidden" name="action" id="revFormAction" value="">
                <input type="hidden" name="rev_tm_id" value="<?= $selected_tm_id ?>">
                <input type="hidden" name="rev_date" id="revFormDate" value="">
                <div id="revFormInputs"></div>
            </form>
            <?php endif; ?>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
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

            // Handle Input Visuals and Live Totals
            const inputs = document.querySelectorAll('.target-input');
            
            inputs.forEach(input => {
                input.addEventListener('input', function() {
                    // Toggle highlight class based on value
                    if(this.value !== '' && parseFloat(this.value) > 0) {
                        this.classList.add('has-value');
                    } else {
                        this.classList.remove('has-value');
                    }
                    
                    // Calculate live row totals
                    const empId = this.getAttribute('data-empid');
                    const rowInputs = document.querySelectorAll(`.target-input[data-empid="${empId}"]`);
                    let total = 0;
                    
                    rowInputs.forEach(inp => {
                        const val = parseFloat(inp.value);
                        if(!isNaN(val)) total += val;
                    });
                    
                    const totalCell = document.getElementById(`total_${empId}`);
                    if(totalCell) {
                        totalCell.textContent = total > 0 ? total : '-';
                    }
                });
            });
        });
    </script>
    <script>
document.addEventListener("DOMContentLoaded", function() {
    <?php if ($selected_tm_id == 0): ?>
    const firstRowInputs = document.querySelectorAll('table tbody tr:first-child input');

    firstRowInputs.forEach(function(input, columnIndex) {
        
        // Change from 'input' to 'dblclick'
        input.addEventListener('dblclick', function() {
            let valueToCopy = this.value;
            
            if(confirm("Copy '" + valueToCopy + "' to all rows in this column?")) {
                let allRows = document.querySelectorAll('table tbody tr');
                for (let i = 1; i < allRows.length; i++) {
                    let targetInput = allRows[i].querySelectorAll('input')[columnIndex];
                    if (targetInput) {
                        targetInput.value = valueToCopy;
                    }
                }
            }
        });
        
        // Optional: Add a title tooltip to let users know about this feature
        input.title = "Double-click to apply this value to all rows below";
    });
    <?php else: ?>
    // Single Employee Revision, Edit & Delete Handlers
    const revForm = document.getElementById('revisionActionForm');
    const revFormAction = document.getElementById('revFormAction');
    const revFormDate = document.getElementById('revFormDate');
    const revFormInputs = document.getElementById('revFormInputs');
    const tbody = document.querySelector('table tbody');
    const btnAddRevision = document.getElementById('btnAddRevision');
    const selectedTmName = <?= json_encode($selected_tm_name ?? '') ?>;
    const processList = <?= json_encode(array_column($processes, 'process_id')) ?>;

    function updateRevRowTotal(row) {
        let total = 0;
        row.querySelectorAll('.rev-input').forEach(inp => {
            const val = parseFloat(inp.value);
            if (!isNaN(val)) total += val;
            if (inp.value !== '' && val > 0) {
                inp.classList.add('has-value');
            } else {
                inp.classList.remove('has-value');
            }
        });
        const totalCell = row.querySelector('.rev-row-total');
        if (totalCell) {
            totalCell.textContent = total > 0 ? total : '-';
        }
    }

    function submitRevisionForm(action, revDate, row) {
        revFormAction.value = action;
        revFormDate.value = revDate || '';
        revFormInputs.innerHTML = '';

        if (row) {
            row.querySelectorAll('.rev-input').forEach(inp => {
                const procId = inp.getAttribute('data-procid');
                const hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = `rev_targets[${procId}]`;
                hidden.value = inp.value;
                revFormInputs.appendChild(hidden);
            });
        }
        revForm.submit();
    }

    function cancelRowEdit(row) {
        row.querySelectorAll('.rev-input').forEach(inp => {
            inp.value = inp.getAttribute('data-orig') ?? '';
            inp.disabled = true;
            inp.style.backgroundColor = 'transparent';
            inp.style.border = '1px dashed #ccc';
            inp.style.color = '#888';
        });
        updateRevRowTotal(row);
        const viewActions = row.querySelector('.rev-view-actions');
        const editActions = row.querySelector('.rev-edit-actions');
        if (viewActions) viewActions.classList.remove('d-none');
        if (editActions) {
            editActions.classList.add('d-none');
            editActions.classList.remove('d-flex');
        }
    }

    function bindRowEvents(row) {
        row.querySelectorAll('.rev-input').forEach(inp => {
            inp.addEventListener('input', () => updateRevRowTotal(row));
        });

        const editBtn = row.querySelector('.btn-edit-rev');
        if (editBtn) {
            editBtn.addEventListener('click', () => {
                // Cancel any other row currently being edited
                document.querySelectorAll('.revision-row').forEach(other => {
                    if (other !== row && !other.classList.contains('new-revision-row')) {
                        const otherEdit = other.querySelector('.rev-edit-actions');
                        if (otherEdit && !otherEdit.classList.contains('d-none')) {
                            cancelRowEdit(other);
                        }
                    }
                });

                row.querySelectorAll('.rev-input').forEach(inp => {
                    inp.disabled = false;
                    inp.style.backgroundColor = '';
                    inp.style.border = '';
                    inp.style.color = '';
                });
                updateRevRowTotal(row);

                row.querySelector('.rev-view-actions').classList.add('d-none');
                const editActions = row.querySelector('.rev-edit-actions');
                editActions.classList.remove('d-none');
                editActions.classList.add('d-flex');
            });
        }

        const cancelBtn = row.querySelector('.btn-cancel-rev');
        if (cancelBtn) {
            cancelBtn.addEventListener('click', () => cancelRowEdit(row));
        }

        const saveBtn = row.querySelector('.btn-save-rev');
        if (saveBtn) {
            saveBtn.addEventListener('click', () => {
                const revDate = row.getAttribute('data-rev-date');
                submitRevisionForm('edit_revision', revDate, row);
            });
        }

        const deleteBtn = row.querySelector('.btn-delete-rev');
        if (deleteBtn) {
            deleteBtn.addEventListener('click', () => {
                const revDate = row.getAttribute('data-rev-date');
                const revLabel = row.getAttribute('data-rev-label');
                if (confirm(`Are you sure you want to delete "${revLabel}"?`)) {
                    submitRevisionForm('delete_revision', revDate, null);
                }
            });
        }
    }

    document.querySelectorAll('.revision-row').forEach(bindRowEvents);

    if (btnAddRevision && tbody) {
        btnAddRevision.addEventListener('click', () => {
            const existingNew = tbody.querySelector('.new-revision-row');
            if (existingNew) {
                const firstInp = existingNew.querySelector('.rev-input');
                if (firstInp) firstInp.focus();
                return;
            }

            const existingRows = tbody.querySelectorAll('.revision-row');
            const nextSno = existingRows.length + 1;
            const nextRevNum = existingRows.length; // index 0 = Assigned Target, so length == next R#
            const lastRow = existingRows[existingRows.length - 1];

            // Copy latest values from the last row (carry-forward)
            const latestValues = {};
            if (lastRow) {
                lastRow.querySelectorAll('.rev-input').forEach(inp => {
                    latestValues[inp.getAttribute('data-procid')] = inp.value;
                });
            }

            const todayStr = new Date().toLocaleDateString('en-GB', {
                day: '2-digit', month: 'short', year: 'numeric'
            }).replace(/ /g, '-');

            const newRow = document.createElement('tr');
            newRow.className = 'revision-row new-revision-row';
            newRow.style.backgroundColor = '#f8fbff';

            let cellsHtml = `
                <td class="sticky-col col-sno">${nextSno}</td>
                <td class="sticky-col col-total rev-row-total">-</td>
                <td class="sticky-col col-name ps-3">
                    <div class="emp-name">${selectedTmName}</div>
                    <div class="emp-id text-primary fw-bold">R${nextRevNum}: Revised Target ${nextRevNum}</div>
                    <div class="text-secondary small fw-normal" style="font-size: 11px;">
                        <i class="far fa-calendar-alt me-1"></i>${todayStr}
                    </div>
                    <div class="mt-1 d-flex gap-1">
                        <button type="button" class="btn btn-success btn-sm py-0 px-2 btn-save-new-rev" style="font-size: 11px;">
                            <i class="fas fa-check me-1"></i>Save
                        </button>
                        <button type="button" class="btn btn-secondary btn-sm py-0 px-2 btn-cancel-new-rev" style="font-size: 11px;">
                            <i class="fas fa-times me-1"></i>Cancel
                        </button>
                    </div>
                </td>
            `;

            processList.forEach(procId => {
                const val = latestValues[procId] ?? '';
                const hasValClass = (val !== '' && parseFloat(val) > 0) ? 'has-value' : '';
                cellsHtml += `
                    <td class="target-cell">
                        <input type="number" value="${val}" data-procid="${procId}" class="target-input rev-input ${hasValClass}" min="0" placeholder="-">
                    </td>
                `;
            });

            newRow.innerHTML = cellsHtml;
            tbody.appendChild(newRow);
            updateRevRowTotal(newRow);

            newRow.querySelectorAll('.rev-input').forEach(inp => {
                inp.addEventListener('input', () => updateRevRowTotal(newRow));
            });

            newRow.querySelector('.btn-cancel-new-rev').addEventListener('click', () => {
                newRow.remove();
            });

            newRow.querySelector('.btn-save-new-rev').addEventListener('click', () => {
                submitRevisionForm('add_revision', '', newRow);
            });

            newRow.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        });
    }
    <?php endif; ?>
});
</script>
</body>
</html>