<?php
// Unified UQ Process Navigation Component
// Shared across Team_Lead, SubTL, and Executive
if (!isset($subtl_prefix)) {
    $current_dir_name = basename(dirname($_SERVER['PHP_SELF']));
    $subtl_prefix = ($current_dir_name === 'SubTL') ? '' : '../SubTL/';
}
$currentPage = basename($_SERVER['PHP_SELF']);
$currentProcessParam = strtoupper(trim((string)($_GET['process'] ?? '')));

// Unread process notification counts for current user (Header Signal)
$pn_unread = ['CE' => 0, 'LE' => 0, 'TS' => 0, 'QC' => 0, 'AP' => 0, 'WK' => 0];
$pn_user = trim((string)($_SESSION['username'] ?? ''));
if (isset($mysqli) && $mysqli instanceof mysqli && $pn_user !== '') {
    $tbl_chk = @$mysqli->query("SHOW TABLES LIKE 'process_notifications'");
    $rd_chk  = @$mysqli->query("SHOW TABLES LIKE 'process_notification_reads'");
    if ($tbl_chk && $tbl_chk->num_rows > 0 && $rd_chk && $rd_chk->num_rows > 0) {
        $pn_stmt = $mysqli->prepare("
            SELECT pn.process_type, COUNT(*) AS cnt
            FROM process_notifications pn
            LEFT JOIN process_notification_reads pnr
                ON pnr.notification_id = pn.id AND pnr.employee_username = ?
            WHERE pnr.id IS NULL
            GROUP BY pn.process_type
        ");
        if ($pn_stmt) {
            $pn_stmt->bind_param("s", $pn_user);
            $pn_stmt->execute();
            $pn_res = $pn_stmt->get_result();
            while ($pn_r = $pn_res->fetch_assoc()) {
                $pt = strtoupper(trim((string)$pn_r['process_type']));
                if (isset($pn_unread[$pt])) {
                    $pn_unread[$pt] = (int)$pn_r['cnt'];
                }
            }
            $pn_stmt->close();
        }
    }
}

if (!function_exists('renderPnBadge')) {
    function renderPnBadge($cnt) {
        if ((int)$cnt <= 0) return '';
        return ' <span class="pn-nav-signal" title="New Notification / Update">' . (int)$cnt . '</span>';
    }
}

$cePages = ['mail_subject_master.php', 'jobs.php', 'ce_assign_tm.php', 'jobmgmt_ce.php', 'ce_non_production.php', 'ce_meeting.php'];
$lePages = ['alljobs.php', 'le_assign_tm.php', 'jobmgmt_le.php', 'le_meeting.php'];
$tsPages = ['ts_mail_subject_master.php', 'ts_jobs.php', 'pag_assign_tm.php', 'jobmgmt_pag.php', 'ts_meeting.php'];
$qcPages = ['qc_assign_tm.php', 'qc_crx_assign_tm.php', 'jobmgmt_qc.php', 'qc_meeting.php'];
$apPages = ['ap_mail_subject_master.php', 'ap_jobs.php', 'ap_assign.php', 'jobmgmt_ap.php', 'ap_meeting.php'];
$wkPages = ['wk_ce_assign.php', 'wk_ts_assign.php', 'wk_cs_assign.php', 'wk_le_assign.php', 'wk_report.php'];
?>
<style>
.pn-nav-signal {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    min-width: 18px;
    height: 18px;
    padding: 0 5px;
    margin-left: 5px;
    font-size: 10px;
    font-weight: 700;
    line-height: 1;
    color: #fff;
    background-color: #ef4444;
    border-radius: 999px;
    box-shadow: 0 0 0 2px rgba(239, 68, 68, 0.35);
    animation: pnPulse 1.5s infinite;
}
@keyframes pnPulse {
    0%, 100% { transform: scale(1); opacity: 1; }
    50% { transform: scale(1.12); opacity: 0.78; }
}
</style>

<!-- CE Section -->
<li>
    <a href="#" class="<?= (in_array($currentPage, $cePages) || ($currentPage === 'process_notifications.php' && $currentProcessParam === 'CE')) ? 'active' : '' ?>"><i class="fas fa-chart-bar"></i> CE<?= renderPnBadge($pn_unread['CE']) ?></a>
    <ul class="nav-dropdown">
        <li>
            <a href="<?= $subtl_prefix ?>mail_subject_master.php" class="<?= $currentPage === 'mail_subject_master.php' ? 'active' : '' ?>">
                <i class="fas fa-envelope"></i> Job Entry
            </a>
        </li>
        <li>
            <a href="<?= $subtl_prefix ?>jobs.php" class="<?= $currentPage === 'jobs.php' ? 'active' : '' ?>">
                <i class="fas fa-tasks"></i> Manage Jobs
            </a>
        </li>
        <li>
            <a href="<?= $subtl_prefix ?>ce_assign_tm.php" class="<?= $currentPage === 'ce_assign_tm.php' ? 'active' : '' ?>">
                <i class="fas fa-user-plus"></i> CE Assign
            </a>
        </li>
        <li>
            <a href="<?= $subtl_prefix ?>jobmgmt_ce.php" class="<?= $currentPage === 'jobmgmt_ce.php' ? 'active' : '' ?>">
                <i class="fas fa-file-alt"></i> CE Report
            </a>
        </li>
        <!-- <li>
            <a href="<?= $subtl_prefix ?>ce_meeting.php" class="<?= $currentPage === 'ce_meeting.php' ? 'active' : '' ?>">
                <i class="fas fa-handshake"></i> CE Meeting
            </a>
        </li> -->
        <li>
            <a href="<?= $subtl_prefix ?>process_notifications.php?process=CE" class="<?= ($currentPage === 'process_notifications.php' && $currentProcessParam === 'CE') ? 'active' : '' ?>">
                <i class="fas fa-bell"></i> CE Notification<?= renderPnBadge($pn_unread['CE']) ?>
            </a>
        </li>
    </ul>
</li>

<!-- LE Section -->
<li>
    <a href="#" class="<?= (in_array($currentPage, $lePages) || ($currentPage === 'process_notifications.php' && $currentProcessParam === 'LE')) ? 'active' : '' ?>"><i class="fas fa-chart-line"></i> LE<?= renderPnBadge($pn_unread['LE']) ?></a>
    <ul class="nav-dropdown">
        <li>
            <a href="<?= $subtl_prefix ?>alljobs.php?job=CE" class="<?= ($currentPage === 'alljobs.php') ? 'active' : '' ?>">
                <i class="fas fa-upload"></i> LE Assign-CE
            </a>
        </li>
        <li>
            <a href="<?= $subtl_prefix ?>le_assign_tm.php" class="<?= $currentPage === 'le_assign_tm.php' ? 'active' : '' ?>">
                <i class="fas fa-user-plus"></i> LE Assign-TS
            </a>
        </li>
        <li>
            <a href="<?= $subtl_prefix ?>jobmgmt_le.php" class="<?= $currentPage === 'jobmgmt_le.php' ? 'active' : '' ?>">
                <i class="fas fa-file-alt"></i> LE Report
            </a>
        </li>
        <!-- <li>
            <a href="<?= $subtl_prefix ?>le_meeting.php" class="<?= $currentPage === 'le_meeting.php' ? 'active' : '' ?>">
                <i class="fas fa-handshake"></i> LE Meeting
            </a>
        </li> -->
        <li>
            <a href="<?= $subtl_prefix ?>process_notifications.php?process=LE" class="<?= ($currentPage === 'process_notifications.php' && $currentProcessParam === 'LE') ? 'active' : '' ?>">
                <i class="fas fa-bell"></i> LE Notification<?= renderPnBadge($pn_unread['LE']) ?>
            </a>
        </li>
    </ul>
</li>

<!-- TS Section -->
<li>
    <a href="#" class="<?= (in_array($currentPage, $tsPages) || ($currentPage === 'process_notifications.php' && $currentProcessParam === 'TS')) ? 'active' : '' ?>"><i class="fas fa-chart-pie"></i> TS<?= renderPnBadge($pn_unread['TS']) ?></a>
    <ul class="nav-dropdown">
        <li>
            <a href="<?= $subtl_prefix ?>ts_mail_subject_master.php" class="<?= $currentPage === 'ts_mail_subject_master.php' ? 'active' : '' ?>">
                <i class="fas fa-envelope"></i> Job Entry
            </a>
        </li>
        <li>
            <a href="<?= $subtl_prefix ?>ts_jobs.php" class="<?= $currentPage === 'ts_jobs.php' ? 'active' : '' ?>">
                <i class="fas fa-tasks"></i> Manage Jobs
            </a>
        </li>
        <li>
            <a href="<?= $subtl_prefix ?>pag_assign_tm.php" class="<?= $currentPage === 'pag_assign_tm.php' ? 'active' : '' ?>">
                <i class="fas fa-user-plus"></i> TS Assign
            </a>
        </li>
        <li>
            <a href="<?= $subtl_prefix ?>jobmgmt_pag.php" class="<?= $currentPage === 'jobmgmt_pag.php' ? 'active' : '' ?>">
                <i class="fas fa-file-alt"></i> TS Report
            </a>
        </li>
        <!-- <li>
            <a href="<?= $subtl_prefix ?>ts_meeting.php" class="<?= $currentPage === 'ts_meeting.php' ? 'active' : '' ?>">
                <i class="fas fa-handshake"></i> TS Meeting
            </a>
        </li> -->
        <li>
            <a href="<?= $subtl_prefix ?>process_notifications.php?process=TS" class="<?= ($currentPage === 'process_notifications.php' && $currentProcessParam === 'TS') ? 'active' : '' ?>">
                <i class="fas fa-bell"></i> TS Notification<?= renderPnBadge($pn_unread['TS']) ?>
            </a>
        </li>
    </ul>
</li>

<!-- QC Section -->
<li>
    <a href="#" class="<?= (in_array($currentPage, $qcPages) || ($currentPage === 'process_notifications.php' && $currentProcessParam === 'QC')) ? 'active' : '' ?>"><i class="fas fa-check-double"></i> QC<?= renderPnBadge($pn_unread['QC']) ?></a>
    <ul class="nav-dropdown">
        <li>
            <a href="<?= $subtl_prefix ?>qc_assign_tm.php" class="<?= $currentPage === 'qc_assign_tm.php' ? 'active' : '' ?>">
                <i class="fas fa-user-plus"></i> QC Assign
            </a>
        </li>
        <li>
            <a href="<?= $subtl_prefix ?>qc_crx_assign_tm.php" class="<?= $currentPage === 'qc_crx_assign_tm.php' ? 'active' : '' ?>">
                <i class="fas fa-user-check"></i> QC_CRX Assign
            </a>
        </li>
        <li>
            <a href="<?= $subtl_prefix ?>jobmgmt_qc.php" class="<?= $currentPage === 'jobmgmt_qc.php' ? 'active' : '' ?>">
                <i class="fas fa-file-alt"></i> QC Report
            </a>
        </li>
        <!-- <li>
            <a href="<?= $subtl_prefix ?>qc_meeting.php" class="<?= $currentPage === 'qc_meeting.php' ? 'active' : '' ?>">
                <i class="fas fa-handshake"></i> QC Meeting
            </a>
        </li> -->
        <li>
            <a href="<?= $subtl_prefix ?>process_notifications.php?process=QC" class="<?= ($currentPage === 'process_notifications.php' && $currentProcessParam === 'QC') ? 'active' : '' ?>">
                <i class="fas fa-bell"></i> QC Notification<?= renderPnBadge($pn_unread['QC']) ?>
            </a>
        </li>
    </ul>
</li>

<!-- AP Section -->
<li>
    <a href="#" class="<?= (in_array($currentPage, $apPages) || ($currentPage === 'process_notifications.php' && $currentProcessParam === 'AP')) ? 'active' : '' ?>"><i class="fas fa-layer-group"></i> AP<?= renderPnBadge($pn_unread['AP']) ?></a>
    <ul class="nav-dropdown">
        <li>
            <a href="<?= $subtl_prefix ?>ap_mail_subject_master.php" class="<?= $currentPage === 'ap_mail_subject_master.php' ? 'active' : '' ?>">
                <i class="fas fa-envelope"></i> Job Entry
            </a>
        </li>
        <li>
            <a href="ap_jobs.php" class="<?= $currentPage === 'ap_jobs.php' ? 'active' : '' ?>">
                <i class="fas fa-tasks"></i> Manage Jobs
            </a>
        </li>
        <li>
            <a href="<?= $subtl_prefix ?>ap_assign.php" class="<?= $currentPage === 'ap_assign.php' ? 'active' : '' ?>">
                <i class="fas fa-user-plus"></i> AP Assign
            </a>
        </li>
        <li>
            <a class="nav-link <?= $currentPage === 'jobmgmt_ap.php' ? 'active' : '' ?>" href="jobmgmt_ap.php">
                <i class="fa fa-bar-chart"></i> AP Report
            </a>
        </li>
        <!-- <li>
            <a href="<?= $subtl_prefix ?>ap_meeting.php" class="<?= $currentPage === 'ap_meeting.php' ? 'active' : '' ?>">
                <i class="fas fa-handshake"></i> AP Meeting
            </a>
        </li> -->
        <li>
            <a href="<?= $subtl_prefix ?>process_notifications.php?process=AP" class="<?= ($currentPage === 'process_notifications.php' && $currentProcessParam === 'AP') ? 'active' : '' ?>">
                <i class="fas fa-bell"></i> AP Notification<?= renderPnBadge($pn_unread['AP']) ?>
            </a>
        </li>
    </ul>
</li>

<!-- WK Section -->
<li>
    <a href="#" class="<?= (in_array($currentPage, $wkPages) || ($currentPage === 'process_notifications.php' && $currentProcessParam === 'WK')) ? 'active' : '' ?>"><i class="fas fa-book"></i> WK<?= renderPnBadge($pn_unread['WK']) ?></a>
    <ul class="nav-dropdown">
        <li>
            <a href="<?= $subtl_prefix ?>wk_ce_assign.php" class="<?= $currentPage === 'wk_ce_assign.php' ? 'active' : '' ?>">
                <i class="fas fa-user-plus"></i> WK CE Assign
            </a>
        </li>
        <li>
            <a href="<?= $subtl_prefix ?>wk_ts_assign.php" class="<?= $currentPage === 'wk_ts_assign.php' ? 'active' : '' ?>">
                <i class="fas fa-user-plus"></i> WK TS Assign
            </a>
        </li>
        <li>
            <a href="<?= $subtl_prefix ?>wk_cs_assign.php" class="<?= $currentPage === 'wk_cs_assign.php' ? 'active' : '' ?>">
                <i class="fas fa-user-plus"></i> WK CS Assign
            </a>
        </li>
        <li>
            <a href="<?= $subtl_prefix ?>wk_le_assign.php" class="<?= $currentPage === 'wk_le_assign.php' ? 'active' : '' ?>">
                <i class="fas fa-user-plus"></i> WK LE Assign
            </a>
        </li>
        <li>
            <a href="<?= $subtl_prefix ?>wk_report.php" class="<?= $currentPage === 'wk_report.php' ? 'active' : '' ?>">
                <i class="fas fa-file-alt"></i> WK Report
            </a>
        </li>
        <li>
            <a href="<?= $subtl_prefix ?>process_notifications.php?process=WK" class="<?= ($currentPage === 'process_notifications.php' && $currentProcessParam === 'WK') ? 'active' : '' ?>">
                <i class="fas fa-bell"></i> WK Notification<?= renderPnBadge($pn_unread['WK']) ?>
            </a>
        </li>
    </ul>
</li>
