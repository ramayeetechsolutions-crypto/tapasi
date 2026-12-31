<?php
/**
 * Shared UQ XML Upload Data & Excel Report page for Sales TL and Sales Executive logins.
 * Expects $mysqli to be initialized and session to be started by the caller.
 */

if (!function_exists('h')) {
    function h($s) {
        return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
    }
}

/**
 * Fetch dispatched XML jobs & article rows from unique_xml_jobs + xml_job_articles,
 * applying optional client, issue, process, month, and year filters.
 */
function sales_xml_fetch_rows(mysqli $mysqli, array $filters): array {
    $client     = trim($filters['client'] ?? '');
    $issue      = trim($filters['issue'] ?? '');
    $process    = trim($filters['process'] ?? '');
    $startMonth = trim($filters['start_month'] ?? '');
    $endMonth   = trim($filters['end_month'] ?? '');
    $month      = trim($filters['month'] ?? '');
    $year       = trim($filters['year'] ?? '');

    $where  = "j.job_status = 'Despatched' AND (j.job_status != 'Rework/Correction' AND j.job_status != 'Sample')";
    $params = [];
    $types  = '';

    if ($client !== '') {
        $where   .= " AND (COALESCE(NULLIF(c.team_client_name, ''), NULLIF(c.client_name, ''), NULLIF(j.journal_name_client, ''), '-') COLLATE utf8mb4_bin) = ?";
        $params[] = $client;
        $types   .= 's';
    }

    if ($issue !== '') {
        $where .= " AND (
            CASE
                WHEN j.journal_name_client IS NOT NULL AND j.journal_name_client != '' AND j.issue IS NOT NULL AND j.issue != ''
                THEN CONCAT(j.journal_name_client, '-', j.issue)
                ELSE COALESCE(NULLIF(jb.journal_issue, ''), NULLIF(j.issue, ''), NULLIF(j.journal_name_client, ''), '-')
            END
        ) = ?";
        $params[] = $issue;
        $types   .= 's';
    }

    $hasRange = false;
    if ($startMonth !== '' && preg_match('/^\d{4}-\d{2}$/', $startMonth)) {
        if ($endMonth === '' || !preg_match('/^\d{4}-\d{2}$/', $endMonth)) {
            $endMonth = $startMonth;
        }
        $hasRange = true;
    } elseif ($endMonth !== '' && preg_match('/^\d{4}-\d{2}$/', $endMonth)) {
        $startMonth = $endMonth;
        $hasRange = true;
    }

    if ($hasRange) {
        if ($endMonth < $startMonth) {
            $tmp = $startMonth;
            $startMonth = $endMonth;
            $endMonth = $tmp;
        }
        $rangeStart = $startMonth . '-01';
        $rangeEnd   = date('Y-m-t', strtotime($endMonth . '-01'));
        $where   .= " AND DATE(j.despatched_date) BETWEEN ? AND ?";
        $params[] = $rangeStart;
        $params[] = $rangeEnd;
        $types   .= 'ss';
    } else {
        if ($month !== '') {
            $where   .= " AND DATE_FORMAT(j.despatched_date, '%b') = ?";
            $params[] = $month;
            $types   .= 's';
        }

        if ($year !== '') {
            $where   .= " AND YEAR(j.despatched_date) = ?";
            $params[] = $year;
            $types   .= 's';
        }
    }

    $sql = "
        SELECT
            j.id AS job_id,
            j.job_id AS job_title,
            j.rec_date,
            COALESCE(NULLIF(c.team_client_name, ''), NULLIF(c.client_name, ''), NULLIF(j.journal_name_client, ''), '-') AS client_name,
            CASE
                WHEN j.journal_name_client IS NOT NULL AND j.journal_name_client != '' AND j.issue IS NOT NULL AND j.issue != ''
                THEN CONCAT(j.journal_name_client, '-', j.issue)
                ELSE COALESCE(NULLIF(jb.journal_issue, ''), NULLIF(j.issue, ''), NULLIF(j.journal_name_client, ''), '-')
            END AS issue_display,
            j.despatched_date,
            DATE_FORMAT(j.despatched_date, '%Y-%m') AS dispatch_ym,
            DATE_FORMAT(j.despatched_date, '%M\'%y') AS dispatch_label,
            a.id AS article_id,
            COALESCE(NULLIF(a.article_name, ''), NULLIF(j.articles, ''), '-') AS article_name,
            CASE WHEN a.id IS NOT NULL THEN COALESCE(NULLIF(a.nlm, ''), '-') ELSE COALESCE(NULLIF(j.nlm, ''), NULLIF(j.xml_status, ''), '-') END AS nlm,
            CASE WHEN a.id IS NOT NULL THEN COALESCE(NULLIF(a.jats, ''), '-') ELSE COALESCE(NULLIF(j.jats, ''), '-') END AS jats,
            CASE WHEN a.id IS NOT NULL THEN COALESCE(NULLIF(a.clockss, ''), '-') ELSE COALESCE(NULLIF(j.clockss, ''), '-') END AS clockss,
            CASE WHEN a.id IS NOT NULL THEN COALESCE(NULLIF(a.scielo, ''), '-') ELSE COALESCE(NULLIF(j.scielo, ''), NULLIF(j.scielo_ebsco_status, ''), '-') END AS scielo,
            CASE WHEN a.id IS NOT NULL THEN COALESCE(NULLIF(a.ebsco, ''), '-') ELSE COALESCE(NULLIF(j.ebsco, ''), '-') END AS ebsco,
            CASE WHEN a.id IS NOT NULL THEN COALESCE(NULLIF(a.pubmed, ''), '-') ELSE COALESCE(NULLIF(j.pubmed, ''), NULLIF(j.pubmed_biblat_status, ''), '-') END AS pubmed,
            CASE WHEN a.id IS NOT NULL THEN COALESCE(NULLIF(a.biblat, ''), '-') ELSE COALESCE(NULLIF(j.biblat, ''), '-') END AS biblat,
            CASE WHEN a.id IS NOT NULL THEN COALESCE(NULLIF(a.doaj, ''), '-') ELSE COALESCE(NULLIF(j.doaj, ''), '-') END AS doaj,
            CASE WHEN a.id IS NOT NULL THEN COALESCE(NULLIF(a.html_1, ''), '-') ELSE COALESCE(NULLIF(j.html, ''), '-') END AS html_1,
            CASE WHEN a.id IS NOT NULL THEN COALESCE(NULLIF(a.new_html, ''), '-') ELSE COALESCE(NULLIF(j.new_html, ''), '-') END AS new_html,
            CASE WHEN a.id IS NOT NULL THEN COALESCE(NULLIF(a.direct_html, ''), '-') ELSE COALESCE(NULLIF(j.direct_html, ''), '-') END AS direct_html
        FROM unique_xml_jobs j
        LEFT JOIN jobs jb ON j.job_id = jb.job_id
        LEFT JOIN client_master c ON jb.client_id = c.client_id
        LEFT JOIN xml_job_articles a ON j.id = a.xml_job_id
        WHERE $where
        ORDER BY j.despatched_date ASC, j.id ASC, a.id ASC
    ";

    $stmt = $mysqli->prepare($sql);
    if (!$stmt) {
        return [];
    }
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    $stmt->execute();
    $res = $stmt->get_result();

    $rows = [];
    while ($row = $res->fetch_assoc()) {
        if (!empty($row['article_id'])) {
            if (!empty($row['pubmed']) && $row['pubmed'] !== '-') $row['pubmed'] = '1';
            if (!empty($row['biblat']) && $row['biblat'] !== '-') $row['biblat'] = '1';
            if (!empty($row['doaj'])   && $row['doaj']   !== '-') $row['doaj']   = '1';
        }

        // Optional process filter (keep row only if the selected process has a non-empty numeric/active value)
        if ($process !== '' && isset($row[$process])) {
            $v = trim((string)$row[$process]);
            if ($v === '' || $v === '-' || $v === '0') {
                continue;
            }
        }

        $rows[] = $row;
    }
    $stmt->close();

    return $rows;
}

