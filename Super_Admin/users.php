<?php
require_once 'db.php';
require_once __DIR__ . '/../includes/master_excel_helper.php';
require_once __DIR__ . '/../portal_table_reorder.php';
tapasi_ensure_display_order_column($mysqli, 'users');
tapasi_ensure_display_order_column($mysqli, 'employee_master');
if (session_status() === PHP_SESSION_NONE) { session_start(); }

$message = '';
$today = date('Y-m-d');
$default_dob = date('Y-m-d', strtotime('-20 years'));
$added_by = trim((string)($_SESSION['adminname'] ?? $_SESSION['ename'] ?? $_SESSION['username'] ?? 'Super Admin'));

function resolve_team_id($mysqli, $posted_team_id, $reporting_manager, $role_id) {
    if ($posted_team_id > 0) {
        return $posted_team_id;
    }
    if ($reporting_manager !== '') {
        $rm_stmt = $mysqli->prepare("SELECT team_id FROM employee_master WHERE employee_name = ? AND team_id > 0 LIMIT 1");
        if ($rm_stmt) {
            $rm_stmt->bind_param("s", $reporting_manager);
            $rm_stmt->execute();
            $rm_res = $rm_stmt->get_result()->fetch_assoc();
            $rm_stmt->close();
            if (!empty($rm_res['team_id'])) {
                return (int)$rm_res['team_id'];
            }
        }
    }
    if ($role_id === 10) return 8; // IT
    if ($role_id === 9 || $role_id === 18) return 9; // SM / Sales
    return 0;
}

