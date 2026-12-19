<?php
/**
 * Centralized Excel Import / Export Activity Logger
 * Records who imported or exported Excel/CSV across Super Admin and Team portals.
 */
if (!function_exists('tapasi_ensure_excel_logs_table')) {
    function tapasi_ensure_excel_logs_table($mysqli): void
    {
        if (!($mysqli instanceof mysqli)) {
            return;
        }
        @$mysqli->query("CREATE TABLE IF NOT EXISTS `excel_activity_logs` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `employee_id` INT NOT NULL DEFAULT 0,
            `employee_username` VARCHAR(100) NOT NULL DEFAULT '',
            `employee_name` VARCHAR(150) NOT NULL DEFAULT '',
            `role_name` VARCHAR(80) NOT NULL DEFAULT '',
            `team_name` VARCHAR(100) NOT NULL DEFAULT '',
            `action_type` VARCHAR(20) NOT NULL DEFAULT 'Export',
            `page_name` VARCHAR(150) NOT NULL DEFAULT '',
            `file_name` VARCHAR(255) NOT NULL DEFAULT '',
            `records_count` INT NOT NULL DEFAULT 0,
            `ip_address` VARCHAR(60) NOT NULL DEFAULT '',
            `created_at` DATETIME NOT NULL,
            INDEX `idx_created` (`created_at`),
            INDEX `idx_team` (`team_name`),
            INDEX `idx_action` (`action_type`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    }
}

if (!function_exists('tapasi_log_excel_activity')) {
    function tapasi_log_excel_activity($mysqli, string $actionType, string $pageName = '', string $fileName = '', int $recordsCount = 0): void
    {
        if (!($mysqli instanceof mysqli)) {
            return;
        }
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        date_default_timezone_set('Asia/Kolkata');
        tapasi_ensure_excel_logs_table($mysqli);

        $empId = (int)($_SESSION['uid'] ?? $_SESSION['employee_id'] ?? 0);
        $empUser = trim((string)($_SESSION['username'] ?? $_SESSION['employee_username'] ?? ''));
        $empName = trim((string)($_SESSION['ename'] ?? $_SESSION['employee_name'] ?? $_SESSION['supername'] ?? $_SESSION['adminname'] ?? ''));
        $roleName = trim((string)($_SESSION['role_name'] ?? ($_SESSION['supername'] ?? '')));
        $teamName = '';

        // Do not log Super Admin's own actions in team Excel notifications
        if (strcasecmp($roleName, 'Super Admin') === 0 || !empty($_SESSION['supername'])) {
            return;
        }

        // Resolve accurate employee_id, employee_name, and team_name from employee_master
        if ($empUser !== '') {
            $st = @$mysqli->prepare("
                SELECT em.employee_id, em.employee_name, tm.team_name, r.role_name AS db_role
                FROM employee_master em
                LEFT JOIN team_master tm ON em.team_id = tm.team_id
                LEFT JOIN user_role_master r ON em.user_role_id = r.role_id
                WHERE em.employee_username = ?
                LIMIT 1
            ");
            if ($st) {
                $st->bind_param('s', $empUser);
                $st->execute();
                $row = $st->get_result()->fetch_assoc();
                $st->close();
                if ($row) {
                    $empId = (int)$row['employee_id'];
                    if (!empty($row['employee_name'])) $empName = trim((string)$row['employee_name']);
                    if (!empty($row['team_name'])) $teamName = trim((string)$row['team_name']);
                    if ($roleName === '' && !empty($row['db_role'])) $roleName = trim((string)$row['db_role']);
                }
            }
        }

        if ($empName === '') {
            $empName = $empUser !== '' ? $empUser : 'System User';
        }
        if ($teamName === '') {
            $teamName = $roleName !== '' ? $roleName : 'General';
        }
        if ($pageName === '') {
            $pageName = basename((string)($_SERVER['PHP_SELF'] ?? 'unknown.php'));
        }

        $actionClean = (stripos($actionType, 'import') !== false) ? 'Import' : 'Export';
        $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '');
        $nowIst = date('Y-m-d H:i:s');

        $ins = @$mysqli->prepare("INSERT INTO excel_activity_logs (employee_id, employee_username, employee_name, role_name, team_name, action_type, page_name, file_name, records_count, ip_address, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        if ($ins) {
            $ins->bind_param('isssssssiss', $empId, $empUser, $empName, $roleName, $teamName, $actionClean, $pageName, $fileName, $recordsCount, $ip, $nowIst);
            @$ins->execute();
            $ins->close();
        }
    }
}