/**
 * Parse a cell value as a number for summation (returns 0.0 when blank/dash/non-numeric).
 */
function sales_xml_num($val): float {
    $v = trim((string)$val);
    if ($v === '' || $v === '-') {
        return 0.0;
    }
    return is_numeric($v) ? (float)$v : 0.0;
}

/**
 * Format a numeric sum cleanly (blank when 0 if $blankZero is true).
 */
function sales_xml_fmt_sum(float $val, bool $blankZero = true): string {
    if ($val == 0.0) {
        return $blankZero ? '' : '0';
    }
    return (floor($val) == $val) ? (string)(int)$val : number_format($val, 2, '.', '');
}

/**
 * Build client-level and month-by-month pivot summaries from detail rows.
 */
function sales_xml_build_summaries(array $rows): array {
    // Summary columns order matching the Excel pivot template
    $sumCols = ['jats', 'nlm', 'clockss', 'scielo', 'ebsco', 'pubmed', 'biblat', 'doaj', 'html_1', 'new_html', 'direct_html'];

    $clientSummary = [];
    $grandTotal    = array_fill_keys(array_merge(['count'], $sumCols), 0.0);

    $monthsMap     = []; // ym => label
    $monthSummary  = []; // ym => [client => stats]
    $monthGrand    = []; // ym => stats

    foreach ($rows as $row) {
        $client = $row['client_name'];
        if (!isset($clientSummary[$client])) {
            $clientSummary[$client] = array_fill_keys(array_merge(['count'], $sumCols), 0.0);
        }

        $clientSummary[$client]['count'] += 1;
        $grandTotal['count']             += 1;

        foreach ($sumCols as $col) {
            $num = sales_xml_num($row[$col] ?? '');
            $clientSummary[$client][$col] += $num;
            $grandTotal[$col]             += $num;
        }

        $ym    = !empty($row['dispatch_ym']) ? $row['dispatch_ym'] : 'Unknown';
        $label = !empty($row['dispatch_label']) ? $row['dispatch_label'] : 'Unknown';
        $monthsMap[$ym] = $label;

        if (!isset($monthSummary[$ym])) {
            $monthSummary[$ym] = [];
            $monthGrand[$ym]   = array_fill_keys(array_merge(['count'], $sumCols), 0.0);
        }
        if (!isset($monthSummary[$ym][$client])) {
            $monthSummary[$ym][$client] = array_fill_keys(array_merge(['count'], $sumCols), 0.0);
        }

        $monthSummary[$ym][$client]['count'] += 1;
        $monthGrand[$ym]['count']            += 1;

        foreach ($sumCols as $col) {
            $num = sales_xml_num($row[$col] ?? '');
            $monthSummary[$ym][$client][$col] += $num;
            $monthGrand[$ym][$col]            += $num;
        }
    }

    ksort($clientSummary, SORT_NATURAL | SORT_FLAG_CASE);
    ksort($monthsMap);

    return [
        'sumCols'       => $sumCols,
        'clientSummary' => $clientSummary,
        'grandTotal'    => $grandTotal,
        'monthsMap'     => $monthsMap,
        'monthSummary'  => $monthSummary,
        'monthGrand'    => $monthGrand,
    ];
}

