<?php
// add_team_member.php
require 'db.php';
require 'header.php';

/* ADD THIS BLOCK AFTER require 'header.php' */
$mode = isset($_GET['mode']) ? $_GET['mode'] : 'add';
$emp_username = isset($_GET['emp_username']) ? $_GET['emp_username'] : '';
$tl_name = isset($_GET['tl_name']) ? $_GET['tl_name'] : '';

$selected_emp_id = "";
$selected_process = "";

if ($mode == 'edit') {
    // Fetch current assignment details to pre-fill
    $edit_sql = "SELECT employee_id, process FROM employee_master WHERE employee_username = '$emp_username'";
    $edit_res = $mysqli->query($edit_sql);
    if($row = $edit_res->fetch_assoc()){
        $selected_emp_id = $row['employee_id'];
        $selected_process = $row['process']; // This usually stores the process name or ID
    }
}

// 1. Fetch Employees (ID and Name) under this Reporting Manager (Team Leader)
$tl_name_esc = $mysqli->real_escape_string($tl_name);
$emp_query = "
    SELECT employee_id, employee_username, employee_name 
    FROM employee_master 
    WHERE (user_role_id = 4 OR user_role_id = 11) 
      AND status = 'Active'
      AND (
          CAST(reporting_manager AS CHAR) COLLATE utf8mb4_unicode_ci = '$tl_name_esc'
          OR CAST(reporting_manager AS CHAR) COLLATE utf8mb4_unicode_ci IN (
              SELECT CAST(employee_username AS CHAR) COLLATE utf8mb4_unicode_ci 
              FROM employee_master 
              WHERE CAST(employee_name AS CHAR) COLLATE utf8mb4_unicode_ci = '$tl_name_esc'
          )
      )
    ORDER BY employee_username ASC
";
$emp_result = $mysqli->query($emp_query);

// 2. Fetch Only XML Processes from process_master
$proc_query = "SELECT process_id, process_name FROM process_master ORDER BY process_name ASC";
$proc_result = $mysqli->query($proc_query);
?>