if (isset($_GET['export_excel'])) {
    $rows = [];
    $res = $mysqli->query("
        SELECT u.username, r.role_name, em.employee_name, em.email, em.phone, em.date_of_birth, em.joining_date, em.reporting_manager, tm.team_name, u.created_at
        FROM users u
        LEFT JOIN user_role_master r ON u.role_id = r.role_id
        LEFT JOIN employee_master em ON u.username = em.employee_username
        LEFT JOIN team_master tm ON em.team_id = tm.team_id
        ORDER BY u.display_order ASC, u.id DESC
    ");
    if ($res) {
        while ($r = $res->fetch_assoc()) {
            $rows[] = [$r['employee_name'] ?? '', $r['username'], $r['role_name'] ?? '', $r['email'] ?? '', $r['phone'] ?? '', $r['date_of_birth'] ?? '', $r['joining_date'] ?? '', $r['reporting_manager'] ?? '', $r['team_name'] ?? '', $r['created_at'] ?? ''];
        }
    }
    tapasi_output_excel_xls('users_master_' . date('Ymd') . '.xls', ['Employee Name', 'Username', 'Role', 'Email', 'Phone', 'DOB', 'Joining Date', 'Reporting Manager', 'Team', 'Created At'], $rows);
}

if (isset($_GET['sample_excel'])) {
    tapasi_output_csv('users_sample.csv', ['Employee Name', 'Username', 'Role Name', 'Password', 'Email', 'Phone', 'DOB (YYYY-MM-DD)', 'Joining Date (YYYY-MM-DD)', 'Reporting Manager', 'Team Name'], [['John Doe', 'TPS999', 'TM', 'Pass@123', 'john@example.com', '9876543210', '1998-05-10', date('Y-m-d'), 'priya', 'XML']]);
}

// Handle form actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (($_POST['action'] ?? '') === 'reorder') {
        $rawOrder = $_POST['order'] ?? '';
        $decoded = is_string($rawOrder) ? json_decode($rawOrder, true) : (is_array($rawOrder) ? $rawOrder : []);
        if (!is_array($decoded) || empty($decoded)) {
            http_response_code(400);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => 'No valid IDs provided']);
            exit;
        }
        $mysqli->begin_transaction();
        try {
            $stmtUsers = $mysqli->prepare("UPDATE `users` SET `display_order` = ? WHERE `id` = ?");
            $stmtEmp = $mysqli->prepare("UPDATE `employee_master` SET `display_order` = ? WHERE `employee_id` = ?");
            $pos = 1;
            foreach ($decoded as $token) {
                if (!is_string($token) || strpos($token, ':') === false) continue;
                list($tbl, $idStr) = explode(':', $token, 2);
                $intId = (int)$idStr;
                if ($intId <= 0) continue;
                if ($tbl === 'users' && $stmtUsers) {
                    $stmtUsers->bind_param('ii', $pos, $intId);
                    $stmtUsers->execute();
                    $pos++;
                } elseif ($tbl === 'employee_master' && $stmtEmp) {
                    $stmtEmp->bind_param('ii', $pos, $intId);
                    $stmtEmp->execute();
                    $pos++;
                }
            }
            if ($stmtUsers) $stmtUsers->close();
            if ($stmtEmp) $stmtEmp->close();
            $mysqli->commit();
            header('Content-Type: application/json');
            echo json_encode(['success' => true]);
        } catch (Throwable $e) {
            $mysqli->rollback();
            http_response_code(500);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => 'Failed to save order']);
        }
        exit;
    }
    if (($_POST['action'] ?? '') === 'import_excel') {
        if (empty($_FILES['excel_file']['tmp_name'])) {
            header("Location: users.php?msg=" . urlencode('Please select an Excel/CSV file.') . "&type=danger");
            exit;
        }
        $parsed = tapasi_parse_spreadsheet($_FILES['excel_file']['tmp_name'], $_FILES['excel_file']['name'] ?? '');
        if (!$parsed['ok']) {
            header("Location: users.php?msg=" . urlencode($parsed['error']) . "&type=danger");
            exit;
        }
        $roleMap = [];
        $rres = $mysqli->query("SELECT role_id, role_name FROM user_role_master");
        if ($rres) { while ($rr = $rres->fetch_assoc()) $roleMap[strtolower(trim($rr['role_name']))] = (int)$rr['role_id']; }
        $teamMap = [];
        $tres = $mysqli->query("SELECT team_id, team_name FROM team_master");
        if ($tres) { while ($tr = $tres->fetch_assoc()) $teamMap[strtolower(trim($tr['team_name']))] = (int)$tr['team_id']; }

        $added = 0; $skipped = 0;
        foreach ($parsed['rows'] as $idx => $r) {
            if ($idx === 0) continue;
            $ename = trim((string)($r[0] ?? ''));
            $uname = trim((string)($r[1] ?? ''));
            $rname = strtolower(trim((string)($r[2] ?? '')));
            $pass  = trim((string)($r[3] ?? ''));
            if ($pass === '') $pass = 'Tapasi@123';
            $email = trim((string)($r[4] ?? ''));
            $phone = trim((string)($r[5] ?? ''));
            $dob   = trim((string)($r[6] ?? '')) ?: $default_dob;
            $jdate = trim((string)($r[7] ?? '')) ?: $today;
            $rm    = trim((string)($r[8] ?? ''));
            $tname = strtolower(trim((string)($r[9] ?? '')));
            $rid   = $roleMap[$rname] ?? 0;
            $tid   = $teamMap[$tname] ?? 0;
            if ($ename === '' || $uname === '' || $rid <= 0) { $skipped++; continue; }

            $chk = $mysqli->prepare("SELECT id FROM users WHERE username = ?");
            $chk->bind_param("s", $uname);
            $chk->execute();
            $chk->store_result();
            if ($chk->num_rows > 0) { $chk->close(); $skipped++; continue; }
            $chk->close();

            $phash = password_hash($pass, PASSWORD_DEFAULT);
            $ins = $mysqli->prepare("INSERT INTO users (username, role_id, password_hash, created_at, created_by) VALUES (?, ?, ?, NOW(), ?)");
            $ins->bind_param("siss", $uname, $rid, $phash, $added_by);
            if ($ins->execute()) {
                $ins->close();
                $echk = $mysqli->prepare("SELECT employee_id FROM employee_master WHERE employee_username = ?");
                $echk->bind_param("s", $uname);
                $echk->execute();
                $eex = $echk->get_result()->num_rows > 0;
                $echk->close();
                $tval = $tid > 0 ? $tid : null;
                if (!$eex) {
                    $emd5 = md5($pass);
                    $eins = $mysqli->prepare("INSERT INTO employee_master (employee_name, employee_username, password_hash, email, phone, date_of_birth, joining_date, reporting_manager, user_role_id, team_id, created_by, created_date, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), 'Active')");
                    $eins->bind_param("ssssssssiis", $ename, $uname, $emd5, $email, $phone, $dob, $jdate, $rm, $rid, $tval, $added_by);
                    $eins->execute();
                    $eins->close();
                }
                $added++;
            } else {
                $ins->close();
                $skipped++;
            }
        }
        $message = '<div class="alert alert-' . ($added > 0 ? 'success' : 'warning') . ' alert-dismissible fade show">Import completed: ' . $added . ' added, ' . $skipped . ' skipped.<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>';
    }
    if (isset($_POST['create_user'])) {
        $employee_name = trim($_POST['employee_name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $role_id = (int)($_POST['role_id'] ?? 0);
        $password = $_POST['password'] ?? '';
        $confirm_password = $_POST['confirm_password'] ?? $password;
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $date_of_birth = trim($_POST['date_of_birth'] ?? '');
        $joining_date = trim($_POST['joining_date'] ?? '') ?: $today;
        $reporting_manager = trim($_POST['reporting_manager'] ?? '');
        $team_id = resolve_team_id($mysqli, (int)($_POST['team_id'] ?? 0), $reporting_manager, $role_id);

        if ($employee_name === '' || $username === '' || $email === '' || $phone === '' || $date_of_birth === '' || $joining_date === '' || $role_id <= 0 || $reporting_manager === '') {
            $message = '<div class="alert alert-danger">Please fill in all required fields!</div>';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = '<div class="alert alert-danger">Please enter a valid email address!</div>';
        } elseif ($password !== $confirm_password) {
            $message = '<div class="alert alert-danger">Passwords do not match!</div>';
        } else {
            // Check if username exists
            $check_query = "SELECT id FROM users WHERE username = ?";
            $check_stmt = $mysqli->prepare($check_query);
            $check_stmt->bind_param("s", $username);
            $check_stmt->execute();
            $check_result = $check_stmt->get_result();
            
            if ($check_result->num_rows > 0) {
                $message = '<div class="alert alert-danger">Username already exists!</div>';
            } else {
                // Create new user
                $password_hash = password_hash($password, PASSWORD_DEFAULT);
                $query = "INSERT INTO users (username, role_id, password_hash, created_at, created_by) 
                         VALUES (?, ?, ?, NOW(), ?)";
                
                $stmt = $mysqli->prepare($query);
                $stmt->bind_param("siss", $username, $role_id, $password_hash, $added_by);
                
                if ($stmt->execute()) {
                    // Sync employee details & corresponding team into employee_master
                    $emp_check = $mysqli->prepare("SELECT employee_id FROM employee_master WHERE employee_username = ?");
                    $emp_check->bind_param("s", $username);
                    $emp_check->execute();
                    $emp_exists = $emp_check->get_result()->num_rows > 0;
                    $emp_check->close();
                    $team_val = $team_id > 0 ? $team_id : null;

                    if ($emp_exists) {
                        $emp_upd = $mysqli->prepare("UPDATE employee_master SET employee_name = ?, email = ?, phone = ?, date_of_birth = ?, joining_date = ?, reporting_manager = ?, user_role_id = ?, team_id = COALESCE(?, team_id) WHERE employee_username = ?");
                        $emp_upd->bind_param("ssssssiis", $employee_name, $email, $phone, $date_of_birth, $joining_date, $reporting_manager, $role_id, $team_val, $username);
                        $emp_upd->execute();
                        $emp_upd->close();
                    } else {
                        $emp_md5 = md5($password);
                        $emp_ins = $mysqli->prepare("INSERT INTO employee_master (employee_name, employee_username, password_hash, email, phone, date_of_birth, joining_date, reporting_manager, user_role_id, team_id, created_by, created_date, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), 'Active')");
                        $emp_ins->bind_param("ssssssssiis", $employee_name, $username, $emp_md5, $email, $phone, $date_of_birth, $joining_date, $reporting_manager, $role_id, $team_val, $added_by);
                        $emp_ins->execute();
                        $emp_ins->close();
                    }

                    $message = '<div class="alert alert-success">User created successfully and assigned to the team!</div>';
                } else {
                    $message = '<div class="alert alert-danger">Failed to create user!</div>';
                }
            }
        }
    }
    
    elseif (isset($_POST['update_user'])) {
        $user_id = (int)$_POST['user_id'];
        $source_table = $_POST['source_table'] ?? 'users';
        $employee_name = trim($_POST['employee_name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $role_id = (int)($_POST['role_id'] ?? 0);
        $password = $_POST['password'] ?? '';
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        $date_of_birth = trim($_POST['date_of_birth'] ?? '');
        $joining_date = trim($_POST['joining_date'] ?? '');
        $reporting_manager = trim($_POST['reporting_manager'] ?? '');
        $team_id = resolve_team_id($mysqli, (int)($_POST['team_id'] ?? 0), $reporting_manager, $role_id);
        $team_val = $team_id > 0 ? $team_id : null;
        $dob_val = $date_of_birth !== '' ? $date_of_birth : null;
        $join_val = $joining_date !== '' ? $joining_date : null;

        if ($source_table === 'employee_master') {
            if (!empty($password)) {
                $emp_md5 = md5($password);
                $stmt = $mysqli->prepare("UPDATE employee_master SET employee_name = ?, employee_username = ?, email = ?, phone = ?, date_of_birth = ?, joining_date = ?, reporting_manager = ?, user_role_id = ?, team_id = COALESCE(?, team_id), password_hash = ? WHERE employee_id = ?");
                $stmt->bind_param("sssssssiisi", $employee_name, $username, $email, $phone, $dob_val, $join_val, $reporting_manager, $role_id, $team_val, $emp_md5, $user_id);
            } else {
                $stmt = $mysqli->prepare("UPDATE employee_master SET employee_name = ?, employee_username = ?, email = ?, phone = ?, date_of_birth = ?, joining_date = ?, reporting_manager = ?, user_role_id = ?, team_id = COALESCE(?, team_id) WHERE employee_id = ?");
                $stmt->bind_param("sssssssiii", $employee_name, $username, $email, $phone, $dob_val, $join_val, $reporting_manager, $role_id, $team_val, $user_id);
            }

            if ($stmt->execute()) {
                $message = '<div class="alert alert-success">User updated successfully!</div>';
            } else {
                $message = '<div class="alert alert-danger">Failed to update user!</div>';
            }
            $stmt->close();
        } else {
            if (!empty($password)) {
                // Update with new password
                $password_hash = password_hash($password, PASSWORD_DEFAULT);
                $query = "UPDATE users SET username = ?, role_id = ?, password_hash = ? WHERE id = ?";
                $stmt = $mysqli->prepare($query);
                $stmt->bind_param("sisi", $username, $role_id, $password_hash, $user_id);
            } else {
                // Update without changing password
                $query = "UPDATE users SET username = ?, role_id = ? WHERE id = ?";
                $stmt = $mysqli->prepare($query);
                $stmt->bind_param("sii", $username, $role_id, $user_id);
            }
            
            if ($stmt->execute()) {
                // Sync updated details to employee_master if a matching record exists
                $emp_check = $mysqli->prepare("SELECT employee_id FROM employee_master WHERE employee_username = ?");
                $emp_check->bind_param("s", $username);
                $emp_check->execute();
                $emp_exists = $emp_check->get_result()->num_rows > 0;
                $emp_check->close();

                if ($emp_exists && $employee_name !== '') {
                    $emp_upd = $mysqli->prepare("UPDATE employee_master SET employee_name = ?, email = ?, phone = ?, date_of_birth = ?, joining_date = ?, reporting_manager = ?, user_role_id = ?, team_id = COALESCE(?, team_id) WHERE employee_username = ?");
                    $emp_upd->bind_param("ssssssiis", $employee_name, $email, $phone, $dob_val, $join_val, $reporting_manager, $role_id, $team_val, $username);
                    $emp_upd->execute();
                    $emp_upd->close();
                }
                $message = '<div class="alert alert-success">User updated successfully!</div>';
            } else {
                $message = '<div class="alert alert-danger">Failed to update user!</div>';
            }
        }
    }
    
    elseif (isset($_POST['delete_user'])) {
        $user_id = (int)$_POST['user_id'];
        $source_table = $_POST['source_table'] ?? 'users';
        
        if ($source_table === 'employee_master') {
            $stmt = $mysqli->prepare("DELETE FROM employee_master WHERE employee_id = ?");
        } else {
            $stmt = $mysqli->prepare("DELETE FROM users WHERE id = ?");
        }
        $stmt->bind_param("i", $user_id);
        
        if ($stmt->execute()) {
            $message = '<div class="alert alert-success">User deleted successfully!</div>';
        } else {
            $message = '<div class="alert alert-danger">Failed to delete user!</div>';
        }
    }
}

// Get active roles for dropdown
$roles_query = "SELECT role_id, role_name, role_description 
               FROM user_role_master 
               WHERE status = 'active' 
               ORDER BY role_name";
$roles_result = $mysqli->query($roles_query);

// Get active teams for dropdown
$teams_result = $mysqli->query("SELECT team_id, team_name FROM team_master WHERE status = 'Active' ORDER BY team_name");
$teams_list = [];
if ($teams_result && $teams_result->num_rows > 0) {
    while ($tm_row = $teams_result->fetch_assoc()) {
        $teams_list[] = $tm_row;
    }
}

// Get active Super Admins & Team Leaders with their team_id for Reporting Manager dropdown
$team_leaders_result = $mysqli->query("
    SELECT CONVERT(employee_name USING utf8mb4) COLLATE utf8mb4_unicode_ci AS employee_name, team_id FROM employee_master WHERE user_role_id IN (2, 3) AND status = 'Active'
    UNION
    SELECT CONVERT(COALESCE(NULLIF(e.employee_name, ''), u.username) USING utf8mb4) COLLATE utf8mb4_unicode_ci AS employee_name, COALESCE(e.team_id, 12) AS team_id
    FROM users u
    LEFT JOIN employee_master e ON u.username = e.employee_username
    WHERE u.role_id = 2
    ORDER BY employee_name
");
$team_leaders_list = [['employee_name' => 'Super Admin', 'team_id' => 12]];
$seen_managers = ['super admin' => true];
if ($team_leaders_result && $team_leaders_result->num_rows > 0) {
    while ($tl = $team_leaders_result->fetch_assoc()) {
        $mgr_key = strtolower(trim((string)($tl['employee_name'] ?? '')));
        if ($mgr_key !== '' && !isset($seen_managers[$mgr_key])) {
            $seen_managers[$mgr_key] = true;
            $team_leaders_list[] = $tl;
        }
    }
}

// Get all users and all employees (unified list from users + employee_master)
$users_query = "SELECT * FROM (
                SELECT u.id, 'users' AS source_table, u.username, u.role_id, u.created_at, u.display_order,
                       CONVERT(COALESCE(NULLIF(e.created_by, ''), NULLIF(u.created_by, ''), '') USING utf8mb4) COLLATE utf8mb4_unicode_ci AS created_by,
                       r.role_name, r.role_description, r.status as role_status,
                       e.employee_name, e.email, e.phone, e.date_of_birth, e.joining_date, e.reporting_manager,
                       e.team_id, t.team_name
                FROM users u
                LEFT JOIN user_role_master r ON u.role_id = r.role_id
                LEFT JOIN employee_master e ON u.username = e.employee_username
                LEFT JOIN team_master t ON e.team_id = t.team_id
                UNION ALL
                SELECT e.employee_id AS id, 'employee_master' AS source_table, e.employee_username AS username, e.user_role_id AS role_id,
                       COALESCE(e.created_date, e.joining_date) AS created_at, e.display_order,
                       CONVERT(COALESCE(NULLIF(e.created_by, ''), '') USING utf8mb4) COLLATE utf8mb4_unicode_ci AS created_by,
                       r.role_name, r.role_description, r.status as role_status,
                       e.employee_name, e.email, e.phone, e.date_of_birth, e.joining_date, e.reporting_manager,
                       e.team_id, t.team_name
                FROM employee_master e
                LEFT JOIN users u ON e.employee_username = u.username
                LEFT JOIN user_role_master r ON e.user_role_id = r.role_id
                LEFT JOIN team_master t ON e.team_id = t.team_id
                WHERE u.id IS NULL
                ) AS combined_users
                ORDER BY
                CASE
                    WHEN LOWER(COALESCE(role_name, '')) LIKE '%super%' THEN 1
                    WHEN LOWER(COALESCE(role_name, '')) = 'admin' THEN 2
                    WHEN LOWER(COALESCE(role_name, '')) = 'hr' THEN 3
                    WHEN LOWER(COALESCE(role_name, '')) LIKE '%system%' THEN 4
                    WHEN LOWER(COALESCE(role_name, '')) = 'it' THEN 5
                    WHEN LOWER(COALESCE(role_name, '')) IN ('sales tl', 'sm') OR LOWER(COALESCE(role_name, '')) LIKE '%sales%tl%' THEN 6
                    WHEN LOWER(COALESCE(role_name, '')) IN ('sales tm', 'sales') OR LOWER(COALESCE(role_name, '')) LIKE '%sales%tm%'
                         OR (LOWER(COALESCE(role_name, '')) = 'tm' AND (LOWER(COALESCE(reporting_manager, '')) LIKE '%sales%' OR LOWER(COALESCE(username, '')) LIKE '%sales%')) THEN 7
                    WHEN LOWER(COALESCE(role_name, '')) IN ('tl', 'team lead') THEN 8
                    WHEN LOWER(COALESCE(role_name, '')) IN ('sub tl', 'subtl') THEN 9
                    WHEN LOWER(COALESCE(role_name, '')) IN ('tm', 'executive') THEN 10
                    ELSE 11
                END ASC,
                (display_order IS NULL) ASC, display_order ASC,
                created_at DESC, username ASC";
$users_result = $mysqli->query($users_query);
$users_list = [];
$linked_profiles_count = 0;
$role_counts = [];
if ($users_result && $users_result->num_rows > 0) {
    while ($u_row = $users_result->fetch_assoc()) {
        $users_list[] = $u_row;
        if (!empty($u_row['employee_name'])) {
            $linked_profiles_count++;
        }
        $r_name = $u_row['role_name'] ?? 'N/A';
        $role_counts[$r_name] = ($role_counts[$r_name] ?? 0) + 1;
    }
}
$total_users_count = count($users_list);
$active_roles_count = ($roles_result) ? $roles_result->num_rows : 0;

$roles_filter_list = [];
if ($roles_result && $roles_result->num_rows > 0) {
    while ($rf = $roles_result->fetch_assoc()) {
        $roles_filter_list[] = $rf;
    }
    $roles_result->data_seek(0);
    usort($roles_filter_list, function ($a, $b) {
        $rank = function ($name) {
            $r = strtolower(trim((string)$name));
            if (strpos($r, 'super') !== false) return 1;
            if ($r === 'admin') return 2;
            if ($r === 'hr') return 3;
            if (strpos($r, 'system') !== false) return 4;
            if ($r === 'it') return 5;
            if (in_array($r, ['sales tl', 'sm'], true) || (strpos($r, 'sales') !== false && strpos($r, 'tl') !== false)) return 6;
            if (in_array($r, ['sales tm', 'sales'], true) || (strpos($r, 'sales') !== false && strpos($r, 'tm') !== false)) return 7;
            if (in_array($r, ['tl', 'team lead'], true)) return 8;
            if (in_array($r, ['sub tl', 'subtl'], true)) return 9;
            if (in_array($r, ['tm', 'executive'], true)) return 10;
            return 11;
        };
        $ra = $rank($a['role_name'] ?? '');
        $rb = $rank($b['role_name'] ?? '');
        if ($ra !== $rb) return $ra <=> $rb;
        return strcasecmp((string)($a['role_name'] ?? ''), (string)($b['role_name'] ?? ''));
    });
}
require 'header.php';
?>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background-color: #f4f6f9;
        }

        /* Ash Page Header Banner (Matching Navbar Color) */
        .page-title-container {
            background: linear-gradient(135deg, #6c757d 0%, #565e64 100%);
            color: white;
            padding: 14px 22px;
            border-radius: 12px;
            margin-bottom: 18px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.08);
            flex-wrap: wrap;
            gap: 15px;
        }

        .page-title-container h2 {
            margin: 0;
            font-size: 1.25rem;
            font-weight: 600;
            color: white;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .page-title-container i {
            color: white;
        }

        /* KPI Summary Cards (scoped prefix to avoid custom_style.css .kpi-card override) */
        .usr-kpi-card {
            background: #ffffff;
            border: 1px solid #e9ecef;
            border-radius: 12px;
            padding: 14px 18px;
            display: flex;
            align-items: center;
            gap: 14px;
            box-shadow: 0 2px 6px rgba(0, 0, 0, 0.04);
            transition: transform 0.18s ease, box-shadow 0.18s ease;
        }

        .usr-kpi-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 16px rgba(0, 0, 0, 0.08);
        }

        .usr-kpi-icon {
            width: 44px;
            height: 44px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.15rem;
            flex-shrink: 0;
        }

        .usr-kpi-label {
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #6c757d;
            font-weight: 600;
            margin-bottom: 2px;
        }

        .usr-kpi-value {
            font-size: 1.35rem;
            font-weight: 700;
            color: #212529;
            line-height: 1.1;
        }

        /* Main Users Card */
        .users-card {
            border: 1px solid #e2e8f0;
            border-radius: 12px;
            overflow: hidden;
            box-shadow: 0 4px 14px rgba(0, 0, 0, 0.05);
            background: #fff;
        }

        .users-card-header {
            background: #5c646c;
            color: #ffffff !important;
            padding: 12px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
        }
        .users-card-header h5,
        .users-card-header > h5 > i {
            color: #ffffff !important;
        }

        .users-toolbar {
            background: #f8fafc;
            border-bottom: 1px solid #e2e8f0;
            padding: 12px 20px;
        }

        /* Table Styling */
        .table-scroll-wrap {
            max-height: 62vh;
            overflow: auto;
        }

        .user-table {
            margin-bottom: 0;
            font-size: 0.875rem;
            vertical-align: middle;
        }

        .user-table thead th {
            position: sticky;
            top: 0;
            z-index: 3;
            background-color: #495057;
            color: #ffffff;
            font-size: 0.75rem;
            font-weight: 600;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            padding: 12px 14px;
            border-bottom: 2px solid #343a40;
            white-space: nowrap;
        }

        .user-table tbody td {
            padding: 11px 14px;
            border-color: #edf2f7;
            color: #2d3748;
        }

        .user-table tbody tr:hover {
            background-color: #f1f5f9 !important;
        }

        .nowrap-cell {
            white-space: nowrap;
        }

        /* Sticky Actions Column */
        .user-table th.sticky-actions,
        .user-table td.sticky-actions {
            position: sticky;
            right: 0;
            z-index: 2;
            background: #ffffff;
            box-shadow: -4px 0 8px rgba(0, 0, 0, 0.04);
        }

        .user-table thead th.sticky-actions {
            z-index: 4;
            background: #495057;
        }

        .user-table tbody tr:hover td.sticky-actions {
            background: #f1f5f9;
        }

        /* Avatar + Username + Role Pills */
        .emp-cell {
            display: flex;
            align-items: center;
            gap: 10px;
            min-width: 150px;
        }

        .emp-avatar {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: #e2e8f0;
            color: #475569;
            font-size: 0.75rem;
            font-weight: 700;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .username-chip {
            font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            font-size: 0.8rem;
            background: #f1f5f9;
            color: #334155;
            border: 1px solid #cbd5e1;
            padding: 3px 8px;
            border-radius: 6px;
            font-weight: 600;
            display: inline-block;
            white-space: nowrap;
        }

        .role-pill {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 0.75rem;
            font-weight: 600;
            white-space: nowrap;
            border: 1px solid transparent;
        }

        .role-superadmin { background: #ede9fe; color: #5b21b6; border-color: #ddd6fe; }
        .role-admin      { background: #dbeafe; color: #1e40af; border-color: #bfdbfe; }
        .role-hr         { background: #fce7f3; color: #9d174d; border-color: #fbcfe8; }
        .role-it         { background: #cffafe; color: #155e75; border-color: #a5f3fc; }
        .role-tl         { background: #dcfce7; color: #166534; border-color: #bbf7d0; }
        .role-tm         { background: #f1f5f9; color: #334155; border-color: #cbd5e1; }
        .role-sales      { background: #fef3c7; color: #92400e; border-color: #fde68a; }
        .role-default    { background: #e2e8f0; color: #334155; border-color: #cbd5e1; }

        .btn-action-edit {
            background: #eff6ff;
            color: #1d4ed8;
            border: 1px solid #bfdbfe;
            font-weight: 600;
            font-size: 0.78rem;
            padding: 4px 10px;
            border-radius: 6px;
            transition: all 0.15s ease;
        }

        .btn-action-edit:hover {
            background: #1d4ed8;
            color: #fff;
            border-color: #1d4ed8;
        }

        .btn-action-delete {
            background: #fef2f2;
            color: #dc2626;
            border: 1px solid #fecaca;
            font-weight: 600;
            font-size: 0.78rem;
            padding: 4px 10px;
            border-radius: 6px;
            transition: all 0.15s ease;
        }

        .btn-action-delete:hover {
            background: #dc2626;
            color: #fff;
            border-color: #dc2626;
        }
    </style>
    <div class="container-fluid px-4 mt-3 mb-4">
        <div class="row">
            <div class="col-12">
                <div class="page-title-container">
                    <h2 class="mb-0 text-white"><i class="fas fa-users"></i> User Management</h2>
                    <div class="d-flex gap-2" style="margin-left: auto;">
                        <a href="users.php?export_excel=1" class="btn btn-outline-light btn-sm px-3 py-2 fw-semibold" style="border-radius: 8px;"><i class="fas fa-file-excel me-1"></i> Export Excel</a>
                        <button type="button" class="btn btn-info btn-sm px-3 py-2 fw-semibold text-white" data-bs-toggle="modal" data-bs-target="#importUsersModal" style="border-radius: 8px;"><i class="fas fa-file-import me-1"></i> Import Excel</button>
                        <button type="button" class="btn btn-success btn-sm px-3 py-2 fw-semibold shadow-sm" data-bs-toggle="modal" data-bs-target="#createUserModal" style="border-radius: 8px;">
                            <i class="fas fa-plus me-1"></i> Add New User
                        </button>
                    </div>
                </div>

                <?php echo $message; ?>

                <!-- KPI Summary Row -->
                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <div class="usr-kpi-card" style="border-left: 4px solid #1d4ed8; background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%);">
                            <div class="usr-kpi-icon" style="background: #eff6ff; color: #1d4ed8;">
                                <i class="fas fa-users"></i>
                            </div>
                            <div>
                                <div class="usr-kpi-label">Total Users</div>
                                <div class="usr-kpi-value"><?php echo $total_users_count; ?></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="usr-kpi-card" style="border-left: 4px solid #059669; background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%);">
                            <div class="usr-kpi-icon" style="background: #ecfdf5; color: #059669;">
                                <i class="fas fa-id-card"></i>
                            </div>
                            <div>
                                <div class="usr-kpi-label">Linked Employee Profiles</div>
                                <div class="usr-kpi-value"><?php echo $linked_profiles_count; ?></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="usr-kpi-card" style="border-left: 4px solid #6d28d9; background: linear-gradient(135deg, #f5f3ff 0%, #ede9fe 100%);">
                            <div class="usr-kpi-icon" style="background: #f5f3ff; color: #6d28d9;">
                                <i class="fas fa-user-shield"></i>
                            </div>
                            <div>
                                <div class="usr-kpi-label">Active Roles</div>
                                <div class="usr-kpi-value"><?php echo $active_roles_count; ?></div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Users List -->
                <div class="users-card">
                    <div class="users-card-header">
                        <h5 class="mb-0 fw-semibold d-flex align-items-center gap-2 text-white" style="color: #ffffff !important;">
                            <i class="fas fa-list" style="color: #ffffff !important;"></i> All Users
                        </h5>
                        <span class="badge bg-light text-dark px-3 py-2 rounded-pill fw-semibold" id="visibleUsersBadge">
                            Showing <?php echo $total_users_count; ?> of <?php echo $total_users_count; ?>
                        </span>
                    </div>

                    <!-- Search & Filter Toolbar -->
                    <div class="users-toolbar">
                        <div class="row g-2 align-items-center">
                            <div class="col-md-5">
                                <div class="input-group input-group-sm">
                                    <span class="input-group-text bg-white border-end-0 text-muted"><i class="fas fa-search"></i></span>
                                    <input type="text" id="userSearchInput" class="form-control border-start-0" placeholder="Search by name, username, email, phone, or manager...">
                                </div>
                            </div>
                            <div class="col-md-3">
                                <select id="roleFilterSelect" class="form-select form-select-sm">
                                    <option value="">All Roles</option>
                                    <?php foreach ($roles_filter_list as $rf): ?>
                                        <option value="<?php echo htmlspecialchars(strtolower($rf['role_name'])); ?>">
                                            <?php echo htmlspecialchars($rf['role_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-auto d-flex align-items-center gap-2">
                                <button type="button" id="applyUserFiltersBtn" class="btn btn-primary btn-sm px-3">
                                    <i class="fas fa-filter me-1"></i> Apply Filters
                                </button>
                                <button type="button" id="resetUserFiltersBtn" class="btn btn-outline-secondary btn-sm px-3">
                                    <i class="fas fa-undo me-1"></i> Reset
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="table-scroll-wrap">
                        <table class="table table-hover user-table" id="usersTable">
                            <thead>
                                <tr>
                                    <th>S.No</th>
                                    <th>Username</th>
                                    <th>Employee Name</th>
                                    <th>Email</th>
                                    <th>Phone</th>
                                    <th>DOB</th>
                                    <th>Joining Date</th>
                                    <th>Role</th>
                                    <th>Team</th>
                                    <th>Reporting Manager</th>
                                    <th>Created By</th>
                                    <th>Created At</th>
                                    <th class="sticky-actions text-center">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($total_users_count > 0): ?>
                                    <?php $i = 0; foreach ($users_list as $user_row): $i++;
                                        $emp_name = trim($user_row['employee_name'] ?? '');
                                        $role_name = trim($user_row['role_name'] ?? 'N/A');
                                        $role_lower = strtolower($role_name);
                                        $role_class = 'role-default';
                                        if (strpos($role_lower, 'super') !== false) $role_class = 'role-superadmin';
                                        elseif ($role_lower === 'admin') $role_class = 'role-admin';
                                        elseif ($role_lower === 'hr') $role_class = 'role-hr';
                                        elseif ($role_lower === 'it') $role_class = 'role-it';
                                        elseif ($role_lower === 'tl' || $role_lower === 'sub tl') $role_class = 'role-tl';
                                        elseif ($role_lower === 'tm') $role_class = 'role-tm';
                                        elseif ($role_lower === 'sales' || $role_lower === 'sm') $role_class = 'role-sales';

                                        $initials = '';
                                        if ($emp_name !== '') {
                                            $parts = preg_split('/\s+/', $emp_name);
                                            $initials = strtoupper(substr($parts[0], 0, 1) . (isset($parts[1]) ? substr($parts[1], 0, 1) : ''));
                                        }
                                        $search_blob = strtolower(implode(' ', [
                                            $emp_name,
                                            $user_row['username'] ?? '',
                                            $user_row['email'] ?? '',
                                            $user_row['phone'] ?? '',
                                            $role_name,
                                            $user_row['team_name'] ?? '',
                                            $user_row['reporting_manager'] ?? '',
                                            $user_row['created_by'] ?? ''
                                        ]));
                                    ?>
                                        <tr class="user-data-row reorder-row"
                                            data-id="<?php echo htmlspecialchars($user_row['source_table'] . ':' . (int)$user_row['id']); ?>"
                                            draggable="true"
                                            data-search="<?php echo htmlspecialchars($search_blob); ?>"
                                            data-role="<?php echo htmlspecialchars($role_lower); ?>">
                                            <td class="nowrap-cell text-muted fw-semibold sno-cell"><span class="drag-handle" title="Drag to reorder"><i class="fas fa-grip-vertical"></i></span><span class="sno-num"><?php echo $i; ?></span></td>
                                            <td class="nowrap-cell">
                                                <span class="username-chip"><?php echo htmlspecialchars($user_row['username']); ?></span>
                                            </td>
                                            <td>
                                                <?php if ($emp_name !== ''): ?>
                                                    <div class="emp-cell">
                                                        <span class="emp-avatar"><?php echo htmlspecialchars($initials); ?></span>
                                                        <span class="fw-semibold text-dark"><?php echo htmlspecialchars($emp_name); ?></span>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="text-muted fst-italic">—</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php if (!empty($user_row['email'])): ?>
                                                    <span class="text-dark"><?php echo htmlspecialchars($user_row['email']); ?></span>
                                                <?php else: ?>
                                                    <span class="text-muted">—</span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="nowrap-cell">
                                                <?php echo !empty($user_row['phone']) ? htmlspecialchars($user_row['phone']) : '<span class="text-muted">—</span>'; ?>
                                            </td>
                                            <td class="nowrap-cell">
                                                <?php echo !empty($user_row['date_of_birth']) ? date('d-m-Y', strtotime($user_row['date_of_birth'])) : '<span class="text-muted">—</span>'; ?>
                                            </td>
                                            <td class="nowrap-cell">
                                                <?php echo !empty($user_row['joining_date']) ? date('d-m-Y', strtotime($user_row['joining_date'])) : '<span class="text-muted">—</span>'; ?>
                                            </td>
                                            <td class="nowrap-cell">
                                                <span class="role-pill <?php echo $role_class; ?>" title="<?php echo htmlspecialchars($user_row['role_description'] ?? ''); ?>">
                                                    <?php echo htmlspecialchars($role_name); ?>
                                                </span>
                                            </td>
                                            <td class="nowrap-cell">
                                                <?php if (!empty($user_row['team_name'])): ?>
                                                    <span class="badge bg-light text-dark border fw-semibold"><?php echo htmlspecialchars($user_row['team_name']); ?></span>
                                                <?php else: ?>
                                                    <span class="text-muted">—</span>
                                                <?php endif; ?>
                                            </td>
                                            <td>
                                                <?php echo !empty($user_row['reporting_manager']) ? htmlspecialchars($user_row['reporting_manager']) : '<span class="text-muted">—</span>'; ?>
                                            </td>
                                            <td class="nowrap-cell">
                                                <?php echo !empty($user_row['created_by']) ? '<span class="text-dark fw-semibold">' . htmlspecialchars($user_row['created_by']) . '</span>' : '<span class="text-muted">—</span>'; ?>
                                            </td>
                                            <td class="nowrap-cell text-muted">
                                                <?php echo !empty($user_row['created_at']) ? date('M j, Y g:i A', strtotime($user_row['created_at'])) : '<span class="text-muted">—</span>'; ?>
                                            </td>
                                            <td class="action-btns sticky-actions text-center nowrap-cell">
                                                <div class="d-inline-flex align-items-center gap-1">
                                                    <!-- Edit Button -->
                                                    <button type="button" class="btn btn-action-edit"
                                                            data-bs-toggle="modal"
                                                            data-bs-target="#editUserModal"
                                                            data-userid="<?php echo $user_row['id']; ?>"
                                                            data-source="<?php echo htmlspecialchars($user_row['source_table'] ?? 'users'); ?>"
                                                            data-employeename="<?php echo htmlspecialchars($emp_name); ?>"
                                                            data-username="<?php echo htmlspecialchars($user_row['username']); ?>"
                                                            data-email="<?php echo htmlspecialchars($user_row['email'] ?? ''); ?>"
                                                            data-phone="<?php echo htmlspecialchars($user_row['phone'] ?? ''); ?>"
                                                            data-dob="<?php echo htmlspecialchars($user_row['date_of_birth'] ?? ''); ?>"
                                                            data-joiningdate="<?php echo htmlspecialchars($user_row['joining_date'] ?? ''); ?>"
                                                            data-roleid="<?php echo $user_row['role_id']; ?>"
                                                            data-teamid="<?php echo (int)($user_row['team_id'] ?? 0); ?>"
                                                            data-reportingmanager="<?php echo htmlspecialchars($user_row['reporting_manager'] ?? ''); ?>">
                                                        <i class="fas fa-edit me-1"></i>Edit
                                                    </button>

                                                    <!-- Delete Button -->
                                                    <form method="POST" style="display: inline;"
                                                          onsubmit="return confirm('Are you sure you want to delete this user?');">
                                                        <input type="hidden" name="user_id" value="<?php echo $user_row['id']; ?>">
                                                        <input type="hidden" name="source_table" value="<?php echo htmlspecialchars($user_row['source_table'] ?? 'users'); ?>">
                                                        <button type="submit" name="delete_user" class="btn btn-action-delete">
                                                            <i class="fas fa-trash me-1"></i>Delete
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                    <tr id="noFilterMatchRow" style="display: none;">
                                        <td colspan="13" class="text-center py-4 text-muted">
                                            <i class="fas fa-search me-2"></i>No users match your search or role filter.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="13" class="text-center py-4 text-muted">No users found.</td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Create User Modal (2-column layout matching Add New Employee) -->
    <div class="modal fade" id="createUserModal" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <div class="modal-header text-white" style="background: var(--ash, #6c757d);">
                    <h5 class="modal-title fw-bold mb-0"><i class="fas fa-user-plus me-2"></i>Add New User</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST" id="createUserForm" autocomplete="off">
                    <div class="modal-body p-4">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="create_employee_name" class="form-label fw-semibold">Employee Name <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="create_employee_name" name="employee_name" placeholder="Enter employee name" required>
                            </div>
                            <div class="col-md-6">
                                <label for="create_username" class="form-label fw-semibold">Username <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="create_username" name="username" placeholder="Enter username" required>
                            </div>
                            <div class="col-md-6">
                                <label for="create_password" class="form-label fw-semibold">Password <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <input type="password" class="form-control" id="create_password" name="password" placeholder="Enter password" required>
                                    <button class="btn btn-outline-secondary toggle-pw" type="button" data-target="create_password" tabindex="-1"><i class="fas fa-eye"></i></button>
                                </div>
                            </div>
                            <div class="col-md-6">
                                <label for="create_confirm_password" class="form-label fw-semibold">Confirm Password <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <input type="password" class="form-control" id="create_confirm_password" name="confirm_password" placeholder="Confirm password" required>
                                    <button class="btn btn-outline-secondary toggle-pw" type="button" data-target="create_confirm_password" tabindex="-1"><i class="fas fa-eye"></i></button>
                                </div>
                                <div class="invalid-feedback" id="pwMismatchMsg">Passwords do not match.</div>
                            </div>
                            <div class="col-md-6">
                                <label for="create_email" class="form-label fw-semibold">Email <span class="text-danger">*</span></label>
                                <input type="email" class="form-control" id="create_email" name="email" placeholder="Enter email address" required>
                            </div>
                            <div class="col-md-6">
                                <label for="create_phone" class="form-label fw-semibold">Phone <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="create_phone" name="phone" placeholder="Enter phone number" required>
                            </div>
                            <div class="col-md-6">
                                <label for="create_dob" class="form-label fw-semibold">Date of Birth <span class="text-danger">*</span></label>
                                <input type="date" class="form-control" id="create_dob" name="date_of_birth" value="<?php echo $default_dob; ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label for="create_joining_date" class="form-label fw-semibold">Joining Date <span class="text-danger">*</span></label>
                                <input type="date" class="form-control" id="create_joining_date" name="joining_date" value="<?php echo $today; ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label for="create_role_id" class="form-label fw-semibold">User Role <span class="text-danger">*</span></label>
                                <select class="form-select" id="create_role_id" name="role_id" required>
                                    <option value="">Select Role</option>
                                    <?php if ($roles_result && $roles_result->num_rows > 0): ?>
                                        <?php while ($role = $roles_result->fetch_assoc()): ?>
                                            <option value="<?php echo $role['role_id']; ?>">
                                                <?php echo htmlspecialchars($role['role_name']); ?>
                                                <?php if (!empty($role['role_description'])): ?>
                                                    - <?php echo htmlspecialchars($role['role_description']); ?>
                                                <?php endif; ?>
                                            </option>
                                        <?php endwhile; ?>
                                    <?php else: ?>
                                        <option value="">No roles available</option>
                                    <?php endif; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label for="create_reporting_manager" class="form-label fw-semibold">Reporting Manager <span class="text-danger">*</span></label>
                                <select class="form-select" id="create_reporting_manager" name="reporting_manager" required>
                                    <option value="" data-teamid="">Select Reporting Manager</option>
                                    <?php foreach ($team_leaders_list as $tl): ?>
                                        <option value="<?php echo htmlspecialchars($tl['employee_name']); ?>" data-teamid="<?php echo (int)($tl['team_id'] ?? 0); ?>">
                                            <?php echo htmlspecialchars($tl['employee_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label for="create_team_id" class="form-label fw-semibold">Team</label>
                                <select class="form-select" id="create_team_id" name="team_id">
                                    <option value="0">Auto / Select Team</option>
                                    <?php foreach ($teams_list as $tm): ?>
                                        <option value="<?php echo (int)$tm['team_id']; ?>"><?php echo htmlspecialchars($tm['team_name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer bg-light px-4">
                        <button type="submit" name="create_user" class="btn btn-primary px-4"><i class="fas fa-save me-1"></i> Save User</button>
                        <button type="reset" class="btn btn-outline-secondary px-3"><i class="fas fa-undo me-1"></i> Reset</button>
                        <button type="button" class="btn btn-light border px-3" data-bs-dismiss="modal">Cancel</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit User Modal -->
    <div class="modal fade" id="editUserModal" tabindex="-1">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header text-white" style="background: var(--ash, #6c757d);">
                    <h5 class="modal-title fw-bold mb-0"><i class="fas fa-user-edit me-2"></i>Edit User</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body p-4">
                        <input type="hidden" name="user_id" id="edit_user_id">
                        <input type="hidden" name="source_table" id="edit_source_table" value="users">
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="edit_employee_name" class="form-label fw-semibold">Employee Name</label>
                                <input type="text" class="form-control" id="edit_employee_name" name="employee_name">
                            </div>
                            <div class="col-md-6">
                                <label for="edit_username" class="form-label fw-semibold">Username <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="edit_username" name="username" required>
                            </div>
                            <div class="col-md-6">
                                <label for="edit_email" class="form-label fw-semibold">Email</label>
                                <input type="email" class="form-control" id="edit_email" name="email">
                            </div>
                            <div class="col-md-6">
                                <label for="edit_phone" class="form-label fw-semibold">Phone</label>
                                <input type="text" class="form-control" id="edit_phone" name="phone">
                            </div>
                            <div class="col-md-6">
                                <label for="edit_dob" class="form-label fw-semibold">Date of Birth</label>
                                <input type="date" class="form-control" id="edit_dob" name="date_of_birth">
                            </div>
                            <div class="col-md-6">
                                <label for="edit_joining_date" class="form-label fw-semibold">Joining Date</label>
                                <input type="date" class="form-control" id="edit_joining_date" name="joining_date">
                            </div>
                            <div class="col-md-6">
                                <label for="edit_role_id" class="form-label fw-semibold">User Role <span class="text-danger">*</span></label>
                                <select class="form-select" id="edit_role_id" name="role_id" required>
                                    <option value="">Select Role</option>
                                    <?php 
                                    // Re-fetch roles for the modal
                                    $roles_modal = $mysqli->query("SELECT role_id, role_name FROM user_role_master WHERE status = 'active' ORDER BY role_name");
                                    if ($roles_modal && $roles_modal->num_rows > 0): 
                                    ?>
                                        <?php while ($role = $roles_modal->fetch_assoc()): ?>
                                            <option value="<?php echo $role['role_id']; ?>">
                                                <?php echo htmlspecialchars($role['role_name']); ?>
                                            </option>
                                        <?php endwhile; ?>
                                    <?php else: ?>
                                        <option value="">No roles available</option>
                                    <?php endif; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label for="edit_reporting_manager" class="form-label fw-semibold">Reporting Manager</label>
                                <select class="form-select" id="edit_reporting_manager" name="reporting_manager">
                                    <option value="" data-teamid="">Select Reporting Manager</option>
                                    <?php foreach ($team_leaders_list as $tl): ?>
                                        <option value="<?php echo htmlspecialchars($tl['employee_name']); ?>" data-teamid="<?php echo (int)($tl['team_id'] ?? 0); ?>">
                                            <?php echo htmlspecialchars($tl['employee_name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label for="edit_team_id" class="form-label fw-semibold">Team</label>
                                <select class="form-select" id="edit_team_id" name="team_id">
                                    <option value="0">Auto / Select Team</option>
                                    <?php foreach ($teams_list as $tm): ?>
                                        <option value="<?php echo (int)$tm['team_id']; ?>"><?php echo htmlspecialchars($tm['team_name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label for="edit_password" class="form-label fw-semibold">New Password (leave blank to keep current)</label>
                                <input type="password" class="form-control" id="edit_password" name="password">
                                <div class="form-text">Leave empty if you don't want to change the password.</div>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer bg-light px-4">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" name="update_user" class="btn btn-primary">Update User</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <?php tapasi_render_import_modal('importUsersModal', 'Import Users', 'users.php?sample_excel=1', ['Employee Name', 'Username', 'Role Name', 'Password', 'Email', 'Phone', 'DOB', 'Joining Date', 'Reporting Manager', 'Team Name']); ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Toggle password visibility inside Create User modal
            document.querySelectorAll('.toggle-pw').forEach(function(btn) {
                btn.addEventListener('click', function() {
                    var input = document.getElementById(this.getAttribute('data-target'));
                    if (!input) return;
                    var isPw = input.type === 'password';
                    input.type = isPw ? 'text' : 'password';
                    var icon = this.querySelector('i');
                    if (icon) {
                        icon.classList.toggle('fa-eye', !isPw);
                        icon.classList.toggle('fa-eye-slash', isPw);
                    }
                });
            });

            // Validate password match before submitting Create User form
            var createForm = document.getElementById('createUserForm');
            if (createForm) {
                createForm.addEventListener('submit', function(e) {
                    var pw = document.getElementById('create_password');
                    var cpw = document.getElementById('create_confirm_password');
                    if (pw && cpw && pw.value !== cpw.value) {
                        e.preventDefault();
                        cpw.classList.add('is-invalid');
                    } else if (cpw) {
                        cpw.classList.remove('is-invalid');
                    }
                });
            }

            // Populate edit modal with user data
            var editUserModal = document.getElementById('editUserModal');
            editUserModal.addEventListener('show.bs.modal', function (event) {
                var button = event.relatedTarget;
                document.getElementById('edit_user_id').value = button.getAttribute('data-userid') || '';
                document.getElementById('edit_source_table').value = button.getAttribute('data-source') || 'users';
                document.getElementById('edit_employee_name').value = button.getAttribute('data-employeename') || '';
                document.getElementById('edit_username').value = button.getAttribute('data-username') || '';
                document.getElementById('edit_email').value = button.getAttribute('data-email') || '';
                document.getElementById('edit_phone').value = button.getAttribute('data-phone') || '';
                document.getElementById('edit_dob').value = button.getAttribute('data-dob') || '';
                document.getElementById('edit_joining_date').value = button.getAttribute('data-joiningdate') || '';
                document.getElementById('edit_role_id').value = button.getAttribute('data-roleid') || '';
                document.getElementById('edit_team_id').value = button.getAttribute('data-teamid') || '0';
                document.getElementById('edit_reporting_manager').value = button.getAttribute('data-reportingmanager') || '';
            });

            // Auto-select corresponding Team when Reporting Manager changes
            var createRm = document.getElementById('create_reporting_manager');
            var createTeam = document.getElementById('create_team_id');
            if (createRm && createTeam) {
                createRm.addEventListener('change', function() {
                    var opt = this.options[this.selectedIndex];
                    var tid = opt ? opt.getAttribute('data-teamid') : '';
                    if (tid && tid !== '0') {
                        createTeam.value = tid;
                    }
                });
            }
            var editRm = document.getElementById('edit_reporting_manager');
            var editTeam = document.getElementById('edit_team_id');
            if (editRm && editTeam) {
                editRm.addEventListener('change', function() {
                    var opt = this.options[this.selectedIndex];
                    var tid = opt ? opt.getAttribute('data-teamid') : '';
                    if (tid && tid !== '0') {
                        editTeam.value = tid;
                    }
                });
            }

            // Live Search & Role Filter for Users Table
            var searchInput = document.getElementById('userSearchInput');
            var roleSelect = document.getElementById('roleFilterSelect');
            var applyBtn = document.getElementById('applyUserFiltersBtn');
            var resetBtn = document.getElementById('resetUserFiltersBtn');
            var badge = document.getElementById('visibleUsersBadge');
            var rows = document.querySelectorAll('#usersTable tbody tr.user-data-row');
            var noMatchRow = document.getElementById('noFilterMatchRow');
            var totalRows = rows.length;

            function applyUserFilters() {
                var q = searchInput ? searchInput.value.trim().toLowerCase() : '';
                var role = roleSelect ? roleSelect.value.trim().toLowerCase() : '';
                var visible = 0;

                rows.forEach(function(row) {
                    var text = row.getAttribute('data-search') || '';
                    var rowRole = row.getAttribute('data-role') || '';
                    var matchQ = !q || text.indexOf(q) !== -1;
                    var matchRole = !role || rowRole === role;
                    var show = matchQ && matchRole;
                    row.style.display = show ? '' : 'none';
                    if (show) visible++;
                });

                if (badge) {
                    badge.textContent = 'Showing ' + visible + ' of ' + totalRows;
                }
                if (noMatchRow) {
                    noMatchRow.style.display = (totalRows > 0 && visible === 0) ? '' : 'none';
                }
            }

            if (searchInput) {
                searchInput.addEventListener('keydown', function(e) {
                    if (e.key === 'Enter') {
                        e.preventDefault();
                        applyUserFilters();
                    }
                });
            }
            if (applyBtn) applyBtn.addEventListener('click', applyUserFilters);
            if (resetBtn) {
                resetBtn.addEventListener('click', function() {
                    if (searchInput) searchInput.value = '';
                    if (roleSelect) roleSelect.value = '';
                    applyUserFilters();
                });
            }
        });
    </script>
    <?php tapasi_render_drag_drop_table('#usersTable', 'users.php'); ?>
</body>
</html>