// Handle Excel download BEFORE any HTML output
if (isset($_GET['action']) && $_GET['action'] === 'download_sales_xml_excel') {
    $filters = [
        'client'      => $_GET['client']      ?? '',
        'issue'       => $_GET['issue']       ?? '',
        'process'     => $_GET['process']     ?? '',
        'start_month' => $_GET['start_month'] ?? '',
        'end_month'   => $_GET['end_month']   ?? '',
        'month'       => $_GET['month']       ?? '',
        'year'        => $_GET['year']        ?? '',
    ];

    $rows    = sales_xml_fetch_rows($mysqli, $filters);
    $summary = sales_xml_build_summaries($rows);

    $sumLabels = [
        'jats'        => 'Sum of JATS',
        'nlm'         => 'Sum of NLM',
        'clockss'     => 'Sum of CLOCKSS',
        'scielo'      => 'Sum of SCIELO',
        'ebsco'       => 'Sum of EBSCO',
        'pubmed'      => 'Sum of PUBMED',
        'biblat'      => 'Sum of BIBLAT',
        'doaj'        => 'Sum of DOAJ',
        'html_1'      => 'Sum of HTML',
        'new_html'    => 'Sum of NEW HTML',
        'direct_html' => 'Sum of DIRECT HTML',
    ];

    $detailCols = ['nlm', 'jats', 'clockss', 'scielo', 'ebsco', 'pubmed', 'biblat', 'doaj', 'html_1', 'new_html', 'direct_html'];

    $fileParts = ['UQ_XML_Report'];
    if ($filters['client'] !== '') $fileParts[] = preg_replace('/[^A-Za-z0-9_\-]/', '_', $filters['client']);
    if ($filters['month'] !== '')  $fileParts[] = $filters['month'];
    if ($filters['year'] !== '')   $fileParts[] = $filters['year'];
    $filename = implode('_', $fileParts) . '.xls';

    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    echo '<html xmlns:x="urn:schemas-microsoft-com:office:excel">';
    echo '<head><meta http-equiv="content-type" content="text/plain; charset=UTF-8"/></head>';
    echo '<body>';
    echo '<table border="1" cellpadding="4" cellspacing="0" style="font-family: Calibri, sans-serif; font-size: 11pt;">';

    // 1. Detail Section
    echo '<tr style="background-color:#2c3e50;color:#ffffff;font-weight:bold;text-align:center;">';
    echo '<th>REC. DATE</th><th>CLIENT NAME</th><th>ISSUE</th><th>ARTICLE NAME</th>';
    echo '<th>NLM</th><th>JATS</th><th>CLOCKSS</th><th>SCIELO</th><th>EBSCO</th><th>PUBMED</th><th>BIBLAT</th><th>DOAJ</th><th>HTML</th><th>NEW HTML</th><th>DIRECT HTML</th>';
    echo '</tr>';

    foreach ($rows as $r) {
        $recDate = !empty($r['rec_date']) ? date('d-M-Y', strtotime($r['rec_date'])) : '';
        echo '<tr>';
        echo '<td>' . h($recDate) . '</td>';
        echo '<td>' . h($r['client_name']) . '</td>';
        echo '<td>' . h($r['issue_display']) . '</td>';
        echo '<td>' . h($r['article_name']) . '</td>';
        foreach ($detailCols as $dc) {
            $val = trim((string)($r[$dc] ?? ''));
            echo '<td style="text-align:center;">' . ($val === '-' ? '' : h($val)) . '</td>';
        }
        echo '</tr>';
    }

    // Separator
    echo '<tr><td colspan="15"></td></tr>';

    // 2. Client Summary Pivot
    echo '<tr style="background-color:#2c3e50;color:#ffffff;font-weight:bold;text-align:center;">';
    echo '<th>CLIENT NAME</th><th>Count of ARTICLE NAME</th>';
    foreach ($summary['sumCols'] as $sc) {
        echo '<th>' . h($sumLabels[$sc]) . '</th>';
    }
    echo '</tr>';

    foreach ($summary['clientSummary'] as $cName => $stats) {
        echo '<tr>';
        echo '<td>' . h($cName) . '</td>';
        echo '<td style="text-align:center;">' . (int)$stats['count'] . '</td>';
        foreach ($summary['sumCols'] as $sc) {
            echo '<td style="text-align:center;">' . h(sales_xml_fmt_sum($stats[$sc])) . '</td>';
        }
        echo '</tr>';
    }

    echo '<tr style="background-color:#e9ecef;font-weight:bold;">';
    echo '<td>Grand Total</td>';
    echo '<td style="text-align:center;">' . (int)$summary['grandTotal']['count'] . '</td>';
    foreach ($summary['sumCols'] as $sc) {
        echo '<td style="text-align:center;">' . h(sales_xml_fmt_sum($summary['grandTotal'][$sc])) . '</td>';
    }
    echo '</tr>';

    // Separator
    echo '<tr><td colspan="15"></td></tr>';

    // 3. Month-by-Month Summary Pivot
    if (!empty($summary['monthsMap'])) {
        echo '<tr style="background-color:#1f4e78;color:#ffffff;font-weight:bold;text-align:center;">';
        echo '<th>CLIENT NAME</th>';
        foreach ($summary['monthsMap'] as $ym => $mLabel) {
            echo '<th colspan="12">' . h($mLabel) . '</th>';
        }
        echo '</tr>';

        echo '<tr style="background-color:#2c3e50;color:#ffffff;font-weight:bold;text-align:center;">';
        echo '<th></th>';
        foreach ($summary['monthsMap'] as $ym => $mLabel) {
            echo '<th>Count of ARTICLE NAME</th>';
            foreach ($summary['sumCols'] as $sc) {
                echo '<th>' . h($sumLabels[$sc]) . '</th>';
            }
        }
        echo '</tr>';

        foreach ($summary['clientSummary'] as $cName => $_) {
            echo '<tr>';
            echo '<td>' . h($cName) . '</td>';
            foreach ($summary['monthsMap'] as $ym => $mLabel) {
                $mStats = $summary['monthSummary'][$ym][$cName] ?? null;
                if ($mStats) {
                    echo '<td style="text-align:center;">' . (int)$mStats['count'] . '</td>';
                    foreach ($summary['sumCols'] as $sc) {
                        echo '<td style="text-align:center;">' . h(sales_xml_fmt_sum($mStats[$sc])) . '</td>';
                    }
                } else {
                    echo '<td style="text-align:center;">0</td>';
                    foreach ($summary['sumCols'] as $sc) {
                        echo '<td></td>';
                    }
                }
            }
            echo '</tr>';
        }

        echo '<tr style="background-color:#e9ecef;font-weight:bold;">';
        echo '<td>Grand Total</td>';
        foreach ($summary['monthsMap'] as $ym => $mLabel) {
            $mg = $summary['monthGrand'][$ym];
            echo '<td style="text-align:center;">' . (int)$mg['count'] . '</td>';
            foreach ($summary['sumCols'] as $sc) {
                echo '<td style="text-align:center;">' . h(sales_xml_fmt_sum($mg[$sc])) . '</td>';
            }
        }
        echo '</tr>';
    }

    echo '</table>';
    echo '</body></html>';
    exit;
}

