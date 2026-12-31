<?php
/**
 * WK_AP menu items for the Team Lead, Sub TL and Executive headers.
 */

/** The WK_AP menu: job pages, laid out like CE Jobs, with WK_Crx / WK_CWDC side menus. */
function wk_ap_menu_jobs($currentPage) {
    $items = [
        'wk_ap_summary.php'      => ['AP Summary', 'fa-chart-pie', true],
        'wk_ap_process.php'      => ['AP Process', 'fa-tasks', true],
        'wk_ap_status.php'       => ['AP Job Status', 'fa-palette', true],
        'wk_ap_queries.php'      => ['AP Queries', 'fa-question-circle', true],
        'wk_ap_upload.php'       => ['AP Upload', 'fa-cloud-upload-alt', true],
        'wk_ap_notification.php' => ['AP Notification', 'fa-bell', false],
    ];
    $tab = strtoupper((string)($_GET['tab'] ?? 'CRX'));
    echo '<li><a href="wk_ap_summary.php" class="' . (isset($items[$currentPage]) ? 'active' : '') . '"><i class="fas fa-briefcase"></i> AP Jobs</a><ul class="nav-dropdown">';
    foreach ($items as $page => [$label, $icon, $split]) {
        $on = $currentPage === $page ? 'active' : '';
        if (!$split) {
            echo "<li><a href=\"$page\" class=\"$on\"><i class=\"fas $icon\"></i> $label</a></li>";
            continue;
        }
        echo "<li><a href=\"$page\" class=\"$on\" style=\"display:flex; justify-content:space-between; align-items:center;\">"
            . "<span><i class=\"fas $icon\"></i> $label</span><i class=\"fas fa-chevron-right\" style=\"font-size:10px; margin:0;\"></i></a><ul class=\"nav-subdropdown\">";
        foreach (['CRX' => 'WK_Crx', 'CWDC' => 'WK_CWDC'] as $key => $name) {
            echo "<li><a href=\"$page?tab=$key\" class=\"" . ($on !== '' && $tab === $key ? 'active' : '') . "\"><i class=\"fas fa-file-alt\"></i> $name</a></li>";
        }
        echo '</ul></li>';
    }
    echo '</ul></li>';
}

/** Report pages, shown to the TL under the Reports menu. */
function wk_ap_report_pages() {
    return [
        'wk_ap_client_report.php' => ['Client Report', 'fa-chart-line'],
        'wk_ap_team_summary.php'  => ['Team Summary', 'fa-users'],
        'wk_ap_production.php'    => ['Production Report', 'fa-chart-bar'],
        'wk_ap_meeting.php'       => ['Meeting Report', 'fa-file-alt'],
        'wk_ap_error_report.php'  => ['Error Log', 'fa-exclamation-triangle'],
        'wk_ap_invoice.php'       => ['AP Invoice', 'fa-file-invoice-dollar'],
        'wk_ap_tat_report.php'    => ['AP TAT Report', 'fa-clock'],
    ];
}

function wk_ap_menu_reports($currentPage) {
    foreach (wk_ap_report_pages() as $page => [$label, $icon]) {
        echo "<li><a href=\"$page\" class=\"" . ($currentPage === $page ? 'active' : '') . "\"><i class=\"fas $icon\"></i> $label</a></li>";
    }
}
