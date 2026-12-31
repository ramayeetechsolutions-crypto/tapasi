<?php
/**
 * WK_AP role of a login: 'tl', 'subtl', 'exec', or '' when not in team WK_AP.
 * Looked up by username because logins from the `users` table put users.id in the session.
 */
if (!function_exists('wk_ap_member_role')) {
    function wk_ap_member_role($mysqli, $username) {
        $username = trim((string)$username);
        if (!$mysqli || $username === '') return '';
        $stmt = $mysqli->prepare("SELECT em.user_role_id FROM employee_master em JOIN team_master tm ON em.team_id = tm.team_id
            WHERE em.employee_username = ? AND em.status = 'Active' AND tm.team_name = 'WK_AP' LIMIT 1");
        $stmt->bind_param('s', $username);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_row();
        $stmt->close();
        if (!$row) return '';
        return (int)$row[0] === 3 ? 'tl' : ((int)$row[0] === 11 ? 'subtl' : 'exec');
    }
}
