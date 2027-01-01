<?php
// save_team_member.php
require 'db.php';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $emp_id = isset($_POST['employee_id']) ? (int)$_POST['employee_id'] : 0;
    $tl_name = trim($_POST['reporting_manager'] ?? '');
    if (isset($_POST['process']) && is_array($_POST['process'])) {
        $procIds = array_values(array_filter(array_map('intval', $_POST['process']), fn($v) => $v > 0));
        $process_id = implode(',', $procIds);
    } else {
        $process_id = trim($_POST['process_id'] ?? '');
    }

    if ($emp_id <= 0) {
        die("Invalid Employee ID");
    }

    // Update reporting_manager and primary process in employee_master
    $sql = "UPDATE employee_master SET reporting_manager = ?, process = ? WHERE employee_id = ?";
    $stmt = $mysqli->prepare($sql);
    $stmt->bind_param("ssi", $tl_name, $process_id, $emp_id);

    if ($stmt->execute()) {
        header("Location: team_view.php?msg=Member Assigned Successfully");
    } else {
        echo "Error updating record: " . $mysqli->error;
    }
    $stmt->close();
    $mysqli->close();
}
?>