/**
 * Render the Sales UQ XML Upload Status & Summary page body.
 */
function sales_xml_render_page(mysqli $mysqli): void {
    $isFiltered   = isset($_GET['filter_applied']);
    $defaultMonth = date('M');
    $defaultYear  = date('Y');

    $startMonth = trim($_GET['start_month'] ?? '');
    $endMonth   = trim($_GET['end_month'] ?? '');
    $hasRange   = ($startMonth !== '' || $endMonth !== '');

    $filters = [
        'client'      => trim($_GET['client'] ?? ''),
        'process'     => trim($_GET['process'] ?? ''),
        'start_month' => $startMonth,
        'end_month'   => $endMonth,
        'month'       => ($isFiltered && !$hasRange) ? trim($_GET['month'] ?? '') : ($hasRange ? '' : $defaultMonth),
        'year'        => ($isFiltered && !$hasRange) ? trim($_GET['year'] ?? '') : ($hasRange ? '' : $defaultYear),
    ];

    // Fetch dropdown options from dispatched jobs
    $clients = [];
    $years   = [];

    $optSql = "
        SELECT DISTINCT
            COALESCE(NULLIF(c.team_client_name, ''), NULLIF(c.client_name, ''), NULLIF(j.journal_name_client, ''), '-') AS client_name,
            YEAR(j.despatched_date) AS disp_year
        FROM unique_xml_jobs j
        LEFT JOIN jobs jb ON j.job_id = jb.job_id
        LEFT JOIN client_master c ON jb.client_id = c.client_id
        WHERE j.job_status = 'Despatched' AND (j.job_status != 'Rework/Correction' AND j.job_status != 'Sample')
    ";
    if ($optRes = $mysqli->query($optSql)) {
        while ($or = $optRes->fetch_assoc()) {
            if (!empty($or['client_name']) && $or['client_name'] !== '-') {
                $clients[$or['client_name']] = true;
            }
            if (!empty($or['disp_year'])) {
                $years[(string)$or['disp_year']] = true;
            }
        }
    }
    $years[$defaultYear] = true;
    $clientList = array_keys($clients);
    sort($clientList, SORT_NATURAL | SORT_FLAG_CASE);
    $yearList = array_keys($years);
    rsort($yearList);

    $monthsList = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    $processOptions = [
        'nlm'         => 'NLM',
        'jats'        => 'JATS',
        'clockss'     => 'CLOCKSS',
        'scielo'      => 'SCIELO',
        'ebsco'       => 'EBSCO',
        'pubmed'      => 'PUBMED',
        'biblat'      => 'BIBLAT',
        'doaj'        => 'DOAJ',
        'html_1'      => 'HTML',
        'new_html'    => 'NEW HTML',
        'direct_html' => 'DIRECT HTML',
    ];

    $rows    = sales_xml_fetch_rows($mysqli, $filters);
    $summary = sales_xml_build_summaries($rows);

    $sumLabels = [
        'jats'        => 'Sum of JATS',
        'nlm'         => 'Sum of NLM',
        'clockss'     => 'Sum of CLOCKSS',
        'scielo'      => 'Sum of SCIELO',
        'ebsco'       => 'Sum of EBSCO',
        'pubmed'      => 'Sum of PUBMED',
        'biblat'      => 'Sum of BIBLAT',
        'doaj'        => 'Sum of DOAJ',
        'html_1'      => 'Sum of HTML',
        'new_html'    => 'Sum of NEW HTML',
        'direct_html' => 'Sum of DIRECT HTML',
    ];
    $detailCols = ['nlm', 'jats', 'clockss', 'scielo', 'ebsco', 'pubmed', 'biblat', 'doaj', 'html_1', 'new_html', 'direct_html'];

    $excelUrl = '?' . http_build_query([
        'action'      => 'download_sales_xml_excel',
        'client'      => $filters['client'],
        'process'     => $filters['process'],
        'start_month' => $filters['start_month'],
        'end_month'   => $filters['end_month'],
        'month'       => $filters['month'],
        'year'        => $filters['year'],
    ]);

    // Build month range list when Start Month / End Month is active
    $rangeMonths = [];
    if ($hasRange) {
        $sm = preg_match('/^\d{4}-\d{2}$/', $startMonth) ? $startMonth : $endMonth;
        $em = preg_match('/^\d{4}-\d{2}$/', $endMonth)   ? $endMonth   : $startMonth;
        if ($sm !== '' && $em !== '') {
            if ($em < $sm) { $t = $sm; $sm = $em; $em = $t; }
            $cur = new DateTime($sm . '-01');
            $end = new DateTime($em . '-01');
            while ($cur <= $end) {
                $rangeMonths[$cur->format('Y-m')] = $cur->format('M Y');
                $cur->modify('+1 month');
            }
        }
    }

    if (!empty($rangeMonths)) {
        $labels = array_values($rangeMonths);
        $periodLabel = count($labels) > 1 ? ($labels[0] . ' - ' . end($labels)) : $labels[0];
    } else {
        $periodLabel = trim(($filters['month'] !== '' ? $filters['month'] : 'All Months') . ' ' . ($filters['year'] !== '' ? $filters['year'] : 'All Years'));
    }
    ?>
    <style>
        .sales-xml-wrap { padding: 18px 22px; background: #f5f7fa; min-height: calc(100vh - 120px); }
        .sales-xml-card { background: #fff; border: 1px solid #dee2e6; border-radius: 6px; margin-bottom: 18px; box-shadow: 0 1px 3px rgba(0,0,0,0.05); }
        .sales-xml-card-hdr { background: #4a5568; color: #fff; padding: 10px 16px; font-weight: 600; font-size: 0.95rem; border-radius: 5px 5px 0 0; display: flex; justify-content: space-between; align-items: center; }
        table.sales-xml-table { border-collapse: separate !important; border-spacing: 0 !important; width: 100%; table-layout: auto; }
        table.sales-xml-table thead { position: static !important; top: auto !important; z-index: auto !important; }
        table.sales-xml-table thead th { background: #5e6b77 !important; color: #fff !important; font-size: 10.5px !important; line-height: 1.15 !important; text-transform: uppercase; white-space: normal !important; text-align: center; vertical-align: middle; position: sticky !important; top: 0 !important; z-index: 20 !important; border-top: 1px solid #dee2e6; border-bottom: 1px solid #dee2e6; border-right: 1px solid #dee2e6; padding: 6px 5px !important; }
        table.sales-xml-table td { font-size: 12px !important; vertical-align: middle; white-space: nowrap; border-bottom: 1px solid #dee2e6; border-right: 1px solid #dee2e6; padding: 5px 6px !important; }
        table.sales-xml-table th:first-child, table.sales-xml-table td:first-child { border-left: 1px solid #dee2e6; }
        table.sales-xml-table tr.grand-total-row td { background: #edf2f7; font-weight: 700; }
        table.sales-xml-table thead th.sticky-col,
        table.sales-xml-table tbody td.sticky-col {
            position: sticky !important;
            left: 0 !important;
            width: 170px !important;
            min-width: 170px !important;
            max-width: 170px !important;
            box-sizing: border-box !important;
            overflow: hidden;
            text-overflow: ellipsis;
            box-shadow: 2px 0 4px rgba(0,0,0,0.08) !important;
        }
        table.sales-xml-table thead th.sticky-col { z-index: 150 !important; top: 0 !important; background: #5e6b77 !important; }
        table.sales-xml-table tbody td.sticky-col { z-index: 10 !important; background: #fff !important; }
        table.sales-xml-table tbody tr:hover td.sticky-col { background: #f8f9fa !important; }
        table.sales-xml-table tr.grand-total-row td.sticky-col { background: #edf2f7 !important; }
    </style>

    <div class="sales-xml-wrap">
        <div class="sales-xml-card">
            <div class="sales-xml-card-hdr">
                <span><i class="fas fa-paper-plane me-2"></i>XML Upload Status</span>
                <span class="badge bg-light text-dark"><?= h($periodLabel) ?></span>
            </div>
            <div class="p-3">
                <form method="GET" action="" class="row g-2 align-items-end">
                    <input type="hidden" name="filter_applied" value="1">
                    <div class="col-md-2">
                        <label class="form-label text-muted small fw-bold mb-1">Start Month</label>
                        <input type="month" name="start_month" value="<?= h($filters['start_month']) ?>" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label text-muted small fw-bold mb-1">End Month</label>
                        <input type="month" name="end_month" value="<?= h($filters['end_month']) ?>" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label text-muted small fw-bold mb-1">Client Name</label>
                        <select name="client" class="form-select form-select-sm">
                            <option value="">All Clients</option>
                            <?php foreach ($clientList as $cl): ?>
                                <option value="<?= h($cl) ?>" <?= $filters['client'] === $cl ? 'selected' : '' ?>><?= h($cl) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label text-muted small fw-bold mb-1">Process</label>
                        <select name="process" class="form-select form-select-sm">
                            <option value="">All Processes</option>
                            <?php foreach ($processOptions as $pKey => $pLbl): ?>
                                <option value="<?= h($pKey) ?>" <?= $filters['process'] === $pKey ? 'selected' : '' ?>><?= h($pLbl) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label text-muted small fw-bold mb-1">Month (Dispatch)</label>
                        <select name="month" class="form-select form-select-sm">
                            <option value="">All Months</option>
                            <?php foreach ($monthsList as $m): ?>
                                <option value="<?= h($m) ?>" <?= $filters['month'] === $m ? 'selected' : '' ?>><?= h($m) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label text-muted small fw-bold mb-1">Year</label>
                        <select name="year" class="form-select form-select-sm">
                            <option value="">All</option>
                            <?php foreach ($yearList as $yr): ?>
                                <option value="<?= h($yr) ?>" <?= $filters['year'] === (string)$yr ? 'selected' : '' ?>><?= h($yr) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-12 d-flex justify-content-end gap-2 mt-2">
                        <a href="<?= h(basename($_SERVER['PHP_SELF'])) ?>" class="btn btn-outline-secondary btn-sm px-3">
                            <i class="fas fa-rotate-left me-1"></i> Reset
                        </a>
                        <button type="submit" class="btn btn-primary btn-sm px-3">
                            <i class="fas fa-filter me-1"></i> Apply Filters
                        </button>
                        <a href="<?= h($excelUrl) ?>" class="btn btn-success btn-sm px-3">
                            <i class="fas fa-file-excel me-1"></i> Excel download
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <?php if (!empty($rangeMonths)): ?>
            <?php foreach ($rangeMonths as $ymKey => $ymLabel):
                $mRows  = $summary['monthSummary'][$ymKey] ?? [];
                if (!empty($mRows)) {
                    ksort($mRows, SORT_NATURAL | SORT_FLAG_CASE);
                }
                $mGrand = $summary['monthGrand'][$ymKey] ?? null;
                $mCount = $mGrand ? (int)$mGrand['count'] : 0;
            ?>
            <div class="sales-xml-card">
                <div class="sales-xml-card-hdr">
                    <span><i class="fas fa-chart-pie me-2"></i>Summary (<?= h($ymLabel) ?>)</span>
                    <span class="small">Total Articles: <strong><?= $mCount ?></strong></span>
                </div>
                <div class="p-2" style="max-height: 550px; overflow: auto;">
                    <table class="table table-sm table-hover mb-0 sales-xml-table">
                        <thead>
                            <tr>
                                <th class="text-start sticky-col">CLIENT NAME</th>
                                <th>Count of ARTICLE NAME</th>
                                <?php foreach ($summary['sumCols'] as $sc): ?>
                                    <th><?= h($sumLabels[$sc]) ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($mRows)): ?>
                                <tr><td colspan="13" class="text-center text-muted py-3">No dispatched XML records found for <?= h($ymLabel) ?>.</td></tr>
                            <?php else: ?>
                                <?php foreach ($mRows as $cName => $stats): ?>
                                    <tr>
                                        <td class="fw-semibold sticky-col"><?= h($cName) ?></td>
                                        <td class="text-center"><?= (int)$stats['count'] ?></td>
                                        <?php foreach ($summary['sumCols'] as $sc): ?>
                                            <td class="text-center"><?= h(sales_xml_fmt_sum($stats[$sc])) ?></td>
                                        <?php endforeach; ?>
                                    </tr>
                                <?php endforeach; ?>
                                <tr class="grand-total-row">
                                    <td class="sticky-col">Grand Total</td>
                                    <td class="text-center"><?= $mCount ?></td>
                                    <?php foreach ($summary['sumCols'] as $sc): ?>
                                        <td class="text-center"><?= h(sales_xml_fmt_sum($mGrand[$sc])) ?></td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <?php endforeach; ?>
        <?php else: ?>
        <!-- Client Summary (Current / Filtered Month Sum) -->
        <div class="sales-xml-card">
            <div class="sales-xml-card-hdr">
                <span><i class="fas fa-chart-pie me-2"></i>Summary (<?= h($periodLabel) ?>)</span>
                <span class="small">Total Articles: <strong><?= (int)$summary['grandTotal']['count'] ?></strong></span>
            </div>
            <div class="p-2" style="max-height: 550px; overflow: auto;">
                <table class="table table-sm table-hover mb-0 sales-xml-table">
                    <thead>
                        <tr>
                            <th class="text-start sticky-col">CLIENT NAME</th>
                            <th>Count of ARTICLE NAME</th>
                            <?php foreach ($summary['sumCols'] as $sc): ?>
                                <th><?= h($sumLabels[$sc]) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($summary['clientSummary'])): ?>
                            <tr><td colspan="13" class="text-center text-muted py-3">No dispatched XML records found for <?= h($periodLabel) ?>.</td></tr>
                        <?php else: ?>
                            <?php foreach ($summary['clientSummary'] as $cName => $stats): ?>
                                <tr>
                                    <td class="fw-semibold sticky-col"><?= h($cName) ?></td>
                                    <td class="text-center"><?= (int)$stats['count'] ?></td>
                                    <?php foreach ($summary['sumCols'] as $sc): ?>
                                        <td class="text-center"><?= h(sales_xml_fmt_sum($stats[$sc])) ?></td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                            <tr class="grand-total-row">
                                <td class="sticky-col">Grand Total</td>
                                <td class="text-center"><?= (int)$summary['grandTotal']['count'] ?></td>
                                <?php foreach ($summary['sumCols'] as $sc): ?>
                                    <td class="text-center"><?= h(sales_xml_fmt_sum($summary['grandTotal'][$sc])) ?></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
    </div>
    <?php
}