<!-- Select2 CSS for Searchable Dropdown -->
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet" />
<style>
    .main-content { padding-top: 90px !important; }
    .form-card { max-width: 800px; margin: auto; background: white; padding: 35px 40px; border-radius: 12px; box-shadow: 0 10px 30px rgba(0,0,0,0.08); border: 1px solid #e9ecef; }
    .form-label { font-weight: 600; color: #5a6268; margin-bottom: 8px; }
    .select2-container--default .select2-selection--single { height: 45px; padding-top: 8px; border: 1px solid #ced4da; }
    .btn-grey { background-color: #5e6b77; color: white; transition: 0.3s; }
    .btn-grey:hover { background-color: #4a545e; color: white; }
</style>

<div class="main-content">
    <div style="max-width: 800px; margin: 0 auto 20px auto;">
        <div class="page-title-container" style="background-color: #6c757d !important; background: #6c757d !important; color: #ffffff !important; padding: 14px 22px !important; border-radius: 12px !important; display: flex !important; justify-content: space-between !important; align-items: center !important; box-shadow: 0 4px 12px rgba(0,0,0,0.1);">
            <div class="d-flex align-items-center">
                <i class="fas <?php echo ($mode == 'edit') ? 'fa-user-edit' : 'fa-user-plus'; ?> fa-lg me-3 text-white"></i>
                <div>
                    <h5 class="mb-0 text-white fw-bold"><?php echo ($mode == 'edit') ? 'Edit Member Assignment' : 'Add Team Member'; ?></h5>
                    <small style="color: rgba(255,255,255,0.85);">Team Master - Assign team members and processes</small>
                </div>
            </div>
            <a href="team_view.php" class="btn btn-secondary btn-sm" style="margin-left: auto !important;">
                <i class="fas fa-arrow-left me-1"></i> Back to Team
            </a>
        </div>
    </div>

    <div class="form-card">
            
            <form action="save_team_member.php" method="POST">
                <?php if($mode == 'edit'): ?>
                    <input type="hidden" name="employee_id" value="<?php echo $selected_emp_id; ?>">
                <?php endif; ?>
                <!-- Pre-filled Team Leader Name -->
                <div class="mb-4">
                    <label class="form-label">Team Leader Name</label>
                    <input type="text" class="form-control bg-light" name="reporting_manager" value="<?php echo $tl_name; ?>" readonly>
                </div>

                <!-- Searchable Employee Selection -->
                <div class="mb-4">
                    <label class="form-label">Select Employee (Search by ID or Name)</label>
                    <select name="employee_id" class="form-select searchable-select" required <?php echo ($mode == 'edit') ? 'disabled' : ''; ?>>
                        <option value="">-- Start typing ID or Name --</option>
                        <?php while($row = $emp_result->fetch_assoc()): ?>
                            <option value="<?php echo $row['employee_id']; ?>" <?php echo ($row['employee_id'] == $selected_emp_id) ? 'selected' : ''; ?>>
                                <?php echo $row['employee_username'] . " - " . $row['employee_name']; ?>
                            </option>
                        <?php endwhile; ?>
                    </select>
                </div>

                <!-- Process Selection (matching Profile Edit Process Assignment) -->
                <div class="mb-4">
                    <label class="form-label d-block mb-2">Process Assignment</label>
                    <div class="border rounded p-3 bg-light">
                        <?php
                        $chk_tpl = $mysqli->query("SELECT 1 FROM process_master WHERE UPPER(TRIM(process_name)) = 'TEMPLATE' LIMIT 1");
                        if ($chk_tpl && $chk_tpl->num_rows === 0) {
                            $mysqli->query("INSERT INTO process_master (process_name, status) VALUES ('TEMPLATE', 'Active')");
                        }
                        $processes = $mysqli->query("SELECT process_id, process_name FROM process_master WHERE status='Active' ORDER BY process_id");
                        $savedIds = [];
                        $savedNames = [];
                        if (!empty($selected_process)) {
                            foreach (explode(',', (string)$selected_process) as $sp) {
                                $sp = trim($sp);
                                if ($sp === '') continue;
                                if (ctype_digit($sp)) {
                                    $savedIds[] = (int)$sp;
                                } else {
                                    $savedNames[] = strtolower($sp);
                                }
                            }
                        }

                        $ce = $pag = $others = [];
                        if ($processes) {
                            while ($prow = $processes->fetch_assoc()) {
                                $pname = $prow['process_name'];
                                if ($pname === "CE" || str_ends_with($pname, "-CE") || $pname === "LE" || $pname === "Sub TL") {
                                    $ce[] = $prow;
                                } elseif ($pname === "PAG" || str_ends_with($pname, "-PAG") || $pname === "QC" || $pname === "TAB/IMG" || $pname === "PRE-PAG" || $pname === "AP" || $pname === "AP_CRX" || $pname === "CE-REF" || strcasecmp($pname, "TEMPLATE") === 0) {
                                    $pag[] = $prow;
                                } else {
                                    $others[] = $prow;
                                }
                            }
                        }

                        $renderProcGroup = function ($groupName, $items) use ($savedIds, $savedNames) {
                            echo "<div class='mb-2'><h6 class='mb-2'><b>" . htmlspecialchars($groupName) . "</b></h6><div class='row'>";
                            foreach ($items as $prow) {
                                $pid = (int)$prow['process_id'];
                                $pname = (string)$prow['process_name'];
                                $checked = (in_array($pid, $savedIds, true) || in_array(strtolower($pname), $savedNames, true)) ? 'checked' : '';
                                echo '<div class="col-md-3 mb-2">
                                        <div class="form-check form-switch">
                                            <input type="checkbox" class="form-check-input" name="process[]" value="' . $pid . '" ' . $checked . ' id="tm_proc_' . $pid . '" role="switch">
                                            <label class="form-check-label small" for="tm_proc_' . $pid . '">' . htmlspecialchars($pname) . '</label>
                                        </div>
                                      </div>';
                            }
                            echo "</div></div><hr class='my-2'>";
                        };

                        $renderProcGroup("CE Processes", $ce);
                        $renderProcGroup("PAG Processes", $pag);
                        $renderProcGroup("XML Processes", $others);
                        ?>
                    </div>
                </div>

                <div class="d-flex justify-content-between mt-5">
                    <a href="team_view.php" class="btn btn-secondary px-4"><i class="fas fa-arrow-left me-2"></i>Cancel</a>
                    <button type="submit" class="btn btn-primary px-5 py-2 fw-bold">
    <i class="fas fa-save me-2"></i>
    <?php echo ($mode == 'edit') ? 'Update Assignment' : 'Assign Member'; ?>
</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Scripts -->
    <script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script>
        $(document).ready(function() {
            $('.searchable-select').select2({
                width: '100%'
            });
        });
    </script>
</body>
</html>