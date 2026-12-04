<?php
// Unified UQ Process Navigation Component
// Shared across Team_Lead, SubTL, and Executive
if (!isset($subtl_prefix)) {
    $current_dir_name = basename(dirname($_SERVER['PHP_SELF']));
    $subtl_prefix = ($current_dir_name === 'SubTL') ? '' : '../SubTL/';
}
$currentPage = basename($_SERVER['PHP_SELF']);

$cePages = ['mail_subject_master.php', 'jobs.php', 'ce_assign_tm.php', 'jobmgmt_ce.php', 'ce_meeting.php'];
$lePages = ['alljobs.php', 'le_assign_tm.php', 'jobmgmt_le.php', 'le_meeting.php'];
$tsPages = ['ts_mail_subject_master.php', 'ts_jobs.php', 'pag_assign_tm.php', 'jobmgmt_pag.php', 'ts_meeting.php'];
$qcPages = ['qc_assign_tm.php', 'qc_crx_assign_tm.php', 'jobmgmt_qc.php', 'qc_meeting.php'];
$apPages = ['ap_mail_subject_master.php', 'ap_jobs.php', 'ap_assign.php', 'jobmgmt_ap.php', 'ap_meeting.php'];
$wkPages = ['wk_ts_assign.php', 'wk_cs_assign.php', 'wk_le_assign.php', 'wk_report.php'];
?>

<!-- CE Section -->
<li>
    <a href="#" class="<?= in_array($currentPage, $cePages) ? 'active' : '' ?>"><i class="fas fa-chart-bar"></i> CE</a>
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
        <li>
            <a href="<?= $subtl_prefix ?>ce_meeting.php" class="<?= $currentPage === 'ce_meeting.php' ? 'active' : '' ?>">
                <i class="fas fa-handshake"></i> CE Meeting
            </a>
        </li>
    </ul>
</li>

<!-- LE Section -->
<li>
    <a href="#" class="<?= in_array($currentPage, $lePages) ? 'active' : '' ?>"><i class="fas fa-chart-line"></i> LE</a>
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
        <li>
            <a href="<?= $subtl_prefix ?>le_meeting.php" class="<?= $currentPage === 'le_meeting.php' ? 'active' : '' ?>">
                <i class="fas fa-handshake"></i> LE Meeting
            </a>
        </li>
    </ul>
</li>

<!-- TS Section -->
<li>
    <a href="#" class="<?= in_array($currentPage, $tsPages) ? 'active' : '' ?>"><i class="fas fa-chart-pie"></i> TS</a>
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
        <li>
            <a href="<?= $subtl_prefix ?>ts_meeting.php" class="<?= $currentPage === 'ts_meeting.php' ? 'active' : '' ?>">
                <i class="fas fa-handshake"></i> TS Meeting
            </a>
        </li>
    </ul>
</li>

<!-- QC Section -->
<li>
    <a href="#" class="<?= in_array($currentPage, $qcPages) ? 'active' : '' ?>"><i class="fas fa-check-double"></i> QC</a>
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
        <li>
            <a href="<?= $subtl_prefix ?>qc_meeting.php" class="<?= $currentPage === 'qc_meeting.php' ? 'active' : '' ?>">
                <i class="fas fa-handshake"></i> QC Meeting
            </a>
        </li>
    </ul>
</li>

<!-- AP Section -->
<li>
    <a href="#" class="<?= in_array($currentPage, $apPages) ? 'active' : '' ?>"><i class="fas fa-layer-group"></i> AP</a>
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
        <li>
            <a href="<?= $subtl_prefix ?>ap_meeting.php" class="<?= $currentPage === 'ap_meeting.php' ? 'active' : '' ?>">
                <i class="fas fa-handshake"></i> AP Meeting
            </a>
        </li>
    </ul>
</li>

<!-- WK Section -->
<li>
    <a href="#" class="<?= in_array($currentPage, $wkPages) ? 'active' : '' ?>"><i class="fas fa-book"></i> WK</a>
    <ul class="nav-dropdown">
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
    </ul>
</li>
