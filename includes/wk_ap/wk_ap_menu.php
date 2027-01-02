<?php
/**
 * WK_AP menu items for the Team Lead, Sub TL and Executive headers.
 */

/** The WK_AP menu: job pages. WK_Crx / WK_CWDC are tabs inside each page. */
function wk_ap_menu_jobs($currentPage) {
    $items = [
        'wk_ap_summary.php'      => ['AP Summary', 'fa-chart-pie'],
        'wk_ap_process.php'      => ['AP Process', 'fa-tasks'],
        'wk_ap_status.php'       => ['AP Job Status', 'fa-palette'],
        'wk_ap_queries.php'      => ['AP Queries', 'fa-question-circle'],
        'wk_ap_upload.php'       => ['AP Upload', 'fa-cloud-upload-alt'],
        'wk_ap_notification.php' => ['AP Notification', 'fa-bell'],
    ];
    echo '<li><a href="wk_ap_summary.php" class="' . (isset($items[$currentPage]) ? 'active' : '') . '"><i class="fas fa-briefcase"></i> AP Jobs</a><ul class="nav-dropdown">';
    foreach ($items as $page => [$label, $icon]) {
        echo "<li><a href=\"$page\" class=\"" . ($currentPage === $page ? 'active' : '') . "\"><i class=\"fas $icon\"></i> $label</a></li>";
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
