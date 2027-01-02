<?php
/**
 * Sync updated job fields from Manage Jobs (jobs.php, ts_jobs.php, ap_jobs.php)
 * to all downstream stage tables (ce, le, pag, qc, qc_crx, ap_assign), and
 * add/clean up unassigned stage rows if the job's process changed.
 */
function tapasi_sync_job_stages(
    mysqli $mysqli,
    int $job_id,
    string $job_date,
    int $client_id,
    string $journal,
    string $article,
    int $process_id,
    string $mail_subject = '',
    ?int $word_count = null,
    string $ap_process_override = '',
    string $source = 'jobs'
): void {
    $client_name = '';
    if ($stmtC = $mysqli->prepare("SELECT client_name FROM client_master WHERE client_id = ? LIMIT 1")) {
        $stmtC->bind_param("i", $client_id);
        $stmtC->execute();
        $stmtC->bind_result($client_name);
        $stmtC->fetch();
        $stmtC->close();
    }

    $process_name = '';
    if ($stmtP = $mysqli->prepare("SELECT job_name FROM job_master WHERE job_id = ? LIMIT 1")) {
        $stmtP->bind_param("i", $process_id);
        $stmtP->execute();
        $stmtP->bind_result($process_name);
        $stmtP->fetch();
        $stmtP->close();
    }

    $norm_proc = strtoupper(str_replace(' ', '', $process_name));
    $ap_process = ($ap_process_override !== '') ? $ap_process_override : $process_name;

    // 1. Update any existing rows across all stage tables for this job_id
    $stage_updates = [
        ['table' => 'ce', 'journal_col' => 'issue', 'article_col' => 'articles', 'has_wc' => true, 'proc' => $process_name],
        ['table' => 'le', 'journal_col' => 'issue', 'article_col' => 'articles', 'has_wc' => true, 'proc' => $process_name],
        ['table' => 'pag', 'journal_col' => 'issue', 'article_col' => 'articles', 'has_wc' => false, 'proc' => $process_name],
        ['table' => 'qc', 'journal_col' => 'journal_issue', 'article_col' => 'article', 'has_wc' => false, 'proc' => $process_name],
        ['table' => 'qc_crx', 'journal_col' => 'journal_issue', 'article_col' => 'article', 'has_wc' => false, 'proc' => $process_name],
    ];

    foreach ($stage_updates as $cfg) {
        $tbl = $cfg['table'];
        $jcol = $cfg['journal_col'];
        $acol = $cfg['article_col'];
        $proc = $cfg['proc'];

        if ($cfg['has_wc'] && $word_count !== null) {
            $sql = "UPDATE `$tbl` SET `date` = ?, `client` = ?, `$jcol` = ?, `$acol` = ?, `process` = ?, `word_count` = ?, `last_updated` = NOW() WHERE `job_id` = ?";
            if ($stmt = $mysqli->prepare($sql)) {
                $stmt->bind_param("sssssii", $job_date, $client_name, $journal, $article, $proc, $word_count, $job_id);
                $stmt->execute();
                $stmt->close();
            }
        } else {
            $sql = "UPDATE `$tbl` SET `date` = ?, `client` = ?, `$jcol` = ?, `$acol` = ?, `process` = ?, `last_updated` = NOW() WHERE `job_id` = ?";
            if ($stmt = $mysqli->prepare($sql)) {
                $stmt->bind_param("sssssi", $job_date, $client_name, $journal, $article, $proc, $job_id);
                $stmt->execute();
                $stmt->close();
            }
        }
    }

    if ($stmt_ap = $mysqli->prepare("UPDATE `ap_assign` SET `date` = ?, `client` = ?, `mail_subject` = ?, `process` = ?, `articles` = ?, `last_updated` = NOW() WHERE `job_id` = ?")) {
        $stmt_ap->bind_param("sssssi", $job_date, $client_name, $mail_subject, $ap_process, $article, $job_id);
        $stmt_ap->execute();
        $stmt_ap->close();
    }

    // 2. Determine which stages are required by the updated process
    if ($source === 'ts') {
        $needs_ce = in_array($process_id, [1, 4, 5, 37], true) || $norm_proc === 'COMBINED+CE';
        $needs_le = $needs_ce;
        $needs_pag_qc = in_array($process_id, [2, 4, 5], true) || $process_name === 'Direct TS';
        $needs_ap = strpos(strtoupper($process_name), 'AP') !== false;
    } elseif ($source === 'ap') {
        $needs_ce = in_array($process_id, [1, 4, 5, 37], true) || $norm_proc === 'COMBINED+CE';
        $needs_le = $needs_ce;
        $needs_pag_qc = in_array($process_id, [2, 4, 5], true);
        $ap_related = ['AP', 'Heavy Corrections', 'Minor Corrections', 'AOP Corrections', 'AOP Date Update', 'InDesign Package', 'Bleed Mark Application', 'TOC Preparation', 'Combined PDF Creation', 'Combined Corrections', 'DOI Processing'];
        $needs_ap = in_array($process_name, $ap_related, true) || $ap_process_override !== '';
    } else {
        $needs_ce = in_array($process_id, [1, 4, 5, 37], true) || $process_name === 'Direct TS' || $process_name === 'Client-CRX' || $norm_proc === 'COMBINED+CE';
        $needs_le = $needs_ce && $process_name !== 'Direct TS' && $process_name !== 'Client-CRX';
        $needs_pag_qc = in_array($process_id, [2, 4, 5], true) || $process_name === 'Direct TS';
        $needs_ap = strpos(strtoupper($process_name), 'AP') !== false;
    }

    $stage_requirements = [
        ['table' => 'ce', 'needed' => $needs_ce, 'journal_col' => 'issue', 'article_col' => 'articles'],
        ['table' => 'le', 'needed' => $needs_le, 'journal_col' => 'issue', 'article_col' => 'articles'],
        ['table' => 'pag', 'needed' => $needs_pag_qc, 'journal_col' => 'issue', 'article_col' => 'articles'],
        ['table' => 'qc', 'needed' => $needs_pag_qc, 'journal_col' => 'journal_issue', 'article_col' => 'article'],
        ['table' => 'qc_crx', 'needed' => $needs_pag_qc, 'journal_col' => 'journal_issue', 'article_col' => 'article'],
    ];

    foreach ($stage_requirements as $st) {
        $tbl = $st['table'];
        $jcol = $st['journal_col'];
        $acol = $st['article_col'];

        $exists = false;
        if ($chk = $mysqli->prepare("SELECT 1 FROM `$tbl` WHERE `job_id` = ? LIMIT 1")) {
            $chk->bind_param("i", $job_id);
            $chk->execute();
            $chk->store_result();
            $exists = ($chk->num_rows > 0);
            $chk->close();
        }

        if ($st['needed'] && !$exists) {
            if ($ins = $mysqli->prepare("INSERT INTO `$tbl` (`job_id`, `date`, `client`, `$jcol`, `$acol`, `process`, `status`, `created_at`, `last_updated`) VALUES (?, ?, ?, ?, ?, ?, 'Need to Assign', NOW(), NOW())")) {
                $ins->bind_param("isssss", $job_id, $job_date, $client_name, $journal, $article, $process_name);
                $ins->execute();
                $ins->close();
            }
        } elseif (!$st['needed'] && $exists) {
            // Only remove if still unassigned so active/completed work is never lost
            if ($del = $mysqli->prepare("DELETE FROM `$tbl` WHERE `job_id` = ? AND `status` = 'Need to Assign'")) {
                $del->bind_param("i", $job_id);
                $del->execute();
                $del->close();
            }
        }
    }

    if ($needs_ap) {
        $ap_exists = false;
        if ($chk = $mysqli->prepare("SELECT 1 FROM `ap_assign` WHERE `job_id` = ? LIMIT 1")) {
            $chk->bind_param("i", $job_id);
            $chk->execute();
            $chk->store_result();
            $ap_exists = ($chk->num_rows > 0);
            $chk->close();
        }
        if (!$ap_exists) {
            if ($ins_ap = $mysqli->prepare("INSERT INTO `ap_assign` (`job_id`, `date`, `client`, `mail_subject`, `process`, `articles`, `process_status`, `supplements_status`, `status`, `created_at`, `last_updated`) VALUES (?, ?, ?, ?, ?, ?, 'Need to Assign', 'Need to Assign', 'In Process', NOW(), NOW())")) {
                $ins_ap->bind_param("isssss", $job_id, $job_date, $client_name, $mail_subject, $ap_process, $article);
                $ins_ap->execute();
                $ins_ap->close();
            }
        }
    }
}
