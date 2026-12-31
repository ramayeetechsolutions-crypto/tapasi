<?php
/**
 * Shared WK-TS role and access detection helper.
 * Detects WK-TS access for:
 *  1) Direct TL login TPS021
 *  2) Any login whose team_master.team_name matches WK + TS (e.g., WK_TS)
 *  3) Any Sub-TL or Executive whose reporting_manager (up to 2 levels) is TPS021 or a WK-TS lead
 */
if (!function_exists('tapasi_is_wk_ts_member')) {
    function tapasi_is_wk_ts_member($mysqli, $employee_id, $username = '')
    {
        $uname = strtoupper(trim((string)$username));
        if ($uname === 'TPS021') {
            return true;
        }
        if (!$mysqli || !($mysqli instanceof mysqli)) {
            return false;
        }
        $empId = (int)$employee_id;
        if ($empId <= 0 && $uname === '') {
            return false;
        }

        $sql = "
            SELECT
                em.employee_username,
                em.reporting_manager,
                COALESCE(tm.team_name, '') AS team_name,
                CASE WHEN EXISTS (
                    SELECT 1
                    FROM employee_master rm1
                    LEFT JOIN team_master tm1 ON rm1.team_id = tm1.team_id
                    LEFT JOIN employee_master rm2
                        ON (
                            CAST(REPLACE(LOWER(TRIM(rm2.employee_name)), ' ', '') AS CHAR) COLLATE utf8mb4_unicode_ci = CAST(REPLACE(LOWER(TRIM(rm1.reporting_manager)), ' ', '') AS CHAR) COLLATE utf8mb4_unicode_ci
                            OR CAST(UPPER(TRIM(rm2.employee_username)) AS CHAR) COLLATE utf8mb4_unicode_ci = CAST(UPPER(TRIM(rm1.reporting_manager)) AS CHAR) COLLATE utf8mb4_unicode_ci
                        )
                    LEFT JOIN team_master tm2 ON rm2.team_id = tm2.team_id
                    WHERE (
                        CAST(REPLACE(LOWER(TRIM(rm1.employee_name)), ' ', '') AS CHAR) COLLATE utf8mb4_unicode_ci = CAST(REPLACE(LOWER(TRIM(em.reporting_manager)), ' ', '') AS CHAR) COLLATE utf8mb4_unicode_ci
                        OR CAST(UPPER(TRIM(rm1.employee_username)) AS CHAR) COLLATE utf8mb4_unicode_ci = CAST(UPPER(TRIM(em.reporting_manager)) AS CHAR) COLLATE utf8mb4_unicode_ci
                    )
                    AND (
                        UPPER(TRIM(rm1.employee_username)) = 'TPS021'
                        OR (LOWER(COALESCE(tm1.team_name, '')) LIKE '%wk%' AND LOWER(COALESCE(tm1.team_name, '')) LIKE '%ts%')
                        OR UPPER(TRIM(COALESCE(rm2.employee_username, ''))) = 'TPS021'
                        OR (LOWER(COALESCE(tm2.team_name, '')) LIKE '%wk%' AND LOWER(COALESCE(tm2.team_name, '')) LIKE '%ts%')
                    )
                ) THEN 1 ELSE 0 END AS is_rm_wk_ts
            FROM employee_master em
            LEFT JOIN team_master tm ON em.team_id = tm.team_id
            WHERE " . ($empId > 0 ? "em.employee_id = ?" : "UPPER(TRIM(em.employee_username)) = ?") . "
            LIMIT 1
        ";

        $stmt = @$mysqli->prepare($sql);
        if (!$stmt) {
            return false;
        }
        if ($empId > 0) {
            $stmt->bind_param("i", $empId);
        } else {
            $stmt->bind_param("s", $uname);
        }
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res ? $res->fetch_assoc() : null;
        $stmt->close();

        if (!$row) {
            return false;
        }
        if (strtoupper(trim((string)($row['employee_username'] ?? ''))) === 'TPS021') {
            return true;
        }
        $tname = strtolower((string)($row['team_name'] ?? ''));
        if (strpos($tname, 'wk') !== false && strpos($tname, 'ts') !== false) {
            return true;
        }
        return !empty($row['is_rm_wk_ts']);
    }
}
