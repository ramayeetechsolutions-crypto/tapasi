<?php
// Start a session if one is not already active
if (session_status() === PHP_SESSION_NONE) {
    session_start();
    if(isset($_SESSION['uid'])) $exeid=$_SESSION['uid'];
}
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

require 'db.php';

// Auto-add separate journal and issue columns if not exists
$check_journal = $mysqli->query("SHOW COLUMNS FROM jobs LIKE 'journal'");
if ($check_journal && $check_journal->num_rows == 0) {
    $mysqli->query("ALTER TABLE jobs ADD COLUMN journal VARCHAR(255) NULL DEFAULT NULL AFTER client_id");
}
$check_issue = $mysqli->query("SHOW COLUMNS FROM jobs LIKE 'issue'");
if ($check_issue && $check_issue->num_rows == 0) {
    $mysqli->query("ALTER TABLE jobs ADD COLUMN issue VARCHAR(255) NULL DEFAULT NULL AFTER journal");
}
$check_ap_job = $mysqli->query("SHOW COLUMNS FROM ap_assign LIKE 'job_id'");
if ($check_ap_job && $check_ap_job->num_rows == 0) {
    $mysqli->query("ALTER TABLE ap_assign ADD COLUMN job_id INT(11) NULL DEFAULT NULL AFTER id");
}

function h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES);
}

function normalize_process($p){
    if(!$p) return '';
    $parts = array_map('trim', explode('+', strtoupper(str_replace(' ', '', $p))));
    sort($parts);
    return implode('+', $parts);
}

function canDoStage($empStages,$stage,$hier){
    foreach($empStages as $es){
        if(isset($hier[$es]) && in_array($stage,$hier[$es])) return true;
    }
    return false;
}

function redirect_to($params = []) {
    $url = 'jobs.php';
    if (!empty($params)) {
        $url .= '?' . http_build_query($params);
    }
    header("Location: $url");
    exit;
}

function formatDate($date, $format = 'd-m-Y') {
    if (empty($date) || $date === '0000-00-00' || $date === '0000-00-00 00:00:00') return '';
    $ts = strtotime($date);
    return $ts ? date($format, $ts) : $date;
}

$processStageMap = [
    'CE'          => ['CE','LE'],
    'CLIENT-CRX'  => ['CE'],
    'CE+COMBINED' => ['CE','LE'],
    'COMBINED+CE' => ['CE','LE'],
    'PAG'         => ['PAG','QC'],
    'TS'          => ['PAG','QC'],
    'CE+PAG'      => ['CE','LE','PAG','QC'],
    'CE+TS'       => ['CE','LE','PAG','QC'],
    'DIRECTTS'    => ['CE','PAG','QC'],
    'CE+PAG+XML'  => ['CE','LE','PAG','QC','XML'],
    'CE+XML'      => ['CE','LE','XML'],
    'PAG+XML'     => ['PAG','QC','XML'],
    'XML'         => ['XML'],
    'AP'          => ['AP'],
    'MINORCORRECTIONS' => ['AP'],
    'HEAVYCORRECTIONS' => ['AP'],
    'AOPCORRECTIONS'   => ['AP']
];

$skillHierarchy = [
    'CE'  => ['CE','LE'],
    'PAG' => ['PAG','QC'],
    'XML' => ['XML'],
];

// Get ID from URL for mail subject
$mail_subject="";
$mail_id = (int)($_GET['mail_id'] ?? 0);
$editMailSubject = null;
if ($mail_id > 0) {
    $stmt = $mysqli->prepare("SELECT * FROM mail_subject_master WHERE mail_id = ?");
    $stmt->bind_param("i", $mail_id);
    $stmt->execute();
    $editMailSubject = $stmt->get_result()->fetch_assoc();
    $mail_subject=$editMailSubject['mail_subject'];
    $stmt->close();
}

$logged_user = $_SESSION['username'] ?? '';
$role_name = $_SESSION['role_name'] ?? '';
$can_delete_job = in_array(basename(__DIR__), ['Team_Lead', 'SubTL'], true)
    || strtoupper(trim((string)$logged_user)) === 'TPS032'
    || in_array(strtolower(trim((string)$role_name)), ['tl', 'team lead', 'team_lead', 'subtl', 'sub tl', 'sub_tl', 'sub-tl'], true);

$search_client = trim($_GET['search_client'] ?? '');
$sort = $_GET['sort'] ?? 'job_date';
$dir = strtoupper($_GET['dir'] ?? 'DESC');
if (!in_array($dir, ['ASC', 'DESC'], true)) $dir = 'DESC';

$allowed_sorts = ['job_date', 'client_name', 'article', 'due_date'];
if (!in_array($sort, $allowed_sorts, true)) $sort = 'job_date';

$default_due_date = date('Y-m-d H:i:s', strtotime('+5 days'));

// Ensure required processes exist in job_master and only show CE, CE+TS, AP, TS, Direct TS, Combined + CE
@$mysqli->query("UPDATE job_master SET job_name = 'Combined + CE' WHERE job_name = 'Combined File'");
$required_processes = ['CE', 'CE+TS', 'AP', 'TS', 'Direct TS', 'Combined + CE', 'Client-CRX'];
foreach ($required_processes as $req_proc) {
    $chk_p = $mysqli->prepare("SELECT job_id FROM job_master WHERE job_name = ? LIMIT 1");
    if ($chk_p) {
        $chk_p->bind_param("s", $req_proc);
        $chk_p->execute();
        $res_p = $chk_p->get_result();
        $exists_p = $res_p && $res_p->num_rows > 0;
        $chk_p->close();
        if (!$exists_p) {
            $ins_p = $mysqli->prepare("INSERT INTO job_master (job_name, status) VALUES (?, 'Active')");
            if ($ins_p) {
                $ins_p->bind_param("s", $req_proc);
                $ins_p->execute();
                $ins_p->close();
            }
        }
    }
}

$all_processes = [];
$res = $mysqli->query("SELECT job_id, job_name FROM job_master WHERE status='Active' AND job_name IN ('CE', 'CE+TS', 'AP', 'TS', 'Direct TS', 'Combined + CE', 'Client-CRX') ORDER BY FIELD(job_name, 'CE', 'CE+TS', 'AP', 'TS', 'Direct TS', 'Combined + CE', 'Client-CRX')");
if (!$res) die('Error loading processes: ' . $mysqli->error);
while ($r = $res->fetch_assoc()) $all_processes[$r['job_id']] = $r['job_name'];

// Ensure client_team column exists on client_master
$chk_ct = $mysqli->query("SHOW COLUMNS FROM `client_master` LIKE 'client_team'");
if ($chk_ct && $chk_ct->num_rows === 0) {
    $mysqli->query("ALTER TABLE `client_master` ADD COLUMN `client_team` VARCHAR(20) NOT NULL DEFAULT 'Common' AFTER `team_client_name`");
}
$chk_js = $mysqli->query("SHOW COLUMNS FROM `jobs` LIKE 'job_source'");
if ($chk_js && $chk_js->num_rows === 0) {
    $mysqli->query("ALTER TABLE `jobs` ADD COLUMN `job_source` VARCHAR(20) NOT NULL DEFAULT 'CE'");
}

// Ensure 'Sample' client exists in client_master
$chk_sample = $mysqli->query("SELECT client_id FROM client_master WHERE LOWER(TRIM(client_name)) = 'sample' OR LOWER(TRIM(team_client_name)) = 'sample' LIMIT 1");
if ($chk_sample && $chk_sample->num_rows === 0) {
    $mysqli->query("INSERT INTO client_master (client_name, team_client_name, client_team, status) VALUES ('Sample', 'Sample', 'Common', 'Active')");
}

// Get UQ, Common & UQ & XML clients
$clients_res = $mysqli->query("SELECT client_id, client_name, team_client_name FROM client_master WHERE status IN ('Active', 'Passive') AND COALESCE(NULLIF(client_team, ''), 'Common') IN ('UQ', 'Common', 'UQ & XML') ORDER BY client_name");
if (!$clients_res) die('Error fetching clients: ' . $mysqli->error);

// Load all active employees
$employees = [];
$st = $mysqli->prepare("SELECT employee_id, employee_username, employee_name, user_role_id, COALESCE(jm.job_name, em.process) AS process
                        FROM employee_master em
                        LEFT JOIN job_master jm ON em.process = jm.job_id
                        WHERE em.status='Active'");
if ($st) {
    $st->execute();
    $resEmps = $st->get_result();
    while ($e = $resEmps->fetch_assoc()) {
        $procNorm = normalize_process($e['process']);
        $stages = array_filter(explode('+', $procNorm));
        $e['label'] = $e['employee_name'] . ' (' . $e['process'] . ')';
        $e['stages'] = $stages;
        $employees[] = $e;
    }
    $st->close();
}

// --- Handle POST requests ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $job_id = (int)($_POST['job_id'] ?? 0);
    $job_date = $_POST['job_date'] ?: date('Y-m-d');
    $client_id = (int)($_POST['client_id'] ?? 0);
    $journal = trim($_POST['journal_issue'] ?? '');
    $journal_name = $journal;
    $issue_name = '';
    $mail_subject = trim($_POST['mail_subject'] ?? '');
    $notes = trim($_POST['notes'] ?? '');
    $queries = trim($_POST['queries'] ?? '');
    $due_date = !empty($_POST['due_date']) ? $_POST['due_date'] : $default_due_date;
    
    if (!empty($due_date) && !empty($job_date)) {
        if (substr($due_date, 0, 10) < substr($job_date, 0, 10)) {
            redirect_to(['msg' => 'Due date cannot be before Job date', 'type' => 'danger']);
        }
    }
    
    if ($action === 'add') {
        // Validation
        if (!$client_id || !$journal) {
            redirect_to(['msg' => 'Please fill all required fields', 'type' => 'danger']);
        }
        
        // Get the COMMON process ID
        $process_id = (int)($_POST['process_id'] ?? 0);
        if ($process_id <= 0) {
            redirect_to(['msg' => 'Please select a valid process', 'type' => 'danger']);
        }
        
        // Get articles and word counts from separate textareas
        $articles_data = [];
        
        if (isset($_POST['articles_textarea']) && !empty(trim($_POST['articles_textarea']))) {
            $raw_articles = trim($_POST['articles_textarea']);
            $articles = array_filter(array_map('trim', explode("\n", $raw_articles)), 'strlen');
            
            // Get word counts if provided
            $word_counts = [];
            if (isset($_POST['wordcount_textarea']) && !empty(trim($_POST['wordcount_textarea']))) {
                $raw_wordcounts = trim($_POST['wordcount_textarea']);
                $word_counts = array_filter(array_map('trim', explode("\n", $raw_wordcounts)), 'strlen');
            }
            if (empty($word_counts)) {
                redirect_to(['msg' => 'Word count is required for each article', 'type' => 'danger']);
            }
            
            // Combine articles with their word counts
            foreach ($articles as $index => $article) {
                $word_count = isset($word_counts[$index]) ? (int)$word_counts[$index] : 0;
                $articles_data[] = [
                    'article' => $article,
                    'word_count' => $word_count
                ];
            }
        } elseif (isset($_POST['article_individual']) && is_array($_POST['article_individual'])) {
            // Method 2: From individual fields with per-article word counts
            $article_individuals = array_map('trim', $_POST['article_individual']);
            $article_word_counts = isset($_POST['article_word_count']) ? $_POST['article_word_count'] : [];
            
            foreach ($article_individuals as $index => $article) {
                if (!empty($article)) {
                    $articles_data[] = [
                        'article' => $article,
                        'word_count' => isset($article_word_counts[$index]) ? (int)$article_word_counts[$index] : 0
                    ];
                }
            }
        } else {
            redirect_to(['msg' => 'Please enter at least one article', 'type' => 'danger']);
        }
        
        if (empty($articles_data)) {
            redirect_to(['msg' => 'No valid articles provided', 'type' => 'danger']);
        }
        
        // Get assigned_to from session (this remains for workflow)
        $uid = $_SESSION['uid'] ?? 0;
        $assigned_to = '';
        
        $sql = "SELECT employee_name, reporting_manager FROM employee_master WHERE employee_id = ?";
        $stmt = $mysqli->prepare($sql);
        if (!$stmt) die("Error preparing: " . $mysqli->error);
        $stmt->bind_param("i", $uid);
        $stmt->execute();
        $res = $stmt->get_result();
        
        if ($row = $res->fetch_assoc()) {
            $assigned_to = !empty($row['reporting_manager']) ? $row['reporting_manager'] : $row['employee_name']; // Assign to current user / TL
        }
        $stmt->close();
        
        // Process each article (with SAME process for all)
        $success_count = 0;
        $errors = [];
        
        foreach ($articles_data as $article_data) {
            $article = $article_data['article'];
            $word_count = $article_data['word_count'];
            
            // Check for duplicates for each article
            $checkSql = "SELECT COUNT(*) FROM jobs WHERE journal_issue = ? AND article = ?";
            $stmtC = $mysqli->prepare($checkSql);
            if (!$stmtC) die('Error preparing uniqueness check: ' . $mysqli->error);
            $stmtC->bind_param('ss', $journal, $article);
            $stmtC->execute();
            $stmtC->bind_result($dupCount);
            $stmtC->fetch();
            $stmtC->close();
            
            if ($dupCount > 0) {
                $errors[] = "Journal '{$journal}' and Article '{$article}' combination already exists.";
                continue;
            }
            
            // Insert job
            $stmt = $mysqli->prepare("
                INSERT INTO jobs (
                    job_date, client_id, journal, issue, journal_issue, mail_subject, article, process_id,
                    assigned_to, assigned_ce, assigned_le, assigned_pag,
                    assigned_qc, assigned_xml, due_date, due_date_ce,
                    due_date_le, due_date_pag, due_date_qc,
                    notes, queries, word_count
                )
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            if (!$stmt) {
                $errors[] = 'Error preparing jobs insert: ' . $mysqli->error;
                continue;
            }

            // Set default values for assigned stages
            $assigned_ce = null;
            $assigned_le = null;
            $assigned_pag = null;
            $assigned_qc = null;
            $assigned_xml = null;
            $due_date_ce = date('Y-m-d H:i:s', strtotime('+1 days'));
            $due_date_le = date('Y-m-d H:i:s', strtotime('+2 days'));
            $due_date_pag = date('Y-m-d H:i:s', strtotime('+3 days'));
            $due_date_qc = date('Y-m-d H:i:s', strtotime('+4 days'));
            $assigned_to_tm = ''; // Empty as removed

            $stmt->bind_param(
                'sisssssisssssssssssssi',
                $job_date,
                $client_id,
                $journal_name,
                $issue_name,
                $journal,
                $mail_subject,
                $article,
                $process_id,
                $assigned_to,
                $assigned_ce,
                $assigned_le,
                $assigned_pag,
                $assigned_qc,
                $assigned_xml,
                $due_date,
                $due_date_ce,
                $due_date_le,
                $due_date_pag,
                $due_date_qc,
                $notes,
                $queries,
                $word_count
            );

            if ($stmt->execute()) {
                $new_job_id = $mysqli->insert_id;
                $success_count++;
                
                // Get client name
                $client_name = '';
                $stmt2 = $mysqli->prepare("SELECT client_name FROM client_master WHERE client_id = ?");
                $stmt2->bind_param("i", $client_id);
                $stmt2->execute();
                $stmt2->bind_result($client_name);
                $stmt2->fetch();
                $stmt2->close();

                // Get process name
                $process_name = '';
                $stmt3 = $mysqli->prepare("SELECT job_name FROM job_master WHERE job_id = ?");
                $stmt3->bind_param("i", $process_id);
                $stmt3->execute();
                $stmt3->bind_result($process_name);
                $stmt3->fetch();
                $stmt3->close();

                // Insert into respective tables based on process
                if (in_array($process_id, [1, 4, 5, 37]) || $process_name === 'Direct TS' || $process_name === 'Client-CRX' || strtoupper(str_replace(' ', '', $process_name)) === 'COMBINED+CE') {
                    // CE
                    $stmt4 = $mysqli->prepare("
                        INSERT INTO ce (job_id, date, client, issue, articles, process, status, created_at, last_updated)
                        VALUES (?, ?, ?, ?, ?, ?, 'Need to Assign', NOW(), NOW())
                    ");
                    $stmt4->bind_param("isssss", $new_job_id, $job_date, $client_name, $journal, $article, $process_name);
                    $stmt4->execute();
                    $stmt4->close();

                    if ($process_name !== 'Direct TS' && $process_name !== 'Client-CRX') {
                        // LE (Direct TS and Client-CRX skip LE)
                        $stmt5 = $mysqli->prepare("
                            INSERT INTO le (job_id, date, client, issue, articles, process, status, created_at, last_updated)
                            VALUES (?, ?, ?, ?, ?, ?, 'Need to Assign', NOW(), NOW())
                        ");
                        $stmt5->bind_param("isssss", $new_job_id, $job_date, $client_name, $journal, $article, $process_name);
                        $stmt5->execute();
                        $stmt5->close();
                    }
                }

                if (in_array($process_id, [2, 4, 5]) || $process_name === 'Direct TS') {
                    // PAG
                    $stmt6 = $mysqli->prepare("
                        INSERT INTO pag (job_id, date, client, issue, articles, process, status, created_at, last_updated)
                        VALUES (?, ?, ?, ?, ?, ?, 'Need to Assign', NOW(), NOW())
                    ");
                    $stmt6->bind_param("isssss", $new_job_id, $job_date, $client_name, $journal, $article, $process_name);
                    $stmt6->execute();
                    $stmt6->close();

                    // QC
                    $stmt7 = $mysqli->prepare("
                        INSERT INTO qc 
                        (job_id, date, client, journal_issue, article, process, status, created_at, last_updated)
                        VALUES (?, ?, ?, ?, ?, ?, 'Need to Assign', NOW(), NOW())
                    ");
                    $stmt7->bind_param("isssss", $new_job_id, $job_date, $client_name, $journal, $article, $process_name);
                    $stmt7->execute();
                    $stmt7->close();

                    // --- AUTO-CREATE QC_CRX TABLE IF NOT EXISTS ---
$mysqli->query("CREATE TABLE IF NOT EXISTS `qc_crx` (
  `id` int NOT NULL AUTO_INCREMENT,
  `job_id` int DEFAULT NULL,
  `date` date DEFAULT NULL,
  `client` varchar(255) DEFAULT NULL,
  `journal_issue` varchar(255) DEFAULT NULL,
  `article` varchar(255) DEFAULT NULL,
  `process` varchar(100) DEFAULT NULL,
  `status` varchar(50) DEFAULT 'Need to Assign',
  `assigned_to_qc` varchar(50) DEFAULT NULL,
  `qc_start_time` time DEFAULT NULL,
  `qc_end_time` time DEFAULT NULL,
  `qc_date` datetime DEFAULT NULL,
  `rtat` int DEFAULT 0,
  `atat` int DEFAULT 0,
  `path` varchar(500) DEFAULT NULL,
  `priority` varchar(50) DEFAULT NULL,
  `dispatch_date` date DEFAULT NULL,
  `upload_by` varchar(50) DEFAULT NULL,
  `done_by` varchar(50) DEFAULT NULL,
  `qc_crx_stage` varchar(50) DEFAULT NULL,
  `pag_crx_stage` varchar(50) DEFAULT NULL,
  `pag_crx_assigned_to` varchar(50) DEFAULT NULL,
  `pag_crx_start_time` time DEFAULT NULL,
  `pag_crx_end_time` time DEFAULT NULL,
  `img_tab_stage` varchar(50) DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `last_updated` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_job_id` (`job_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

                    // QC_CRX
                    $stmt_crx = $mysqli->prepare("
                        INSERT INTO qc_crx 
                        (job_id, date, client, journal_issue, article, process, status, created_at, last_updated)
                        VALUES (?, ?, ?, ?, ?, ?, 'Need to Assign', NOW(), NOW())
                    ");
                    if ($stmt_crx) {
                        $stmt_crx->bind_param("isssss", $new_job_id, $job_date, $client_name, $journal, $article, $process_name);
                        $stmt_crx->execute();
                        $stmt_crx->close();
                    }
                }
                // --- ADD THIS NEW BLOCK FOR AP PROCESS ---
                if (strpos(strtoupper($process_name), 'AP') !== false) {
                    // Ensure job_id column exists in ap_assign table
                    $check_job_id = $mysqli->query("SHOW COLUMNS FROM ap_assign LIKE 'job_id'");
                    if ($check_job_id && $check_job_id->num_rows == 0) {
                        $mysqli->query("ALTER TABLE ap_assign ADD COLUMN job_id INT NULL DEFAULT NULL AFTER id");
                    }
                    
                    $stmt_ap = $mysqli->prepare("
                        INSERT INTO ap_assign 
                        (job_id, date, client, mail_subject, process, articles, process_status, supplements_status, status, created_at, last_updated) 
                        VALUES (?, ?, ?, ?, ?, ?, 'Need to Assign', 'Need to Assign', 'In Process', NOW(), NOW())
                    ");
                    if ($stmt_ap) {
                        $stmt_ap->bind_param("isssss", $new_job_id, $job_date, $client_name, $mail_subject, $process_name, $article);
                        $stmt_ap->execute();
                        $stmt_ap->close();
                    }
                }
            } else {
                $errors[] = "Failed to insert article '{$article}': " . $stmt->error;
            }
            $stmt->close();
        }

        // Prepare response message
        if ($success_count > 0) {
            $msg = $success_count . ' job(s) added successfully';
            $type = 'success';
            
            if (!empty($errors)) {
                $msg .= ' (' . count($errors) . ' skipped due to errors)';
            }
        } else {
            $msg = 'No jobs were added. ' . implode(' ', array_slice($errors, 0, 3));
            $type = 'danger';
        }
        
        $from_mail_id = (int)($_POST['from_mail_id'] ?? 0);
        if ($success_count > 0 && $from_mail_id > 0) {
            $upd_ms = $mysqli->prepare("UPDATE mail_subject_master SET status = 'Assigned', last_updated = NOW() WHERE mail_id = ?");
            if ($upd_ms) {
                $upd_ms->bind_param("i", $from_mail_id);
                $upd_ms->execute();
                $upd_ms->close();
            }
            header("Location: mail_subject_master.php?" . http_build_query(['msg' => $msg, 'type' => $type]));
            exit;
        }
        redirect_to(['msg' => $msg, 'type' => $type]);
    }
    elseif ($action === 'edit') {
        // Edit logic for single article
        $article = isset($_POST['article']) ? trim($_POST['article']) : '';
        $process_id = (int)($_POST['process_id'] ?? 0);
        $word_count = (int)($_POST['word_count'] ?? 0);
        
        if (!$article || !$process_id) {
            redirect_to(['msg' => 'Article and Process are required', 'type' => 'danger']);
        }
        if ($word_count <= 0) {
            redirect_to(['msg' => 'Word count is required and must be greater than 0', 'type' => 'danger']);
        }

        // Check for duplicates excluding current job
        $checkSql = "SELECT COUNT(*) FROM jobs WHERE journal_issue = ? AND article = ? AND job_id != ?";
        $stmtC = $mysqli->prepare($checkSql);
        if (!$stmtC) die('Error preparing uniqueness check: ' . $mysqli->error);
        $stmtC->bind_param('ssi', $journal, $article, $job_id);
        $stmtC->execute();
        $stmtC->bind_result($dupCount);
        $stmtC->fetch();
        $stmtC->close();
        
        if ($dupCount > 0) {
            redirect_to(['msg' => 'Journal and Article combination already exists.', 'type' => 'danger']);
        }

        // Update the job record
        $stmt = $mysqli->prepare("UPDATE jobs SET job_date=?, client_id=?, journal=?, issue=?, journal_issue=?, mail_subject=?, article=?, process_id=?, due_date=?, notes=?, queries=?, word_count=? WHERE job_id=?");
        if (!$stmt) die('Error preparing update: ' . $mysqli->error);
        $stmt->bind_param('sisssssisssii', $job_date, $client_id, $journal_name, $issue_name, $journal, $mail_subject, $article, $process_id, $due_date, $notes, $queries, $word_count, $job_id);
        if (!$stmt->execute()) {
            die('Update failed: ' . $stmt->error);
        }
        $stmt->close();

        require_once __DIR__ . '/../includes/sync_job_stages.php';
        tapasi_sync_job_stages($mysqli, (int)$job_id, $job_date, (int)$client_id, $journal, $article, $process_id, $mail_subject, $word_count, '', 'jobs');
        
        redirect_to(['msg' => 'Job updated successfully', 'type' => 'success']);
    } 
    elseif ($action === 'delete') {
        if (!$can_delete_job) {
            redirect_to(['msg' => 'Delete is not permitted for your login', 'type' => 'danger']);
        }
        // Cascade delete related records across all assigning and stage tables
        $tables_to_clean = [
            'ce',
            'le',
            'pag',
            'qc',
            'qc_crx',
            'ap_assign',
            'wk_cs',
            'wk_le',
            'wk_ts',
            'unique_xml_jobs',
            'job_uploads',
            'job_uploads_qc',
            'job_uploads_xml',
            'job_time_tracking',
            'jobs'
        ];
        
        foreach ($tables_to_clean as $tbl) {
            $del_stmt = $mysqli->prepare("DELETE FROM `$tbl` WHERE `job_id` = ?");
            if ($del_stmt) {
                $del_stmt->bind_param('i', $job_id);
                $del_stmt->execute();
                $del_stmt->close();
            }
        }
        
        redirect_to(['msg' => 'Job and all related stage assignments deleted', 'type' => 'warning']);
    }
}

// --- Main query to fetch job list ---
// --- Main query to fetch job list ---
$where_clauses = [];
$params = [];
$types = '';

// ADDED FIX: Hide XML Team & AP Team jobs from this view
$ap_exclude = "'Heavy Corrections', 'Minor Corrections', 'AOP Corrections', 'AOP Date Update', 'InDesign Package', 'Bleed Mark Application', 'TOC Preparation', 'Combined PDF Creation', 'Combined Corrections', 'DOI Processing', 'AP'";
$where_clauses[] = "p.job_name != 'XML' AND p.job_name NOT IN ($ap_exclude)";
$where_clauses[] = "COALESCE(NULLIF(TRIM(j.job_source), ''), 'CE') != 'TS'";

if (!empty($search_client)) {
    $where_clauses[] = "(c.client_name LIKE ? OR c.team_client_name LIKE ?)";
    $params[] = "%$search_client%";
    $params[] = "%$search_client%";
    $types .= 'ss';
}

$where_sql = '';
if ($where_clauses) {
    $where_sql = 'WHERE ' . implode(' AND ', $where_clauses);
}

$sql = "SELECT j.job_id, j.job_date, j.journal, j.issue, j.journal_issue, j.mail_subject, j.article, 
               j.assigned_to, j.notes, j.queries, j.word_count,
               j.assigned_ce, j.assigned_le, j.assigned_pag, j.assigned_qc, j.assigned_xml, 
               j.due_date, j.process_id, c.client_name, c.team_client_name, p.job_name,
               ce.status AS ce_status, le.status AS le_status, 
               pag.status AS pag_status, qc.status AS qc_status,
               ap.process_member AS assigned_ap, ap.process_status AS ap_status,
               CASE 
                   WHEN p.job_name = 'Client-CRX' THEN
                       CASE
                           WHEN ce.status IN ('Completed', 'Done') THEN 'Completed'
                           WHEN j.assigned_ce IS NOT NULL OR ce.status = 'In Progress' THEN 'In Progress'
                           ELSE 'Pending'
                       END
                   WHEN p.job_name IN ('CE', 'Combined + CE') THEN 
                       CASE 
                           WHEN j.assigned_ce IS NULL AND j.assigned_le IS NULL THEN 'Pending'
                           WHEN j.assigned_le IS NULL THEN 'In Progress' 
                           WHEN j.assigned_ce IS NOT NULL AND j.assigned_le IS NOT NULL THEN 'Completed'
                           ELSE 'In Progress'
                       END
                   WHEN p.job_name IN ('PAG', 'TS') THEN 
                       CASE 
                           WHEN j.assigned_pag IS NULL AND j.assigned_qc IS NULL THEN 'Pending'
                           WHEN j.assigned_qc IS NULL THEN 'In Progress'
                           WHEN j.assigned_pag IS NOT NULL AND j.assigned_qc IS NOT NULL THEN 'Completed'
                           ELSE 'In Progress'
                       END
                   WHEN p.job_name = 'XML' THEN 
                       CASE 
                           WHEN j.assigned_xml IS NULL THEN 'Pending'
                           WHEN j.assigned_xml IS NOT NULL THEN 'Completed'
                           ELSE 'Pending'
                       END
                   WHEN p.job_name = 'Direct TS' THEN 
                       CASE 
                           WHEN j.assigned_ce IS NULL AND j.assigned_pag IS NULL AND j.assigned_qc IS NULL THEN 'Pending'
                           WHEN j.assigned_ce IS NOT NULL AND j.assigned_pag IS NOT NULL AND j.assigned_qc IS NOT NULL THEN 'Completed'
                           ELSE 'In Progress'
                       END
                   WHEN p.job_name IN ('CE+PAG', 'CE+TS', 'CE+PAG+XML') THEN 
                       CASE 
                           WHEN j.assigned_ce IS NULL AND j.assigned_le IS NULL AND j.assigned_pag IS NULL AND j.assigned_qc IS NULL THEN 'Pending'
                           WHEN j.assigned_ce IS NOT NULL AND j.assigned_le IS NOT NULL AND j.assigned_pag IS NOT NULL AND j.assigned_qc IS NOT NULL THEN 'Completed'
                           ELSE 'In Progress'
                       END
                   WHEN p.job_name IN ('CE+XML', 'PAG+XML') THEN 
                       CASE 
                           WHEN (j.assigned_ce IS NULL AND j.assigned_le IS NULL AND j.assigned_xml IS NULL) OR 
                                (j.assigned_pag IS NULL AND j.assigned_qc IS NULL AND j.assigned_xml IS NULL) THEN 'Pending'
                           WHEN (j.assigned_ce IS NOT NULL AND j.assigned_le IS NOT NULL AND j.assigned_xml IS NOT NULL) OR 
                                (j.assigned_pag IS NOT NULL AND j.assigned_qc IS NOT NULL AND j.assigned_xml IS NOT NULL) THEN 'Completed'
                           ELSE 'In Progress'
                       END
                   WHEN p.job_name = 'AP' OR p.job_name LIKE '%Corrections%' THEN
                       CASE
                           WHEN ap.process_member IS NULL OR ap.process_member = '' THEN 'Pending'
                           WHEN ap.process_status = 'Completed' THEN 'Completed'
                           ELSE 'In Progress'
                       END
                   ELSE 'Pending'
               END as status
        FROM jobs j
        JOIN client_master c ON j.client_id = c.client_id
        JOIN job_master p ON j.process_id = p.job_id
        LEFT JOIN ce ON j.job_id = ce.job_id
        LEFT JOIN le ON j.job_id = le.job_id
        LEFT JOIN pag ON j.job_id = pag.job_id
        LEFT JOIN qc ON j.job_id = qc.job_id
        LEFT JOIN ap_assign ap ON j.job_id = ap.job_id
        $where_sql
        ORDER BY " . ($sort === 'job_date' ? "j.job_date $dir, j.job_id $dir" : "$sort $dir, j.job_date DESC, j.job_id DESC");

if ($where_sql && $types) {
    $stmt = $mysqli->prepare($sql);
    if (!$stmt) die('Error preparing jobs query: ' . $mysqli->error);
    $stmt->bind_param($types, ...$params);
    $stmt->execute();
    $jobs_res = $stmt->get_result();
    $stmt->close();
} else {
    $jobs_res = $mysqli->query($sql);
    if (!$jobs_res) die('Error executing jobs query: ' . $mysqli->error);
}

// Check for edit mode
$mode = $_GET['mode'] ?? '';
$edit_id = (int)($_GET['id'] ?? 0);
$edit_job = null;

if ($mode === 'edit' && $edit_id > 0) {
    $stmt = $mysqli->prepare("SELECT * FROM jobs WHERE job_id = ? LIMIT 1");
    if (!$stmt) die('Error preparing edit query: ' . $mysqli->error);
    $stmt->bind_param('i', $edit_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $edit_job = $result->fetch_assoc();
    $stmt->close();
}
require 'header.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manage Jobs</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet" />
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet" />
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <!-- Global Tapasi Stylesheet -->
    <link rel="stylesheet" href="../custom_style.css?v=<?= file_exists(__DIR__ . '/../custom_style.css') ? filemtime(__DIR__ . '/../custom_style.css') : 1 ?>">
    <style>
        * {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
        }
        
        body {
            background-color: #f8fafc;
        }
        
        /* Header Styles */
        .page-header {
            background-color: #6c757d !important;
            background: #6c757d !important;
            color: #ffffff !important;
            border-radius: 12px;
            padding: 12px 20px !important;
            margin-bottom: 20px !important;
            box-shadow: 0 2px 8px rgba(0,0,0,0.08);
        }
        
        /* Form Card Styles (for Add/Edit mode) */
        .form-card {
            background: white;
            border-radius: 12px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.05);
            border: 1px solid #e2e8f0;
            overflow: hidden;
            margin-bottom: 1rem;
        }
        
        .form-card-header {
            background-color: #6c757d !important; /* Ash color matching navbar */
            padding: 0.75rem 1.25rem;
            color: white !important;
        }
        
        .form-card-header h3 {
            margin: 0;
            font-weight: 600;
            font-size: 1rem;
            letter-spacing: 0.025em;
        }
        
        .form-card-header p {
            margin: 0;
            opacity: 0.9;
            font-size: 0.75rem;
        }
        
        .form-card-body {
            padding: 1rem;
        }
        
        .form-section {
            background: #f8fafc;
            border-radius: 8px;
            padding: 0.75rem;
            margin-bottom: 0.75rem;
            border: 1px solid #e2e8f0;
        }
        
        .form-section-title {
            font-size: 0.85rem;
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 0.5rem;
            display: flex;
            align-items: center;
            gap: 0.25rem;
        }
        
        .form-section-title i {
            color: #667eea;
            font-size: 0.9rem;
        }
        
        .form-label {
            font-weight: 500;
            color: #334155;
            margin-bottom: 0.125rem;
            font-size: 0.75rem;
        }
        
        .form-control, .form-select {
            border: 1.5px solid #e2e8f0;
            border-radius: 8px;
            padding: 0.3rem 0.5rem;
            font-size: 0.85rem;
            transition: all 0.15s ease;
            background-color: white;
            height: auto;
            min-height: 32px;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 2px rgba(102, 126, 234, 0.1);
            outline: none;
        }
        
        textarea.form-control {
            resize: vertical;
            min-height: 80px;
            font-size: 0.8rem;
        }
        
        .input-group-text {
            background-color: #f1f5f9;
            border: 1.5px solid #e2e8f0;
            border-radius: 8px;
            color: #475569;
            font-weight: 500;
            padding: 0.3rem 0.5rem;
            font-size: 0.8rem;
        }
        
        .btn-primary {
            background-color: #0d6efd; /* Standard Blue */
            border: none;
            border-radius: 8px;
            padding: 0.4rem 1rem;
            font-weight: 500;
            font-size: 0.85rem;
            letter-spacing: 0.025em;
            box-shadow: 0 2px 4px rgba(13, 110, 253, 0.3);
            transition: all 0.15s ease;
            color: white;
        }
        
        .btn-primary:hover {
            background-color: #0b5ed7; /* Darker Blue on hover */
            transform: translateY(-1px);
            box-shadow: 0 3px 6px rgba(13, 110, 253, 0.4);
            color: white;
        }
        
        .btn-outline-secondary {
            border: 1.5px solid #e2e8f0;
            border-radius: 8px;
            padding: 0.4rem 1rem;
            font-weight: 500;
            font-size: 0.85rem;
            color: #475569;
            background: white;
        }
        
        .btn-outline-secondary:hover {
            background: #f1f5f9;
            border-color: #cbd5e1;
            color: #1e293b;
        }
        
        .btn-outline-primary {
            border: 1.5px dashed #667eea;
            color: #667eea;
            border-radius: 8px;
            padding: 0.3rem 0.75rem;
            font-weight: 500;
            font-size: 0.8rem;
            background: white;
        }
        
        .btn-outline-primary:hover {
            background: #f0f3ff;
            border-color: #667eea;
        }
        
        .btn-outline-danger {
            border: 1.5px solid #fecaca;
            color: #dc2626;
            border-radius: 8px;
            padding: 0.3rem 0.75rem;
            font-size: 0.8rem;
            background: white;
        }
        
        .btn-outline-danger:hover {
            background: #fee2e2;
            border-color: #f87171;
        }
        
        .method-toggle {
            background: white;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 0.5rem 0.75rem;
            margin-bottom: 0.75rem;
        }
        
        .method-toggle .form-check {
            margin-right: 1.5rem;
        }
        
        .method-toggle .form-check-input {
            border: 2px solid #cbd5e1;
            cursor: pointer;
            margin-top: 2px;
        }
        
        .method-toggle .form-check-input:checked {
            background-color: #667eea;
            border-color: #667eea;
        }
        
        .method-toggle .form-check-label {
            font-weight: 500;
            color: #334155;
            cursor: pointer;
            font-size: 0.8rem;
        }
        
        .info-box {
            background: #f0f9ff;
            border: 1px solid #bae6fd;
            border-radius: 8px;
            padding: 0.4rem 0.75rem;
            font-size: 0.75rem;
            color: #0369a1;
            margin-top: 0.5rem;
        }
        
        .info-box i {
            margin-right: 0.25rem;
            color: #0284c7;
            font-size: 0.75rem;
        }
        
        .required-asterisk {
            color: #dc2626;
            margin-left: 2px;
        }
        
        .badge-soft {
            background: #f1f5f9;
            color: #475569;
            font-weight: 500;
            padding: 0.125rem 0.5rem;
            border-radius: 9999px;
            font-size: 0.7rem;
        }
        
        .article-card {
            background: white;
            border: 1px solid #e2e8f0;
            border-radius: 8px;
            padding: 0.5rem;
            margin-bottom: 0.5rem;
        }
        
        .dual-textarea-container {
            display: flex;
            gap: 0.75rem;
        }
        
        .textarea-wrapper {
            flex: 1;
            background: white;
            border-radius: 8px;
            padding: 0.5rem;
            border: 1px solid #e2e8f0;
        }
        
        .textarea-wrapper h6 {
            font-size: 0.75rem;
            font-weight: 600;
            color: #1e293b;
            margin-bottom: 0.25rem;
            display: flex;
            align-items: center;
            gap: 0.25rem;
        }
        
        .textarea-wrapper h6 i {
            color: #667eea;
            font-size: 0.8rem;
        }
        
        .textarea-wrapper textarea {
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 0.4rem;
            font-size: 0.8rem;
            line-height: 1.4;
            background: #f8fafc;
            min-height: 80px;
        }
        
        .action-buttons {
            display: flex;
            gap: 0.5rem;
            margin-top: 0.75rem;
            padding-top: 0.75rem;
            border-top: 1px solid #e2e8f0;
        }
        
        /* Grid/Table Styles */
        .grid-header {
            background: white;
            border-radius: 12px;
            padding: 1rem;
            margin-bottom: 1rem;
            border: 1px solid #e2e8f0;
            box-shadow: 0 2px 4px rgba(0,0,0,0.02);
        }
        
        .table-container {
            background: white;
            border-radius: 12px;
            border: 1px solid #e2e8f0;
            overflow: hidden;
            box-shadow: 0 2px 4px rgba(0,0,0,0.02);
        }
        
        .table {
            margin-bottom: 0;
        }
        
        .table {
            border-collapse: separate !important;
            border-spacing: 0 !important;
        }
        .table th,
        .table thead th {
            background-color: #5e6b77 !important;
            font-weight: 600;
            font-size: 12.5px;
            text-transform: uppercase;
            letter-spacing: 0.025em;
            color: #ffffff !important;
            padding: 8px 10px;
            border-top: 1px solid #dee2e6 !important;
            border-bottom: 1px solid #dee2e6 !important;
            border-right: 1px solid #dee2e6 !important;
            border-left: none !important;
            white-space: nowrap;
            text-align: center;
            vertical-align: middle;
            box-shadow: none !important;
        }
        .table th:first-child,
        .table thead th:first-child {
            border-left: 1px solid #dee2e6 !important;
        }
        
        .table td,
        .table tbody td {
            padding: 6px 10px;
            font-size: 12.5px;
            color: #334155;
            vertical-align: middle;
            border-top: none !important;
            border-bottom: 1px solid #dee2e6 !important;
            border-right: 1px solid #dee2e6 !important;
            border-left: none !important;
            text-align: center;
            white-space: nowrap;
        }
        .table td:first-child,
        .table tbody td:first-child {
            border-left: 1px solid #dee2e6 !important;
        }

        .table th.sticky-assign-col-last,
        .table thead th.sticky-assign-col-last,
        .table td.sticky-assign-col-last,
        .table tbody td.sticky-assign-col-last,
        .sticky-assign-col-last {
            border-right: 1px solid #dee2e6 !important;
        }
        
        .table> :not(caption)>*>*,
        .table-striped>tbody>tr:nth-of-type(odd)>*,
        .table-striped>tbody>tr:nth-of-type(even)>* {
            --bs-table-accent-bg: transparent !important;
            box-shadow: none !important;
        }

        /* Visible Zebra Striping matching xml/xml_unique_start.php (White and Light Ash) */
        .table tbody tr:nth-child(even) td {
            background-color: #f2f4f6 !important;
        }
        
        .table tbody tr:nth-child(odd) td {
            background-color: #ffffff !important;
        }
        
        .table tbody tr:hover td {
            background-color: #c4cbd3 !important;
            cursor: pointer;
            transition: background-color 0.1s ease;
        }
        
        .badge {
            font-weight: 500;
            padding: 0.35rem 0.65rem;
            border-radius: 9999px;
            font-size: 0.7rem;
        }
        
        .badge.bg-warning {
            background-color: #fbbf24 !important;
            color: #1e293b;
        }
        
        .badge.bg-info {
            background-color: #38bdf8 !important;
            color: white;
        }
        
        .badge.bg-success {
            background-color: #34d399 !important;
            color: white;
        }
        
        .badge.bg-secondary {
            background-color: #94a3b8 !important;
            color: white;
        }
        
        .badge.bg-primary {
            background-color: #667eea !important;
            color: white;
        }
        
        .badge.bg-danger {
            background-color: #f87171 !important;
            color: white;
        }
        
        .stage-badge {
            display: inline-block;
            padding: 0.2rem 0.4rem;
            border-radius: 4px;
            font-size: 0.7rem;
            font-weight: 500;
            margin-right: 0.25rem;
            margin-bottom: 0.25rem;
            white-space: nowrap;
        }
        
        .btn-group-sm .btn {
            padding: 0.25rem 0.5rem;
            font-size: 0.7rem;
            border-radius: 6px;
        }
        
        .filter-form {
            background: white;
            border-radius: 12px;
            padding: 1rem;
            margin-bottom: 1rem;
            border: 1px solid #e2e8f0;
        }
        
        .text-truncate {
            max-width: 150px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        
        .text-truncate:hover {
            overflow: visible;
            white-space: normal;
            background: white;
            box-shadow: 0 0 10px rgba(0,0,0,0.1);
            z-index: 1000;
            position: relative;
        }
        
        .row {
            margin: 0 -0.375rem;
        }
        
        .col-md-1, .col-md-2, .col-md-3, .col-md-4, .col-md-5, .col-md-6, .col-md-7, .col-md-8, .col-md-9, .col-md-10, .col-md-11, .col-md-12 {
            padding: 0 0.375rem;
        }
        
        .mb-2 {
            margin-bottom: 0.5rem !important;
        }
        
        .mt-2 {
            margin-top: 0.5rem !important;
        }
        
        .g-3 {
            gap: 0.5rem !important;
        }
        
        small.text-muted {
            font-size: 0.7rem;
            display: block;
            margin-top: 0.125rem;
        }
        
        .h5, h5 {
            font-size: 1rem;
        }
        
        .container-fluid {
            padding-left: 1rem;
            padding-right: 1rem;
        }
        .table-container .table tbody td.client-name-cell {
            color: #0d6efd !important;
            font-weight: 600;
            white-space: normal !important;
            word-break: normal;
            overflow-wrap: break-word;
            min-width: 220px;
            width: 220px;
            max-width: 260px;
            line-height: 1.3;
        }
        .table-container .table thead th.col-client {
            min-width: 220px;
            width: 220px;
        }
        .table-container .table thead th.col-journal,
        .table-container .table tbody td.journal-cell {
            min-width: 150px;
            width: 190px;
            max-width: 210px;
            white-space: normal !important;
            word-break: break-word;
            line-height: 1.3;
        }
        .table-container .table thead th.col-article,
        .table-container .table tbody td.article-cell {
            min-width: 140px;
            width: 170px;
            max-width: 190px;
            white-space: normal !important;
            word-break: break-word;
            line-height: 1.3;
        }
    </style>
</head>
<body>
    <div class="container-fluid px-3 pt-3">
        <div class="page-header" style="background-color: #6c757d !important; background: #6c757d !important; color: #ffffff !important; border-radius: 12px !important; padding: 12px 20px !important; margin-top: 0 !important; margin-bottom: 20px !important; display: flex !important; justify-content: space-between !important; align-items: center !important; width: 100% !important;">
            <div style="text-align: left;">
                <h5 class="mb-0 text-white" style="font-weight: 700; color: #ffffff !important; font-size: 1.25rem !important; display: flex; align-items: center; justify-content: flex-start;">
                    <i class="fas fa-briefcase me-2" style="color: #ffffff !important;"></i>
                    Manage Jobs
                </h5>
                <small class="text-white opacity-75" style="color: rgba(255,255,255,0.85) !important;">Manage and track all jobs</small>
            </div>
            <?php if ($mode !== 'add' && $mode !== 'edit'): ?>
                <div style="margin-left: auto;">
                    <a href="jobs.php?mode=add" class="btn btn-success btn-sm fw-semibold shadow-sm" style="color: #ffffff !important; background-color: #198754 !important; background: #198754 !important; border-color: #198754 !important;">
                        <i class="fas fa-plus me-1" style="color: #ffffff !important; font-weight: 900;"></i> Add Job(s)
                    </a>
                </div>
            <?php endif; ?>
        </div>
        <?php if (!empty($_GET['msg'])): ?>
            <div class="alert alert-<?= h($_GET['type'] ?? 'info') ?> alert-dismissible fade show py-2">
                <i class="fas <?= ($_GET['type'] ?? 'info') === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle' ?> me-1"></i>
                <?= h($_GET['msg']) ?>
                <button type="button" class="btn-close py-2" data-bs-dismiss="alert" style="font-size: 0.7rem;"></button>
            </div>
        <?php endif; ?>

        <?php if ($mode === 'add' || $mode === 'edit'): ?>
            <!-- ADD/EDIT FORM -->
            <div class="form-card">
                <div class="form-card-header">
                    <h3><i class="fas <?= $mode === 'edit' ? 'fa-edit' : 'fa-plus-circle' ?> me-1"></i> <?= $mode === 'edit' ? 'Edit Job' : 'Create New Job' ?></h3>
                    <p><?= $mode === 'edit' ? 'Update job details' : 'Enter job details below' ?></p>
                </div>
                
                <div class="form-card-body">
                    <form method="post" autocomplete="off" id="jobForm">
                        <input type="hidden" name="action" value="<?= $mode ?>" />
                        <?php if ($mode === 'add' && $mail_id > 0): ?>
                            <input type="hidden" name="from_mail_id" value="<?= (int)$mail_id ?>" />
                        <?php endif; ?>
                        <?php if ($mode === 'edit'): ?>
                            <input type="hidden" name="job_id" value="<?= (int)$edit_job['job_id'] ?>" />
                        <?php endif; ?>

                        <!-- Basic Information Section -->
                        <div class="form-section">
                            <div class="form-section-title">
                                <i class="fas fa-info-circle"></i>
                                <span>Basic Information</span>
                            </div>
                            
                            <div class="row g-2">
                                <div class="col-md-4">
                                    <label class="form-label">
                                        Job Date <span class="required-asterisk">*</span>
                                    </label>
                                    <input type="date" name="job_date" class="form-control" required 
                                           value="<?= h($mode === 'edit' ? $edit_job['job_date'] : date('Y-m-d')) ?>">
                                </div>
                                
                                <div class="col-md-4">
                                    <label class="form-label">Due Date</label>
                                    <input type="date" name="due_date" class="form-control" 
                                           value="<?= h($mode === 'edit' ? (!empty($edit_job['due_date']) && $edit_job['due_date'] !== '0000-00-00 00:00:00' ? date('Y-m-d', strtotime($edit_job['due_date'])) : '') : date('Y-m-d', strtotime('+5 days'))) ?>">
                                </div>
                                
                                <div class="col-md-4">
                                    <label class="form-label">
                                        Client <span class="required-asterisk">*</span>
                                    </label>
                                    <select name="client_id" class="form-select" required>
                                        <option value="">Select</option>
                                        <?php 
                                        $clients_res->data_seek(0); 
                                        $displayed_clients = [];
                                        while ($client = $clients_res->fetch_assoc()): 
                                            $display_name = !empty($client['team_client_name']) ? $client['team_client_name'] : $client['client_name'];
                                            
                                            
                                            if (($mode === 'edit' && $edit_job['client_id'] == $client['client_id']) || !in_array($display_name, $displayed_clients)):
                                                $displayed_clients[] = $display_name;
                                        ?>
                                            <option value="<?= $client['client_id'] ?>" 
                                                <?= ($mode === 'edit' && $edit_job['client_id'] == $client['client_id']) ? 'selected' : '' ?>>
                                                <?= h($display_name) ?>
                                            </option>
                                        <?php 
                                            endif;
                                        endwhile; 
                                        ?>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- Journal & Process Section -->
                        <div class="form-section">
                            <div class="form-section-title">
                                <i class="fas fa-newspaper"></i>
                                <span>Journal & Process</span>
                            </div>
                            
                            <div class="row g-2">
                                <div class="col-md-6">
                                    <label class="form-label">
                                        Journal / Issue <span class="required-asterisk">*</span>
                                    </label>
                                    <input type="text" name="journal_issue" class="form-control" required 
                                           value="<?= h($mode === 'edit' ? (!empty($edit_job['journal_issue']) ? $edit_job['journal_issue'] : trim(($edit_job['journal'] ?? '') . ' ' . ($edit_job['issue'] ?? ''))) : '') ?>" 
                                           placeholder="e.g., Nature V25">
                                </div>
                                
                                <div class="col-md-6">
                                    <label class="form-label">Mail Subject</label>
                                    <input type="text" name="mail_subject" class="form-control" 
                                           value="<?= h($mode === 'edit' ? $edit_job['mail_subject'] : $mail_subject); ?>" 
                                           placeholder="Optional">
                                </div>
                            </div>
                            
                            <div class="row mt-2">
                                <div class="col-12">
                                    <label class="form-label">
                                        Process <span class="required-asterisk">*</span>
                                    </label>
                                    <select name="process_id" class="form-select" required>
                                        <option value="">Select Process</option>
                                        <?php foreach ($all_processes as $pid => $pname): ?>
                                            <option value="<?= $pid ?>" 
                                                <?= ($mode === 'edit' && $edit_job['process_id'] == $pid) ? 'selected' : '' ?>>
                                                <?= h($pname) ?>
                                            </option>
                                        <?php endforeach; ?>
                                        <?php if ($mode === 'edit' && !empty($edit_job['process_id']) && !isset($all_processes[$edit_job['process_id']])):
                                            $ep_res = $mysqli->query("SELECT job_name FROM job_master WHERE job_id = " . (int)$edit_job['process_id'] . " LIMIT 1");
                                            if ($ep_res && ($ep_row = $ep_res->fetch_assoc())): ?>
                                                <option value="<?= (int)$edit_job['process_id'] ?>" selected><?= h($ep_row['job_name']) ?></option>
                                        <?php endif; endif; ?>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- Articles Section -->
                        <div class="form-section">
                            <div class="form-section-title">
                                <i class="fas fa-file-alt"></i>
                                <span>Articles & Word Counts</span>
                                <?php if ($mode !== 'edit'): ?>
                                    <span class="badge-soft ms-2">Multiple</span>
                                <?php endif; ?>
                            </div>
                            
                            <?php if ($mode === 'edit'): ?>
                                <!-- Edit Mode - Single Article -->
                                <div class="row g-2">
                                    <div class="col-md-8">
                                        <label class="form-label">Article Title <span class="required-asterisk">*</span></label>
                                        <input type="text" name="article" class="form-control" required 
                                               value="<?= h($edit_job['article'] ?? '') ?>" 
                                               placeholder="Article title">
                                    </div>
                                    <div class="col-md-4">
                                        <label class="form-label">Word Count <span class="required-asterisk">*</span></label>
                                        <div class="input-group">
                                            <span class="input-group-text"><i class="fas fa-calculator"></i></span>
                                            <input type="number" name="word_count" class="form-control" required 
                                                   value="<?= h($edit_job['word_count'] ?? '') ?>" min="1">
                                        </div>
                                    </div>
                                </div>
                                
                            <?php else: ?>
                                <!-- Add Mode - Multiple Articles -->
                                <div class="method-toggle">
                                    <div class="d-flex align-items-center">
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="input_method" 
                                                   id="methodTextarea" value="textarea" checked onclick="toggleInputMethod()">
                                             <label class="form-check-label" for="methodTextarea">
                                                <i class="fas fa-pencil-alt me-1"></i> Textarea
                                            </label>
                                        </div>
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="input_method" 
                                                   id="methodIndividual" value="individual" onclick="toggleInputMethod()">
                                            <label class="form-check-label" for="methodIndividual">
                                                <i class="fas fa-list me-1"></i> Individual
                                            </label>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Textarea Method (Default) -->
                                <div id="textareaMethod">
                                    <div class="dual-textarea-container">
                                        <div class="textarea-wrapper">
                                            <h6>
                                                <i class="fas fa-file-lines"></i>
                                                Articles <span class="required-asterisk">*</span>
                                            </h6>
                                            <textarea name="articles_textarea" class="form-control" 
                                                      rows="3"><?= h($_POST['articles_textarea'] ?? '') ?></textarea>
                                        </div>
                                        
                                        <div class="textarea-wrapper">
                                            <h6>
                                                <i class="fas fa-calculator"></i>
                                                Word Counts <span class="required-asterisk">*</span>
                                            </h6>
                                            <textarea name="wordcount_textarea" class="form-control" 
                                                      rows="3"><?= h($_POST['wordcount_textarea'] ?? '') ?></textarea>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Individual Fields Method (Hidden by Default) -->
                                <div id="individualMethod" style="display:none;">
                                    <div class="row g-2 mb-2 fw-semibold px-2" style="font-size:0.8rem; color:#334155;">
                                        <div class="col-md-7">
                                            <i class="fas fa-file-lines me-1" style="color: #667eea;"></i> Articles <span class="required-asterisk">*</span>
                                        </div>
                                        <div class="col-md-4">
                                            <i class="fas fa-calculator me-1" style="color: #667eea;"></i> Word Counts <span class="required-asterisk">*</span>
                                        </div>
                                        <div class="col-md-1"></div>
                                    </div>
                                    <div id="articleFields">
                                        <div class="article-card">
                                            <div class="row g-2 align-items-center">
                                                <div class="col-md-7">
                                                    <input type="text" name="article_individual[]" class="form-control form-control-sm">
                                                </div>
                                                <div class="col-md-4">
                                                    <input type="number" name="article_word_count[]" class="form-control form-control-sm" 
                                                           min="1">
                                                </div>
                                                <div class="col-md-1">
                                                    <button type="button" class="btn btn-outline-danger btn-sm w-100" 
                                                            onclick="removeArticleField(this)" style="display:none;">
                                                        <i class="fas fa-times"></i>
                                                    </button>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    
                                    <button type="button" class="btn btn-outline-primary btn-sm mt-1" onclick="addArticleField()">
                                        <i class="fas fa-plus me-1"></i> Add Article
                                    </button>
                                </div>
                            <?php endif; ?>
                        </div>

                        <!-- Additional Information Section -->
                        <div class="form-section">
                            <div class="form-section-title">
                                <i class="fas fa-paperclip"></i>
                                <span>Additional Info</span>
                            </div>
                            
                            <div class="row g-2">
                                <div class="col-md-6">
                                    <label class="form-label">Notes</label>
                                    <textarea name="notes" class="form-control" rows="2" 
                                              placeholder="Optional notes..."><?= h($mode === 'edit' ? ($edit_job['notes'] ?? '') : '') ?></textarea>
                                </div>
                                
                                <div class="col-md-6">
                                    <label class="form-label">Queries</label>
                                    <textarea name="queries" class="form-control" rows="2" 
                                              placeholder="Any queries..."><?= h($mode === 'edit' ? ($edit_job['queries'] ?? '') : '') ?></textarea>
                                </div>
                            </div>
                        </div>

                        <!-- Action Buttons -->
                        <div class="action-buttons">
                            <button type="submit" class="btn btn-primary btn-sm">
                                <i class="fas <?= $mode === 'edit' ? 'fa-save' : 'fa-plus-circle' ?> me-1"></i>
                                <?= $mode === 'edit' ? 'Update' : 'Create' ?>
                            </button>
                            <a href="jobs.php" class="btn btn-outline-secondary btn-sm">
                                <i class="fas fa-times me-1"></i> Cancel
                            </a>
                        </div>
                    </form>
                </div>
            </div>

        <?php else: ?>
            <!-- GRID VIEW - Jobs List -->
            
            <!-- Filter Form -->
            <div class="filter-form">
                <form method="get" class="row g-2 align-items-end">
                    <div class="col-md-4">
    <label class="form-label">Search Client</label>
    <select name="search_client" class="form-select form-select-sm">
        <option value="">All Clients...</option>
        <?php 
        $clients_res->data_seek(0); 
        $filter_displayed = [];
        while ($client_row = $clients_res->fetch_assoc()): 
            $display_name = !empty($client_row['team_client_name']) ? $client_row['team_client_name'] : $client_row['client_name'];
            
            if (!in_array($display_name, $filter_displayed)):
                $filter_displayed[] = $display_name;
        ?>
            <option value="<?= h($display_name) ?>" <?= ($search_client === $display_name) ? 'selected' : '' ?>>
                <?= h($display_name) ?>
            </option>
        <?php 
            endif;
        endwhile; 
        ?>
    </select>
</div>
                    <div class="col-md-2">
                        <label class="form-label">Sort By</label>
                        <select name="sort" class="form-select form-select-sm">
                            <?php foreach ($allowed_sorts as $s): ?>
                                <option value="<?= $s ?>" <?= $sort === $s ? 'selected' : '' ?>><?= ucwords(str_replace('_', ' ', $s)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Direction</label>
                        <select name="dir" class="form-select form-select-sm">
                            <option value="ASC" <?= $dir === 'ASC' ? 'selected' : '' ?>>Ascending</option>
                            <option value="DESC" <?= $dir === 'DESC' ? 'selected' : '' ?>>Descending</option>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <button type="submit" class="btn btn-primary btn-sm me-1">
                            <i class="fas fa-filter me-1"></i> Apply Filters
                        </button>
                        <a href="jobs.php" class="btn btn-outline-secondary btn-sm">
                            <i class="fas fa-undo me-1"></i> Reset
                        </a>
                    </div>
                </form>
            </div>

            <!-- Jobs Table -->
            <div class="table-container">
                <div class="table-responsive">
                    <table class="table table-hover table-striped table-bordered align-middle">
                        <thead>
                            <tr>
                                <th>S.No</th>
                                <th>Date</th>
                                <th class="col-client" style="text-align: left;">Client</th>
                                <th class="col-journal" style="text-align: left;">Journal/Issue</th>
                                <th class="col-article" style="text-align: left;">Article</th>
                                <th style="text-align: left;">Process</th>
                                <th>Job Assign</th>
                                <th>Status</th>
                                <th style="min-width: 190px;">Notes</th>
                                <th>Queries</th>
                                <th style="width: 62px; max-width: 68px; white-space: normal; line-height: 1.15; text-align: center;">Word<br>Count</th>
                                <th>Due Date</th>
                                <th style="width: 64px; max-width: 68px; text-align: center;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($jobs_res && $jobs_res->num_rows):
                                $i=0;
                                while ($job = $jobs_res->fetch_assoc()): 
                                $i=$i+1;
                            ?>
                                <tr>
                                    <td><?= $i; ?></td>
                                    <td><?= formatDate($job['job_date']) ?></td>
                                    <td class="client-name-cell" style="text-align: left;"><?= h($job['team_client_name'] ?: $job['client_name']) ?></td>
                                    <td class="journal-cell" style="text-align: left;"><?= h(!empty($job['journal_issue']) ? $job['journal_issue'] : trim(($job['journal'] ?? '') . ' ' . ($job['issue'] ?? ''))) ?></td>
                                    <td class="article-cell" style="text-align: left;"><?= h($job['article']) ?></td>
                                    <td style="text-align: left;"><?= h($job['job_name']) ?></td>
                                    
                                    <td>
                                        <?php
                                        $process_name = $job['job_name'];
                                        $norm_proc = normalize_process($process_name);
                                        $stages = $processStageMap[$norm_proc] ?? [];

                                        $bg_colors = [
                                            'CE'  => 'bg-primary',
                                            'LE'  => 'bg-info',
                                            'PAG' => 'bg-success',
                                            'QC'  => 'bg-warning',
                                            'XML' => 'bg-danger',
                                            'AP'  => 'bg-dark'
                                        ];

                                        foreach ($stages as $stage):
    $stage_field = 'assigned_' . strtolower($stage);
    $stage_assigned = $job[$stage_field] ?? null;
    
    // Grab the individual status we joined in the SQL query
    $stage_status_field = strtolower($stage) . '_status';
    $indiv_status = $job[$stage_status_field] ?? '';

    if ($stage_assigned) {
        // If it has a status, show it in brackets. Example: CE-TPS051 (Completed)
        $status_text = $indiv_status ? " (" . h($indiv_status) . ")" : "";
        $display_text = $stage . '-' . h($stage_assigned) . $status_text; 
        $bg_class = $bg_colors[$stage] ?? 'bg-secondary';
    } else {
        $display_text = $stage . '-Awaiting'; 
        $bg_class = 'bg-secondary';
    }
?>
                                            <span class="badge <?= $bg_class ?> d-block mb-1" style="padding:4px 8px; font-size:0.7rem;">
                                                <?= $display_text ?>
                                            </span>
                                        <?php endforeach; ?>
                                    </td>
                                    
                                    <td>
                                        <?php
                                        $status = $job['status'] ?? 'Pending';
                                        $status_colors = [
                                            'Pending' => 'bg-warning',
                                            'In Progress' => 'bg-info', 
                                            'Completed' => 'bg-success'
                                        ];
                                        $badge_class = $status_colors[$status] ?? 'bg-secondary';
                                        ?>
                                        <span class="badge <?= $badge_class ?>" style="padding:6px 10px; font-size:0.75rem;">
                                            <?= h($status) ?>
                                        </span>
                                    </td>
                                    
                                    <!-- Notes Column -->
                                    <td style="min-width: 190px; max-width: 260px; white-space: normal; word-break: break-word; text-align: <?= !empty($job['notes']) ? 'left' : 'center' ?>; font-size: 0.78rem;">
                                        <?php if (!empty($job['notes'])): ?>
                                            <?= nl2br(h($job['notes'])) ?>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    
                                    <!-- Queries Column -->
                                    <td class="text-center">
                                        <?php if (!empty($job['queries'])): ?>
                                            <span class="d-inline-block text-truncate" style="max-width: 120px;" title="<?= h($job['queries']) ?>">
                                                <?= h(substr($job['queries'], 0, 30)) . (strlen($job['queries']) > 30 ? '...' : '') ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    
                                    <!-- Word Count Column -->
                                    <td style="width: 68px; max-width: 72px; white-space: nowrap; text-align: center;">
                                        <?php if (!empty($job['word_count']) && $job['word_count'] > 0): ?>
                                            <span class="badge bg-primary" style="font-size: 0.72rem; padding: 3px 6px;">
                                                <?= number_format($job['word_count']) ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted">-</span>
                                        <?php endif; ?>
                                    </td>
                                    
                                    <td><?= formatDate($job['due_date']) ?></td>
                                    
                                    <td style="width: 64px; max-width: 68px; text-align: center; padding: 4px 2px;">
                                        <div class="btn-group btn-group-sm">
                                            <a href="jobs.php?mode=edit&id=<?= (int)$job['job_id'] ?>" class="btn btn-warning" style="padding: 2px 5px;" title="Edit">
                                                <i class="fa fa-edit"></i>
                                            </a>
                                            <?php if ($can_delete_job): ?>
                                            <form method="post" class="d-inline" onsubmit="return confirm('Delete this job?');">
                                                <input type="hidden" name="action" value="delete" />
                                                <input type="hidden" name="job_id" value="<?= (int)$job['job_id'] ?>" />
                                                <button type="submit" class="btn btn-danger" style="padding: 2px 5px;" title="Delete">
                                                    <i class="fa fa-trash"></i>
                                                </button>
                                            </form>
                                            <?php else: ?>
                                            <button type="button" class="btn btn-secondary" disabled style="padding: 2px 5px; opacity: 0.55; cursor: not-allowed;" title="Delete disabled for your login">
                                                <i class="fa fa-trash"></i>
                                            </button>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; else: ?>
                                <tr>
                                    <td colspan="13" class="text-center py-4 text-muted">
                                        <i class="fas fa-inbox fa-2x mb-2 d-block"></i>
                                        No jobs found
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
            <!-- Summary Stats -->
            <?php if ($jobs_res && $jobs_res->num_rows > 0): ?>
            <div class="row mt-3">
                <div class="col-12">
                    <div class="d-flex justify-content-end">
                        <small class="text-muted">
                            <i class="fas fa-list me-1"></i> Showing <?= $jobs_res->num_rows ?> job(s)
                        </small>
                    </div>
                </div>
            </div>
            <?php endif; ?>
            
        <?php endif; ?>
    </div>

    <!-- JavaScript -->
    <script>
        // Toggle between textarea and individual fields
        function toggleInputMethod() {
            const methodTextarea = document.getElementById('methodTextarea');
            const methodIndividual = document.getElementById('methodIndividual');
            const textareaMethod = document.getElementById('textareaMethod');
            const individualMethod = document.getElementById('individualMethod');
            
            if (methodIndividual && methodIndividual.checked) {
                individualMethod.style.display = 'block';
                textareaMethod.style.display = 'none';
            } else {
                individualMethod.style.display = 'none';
                textareaMethod.style.display = 'block';
            }
        }
        
        // Individual field management
        let articleFieldCounter = 1;
        
        function addArticleField() {
            articleFieldCounter++;
            const container = document.getElementById('articleFields');
            const newField = document.createElement('div');
            newField.className = 'article-card';
            newField.innerHTML = `
                <div class="row g-2 align-items-center">
                    <div class="col-md-7">
                        <input type="text" name="article_individual[]" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-4">
                        <input type="number" name="article_word_count[]" class="form-control form-control-sm" 
                               min="1">
                    </div>
                    <div class="col-md-1">
                        <button type="button" class="btn btn-outline-danger btn-sm w-100" onclick="removeArticleField(this)">
                            <i class="fas fa-times"></i>
                        </button>
                    </div>
                </div>
            `;
            container.appendChild(newField);
            
            updateRemoveButtons();
        }
        
        function removeArticleField(button) {
            const fieldRow = button.closest('.article-card');
            if (fieldRow) {
                fieldRow.remove();
                articleFieldCounter--;
                updateRemoveButtons();
            }
        }
        
        function updateRemoveButtons() {
            const fields = document.querySelectorAll('#articleFields .article-card');
            const removeButtons = document.querySelectorAll('#articleFields .btn-outline-danger');
            
            if (fields.length > 1) {
                removeButtons.forEach(btn => btn.style.display = 'block');
            } else {
                removeButtons.forEach(btn => btn.style.display = 'none');
            }
        }
        
        // Form validation
        document.getElementById('jobForm')?.addEventListener('submit', function(e) {
            const jobDateInput = document.querySelector('input[name="job_date"]');
            const dueDateInput = document.querySelector('input[name="due_date"]');
            
            if (jobDateInput && dueDateInput && jobDateInput.value && dueDateInput.value) {
                if (dueDateInput.value < jobDateInput.value) {
                    alert('Due date cannot be before Job date.');
                    e.preventDefault();
                    return false;
                }
            }
            
            const processSelect = document.querySelector('select[name="process_id"]');
            if (!processSelect || !processSelect.value) {
                alert('Please select a process.');
                e.preventDefault();
                return false;
            }
            
            const clientSelect = document.querySelector('select[name="client_id"]');
            if (!clientSelect || !clientSelect.value) {
                alert('Please select a client.');
                e.preventDefault();
                return false;
            }
            
            const journalInput = document.querySelector('input[name="journal_issue"]');
            if (!journalInput || !journalInput.value.trim()) {
                alert('Please enter a journal.');
                e.preventDefault();
                return false;
            }

            const actionInput = document.querySelector('input[name="action"]');
            const action = actionInput ? actionInput.value : '';

            // In Edit Mode, validate single article and word count
            if (action === 'edit') {
                const articleInput = document.querySelector('input[name="article"]');
                if (!articleInput || !articleInput.value.trim()) {
                    alert('Please enter an article title.');
                    e.preventDefault();
                    return false;
                }
                const wordCountInput = document.querySelector('input[name="word_count"]');
                if (!wordCountInput || !wordCountInput.value.trim() || parseInt(wordCountInput.value) <= 0) {
                    alert('Please enter a valid word count greater than 0.');
                    e.preventDefault();
                    return false;
                }
                return true;
            }
            
            // In Add Mode
            const methodIndividual = document.getElementById('methodIndividual');
            if (methodIndividual && methodIndividual.checked) {
                const articleInputs = document.querySelectorAll('input[name="article_individual[]"]');
                const wcInputs = document.querySelectorAll('input[name="article_word_count[]"]');
                let hasArticles = false;
                
                for (let i = 0; i < articleInputs.length; i++) {
                    const artVal = articleInputs[i].value.trim();
                    const wcVal = wcInputs[i] ? wcInputs[i].value.trim() : '';
                    if (artVal !== '') {
                        hasArticles = true;
                        if (!wcVal || isNaN(parseInt(wcVal)) || parseInt(wcVal) <= 0) {
                            alert(`Please enter a valid word count greater than 0 for article: "${artVal}".`);
                            e.preventDefault();
                            return false;
                        }
                    }
                }
                
                if (!hasArticles) {
                    alert('Please enter at least one article.');
                    e.preventDefault();
                    return false;
                }
            } else {
                const articlesTextarea = document.querySelector('textarea[name="articles_textarea"]');
                if (!articlesTextarea || articlesTextarea.value.trim() === '') {
                    alert('Please enter at least one article.');
                    e.preventDefault();
                    return false;
                }
                
                const articleLines = articlesTextarea.value.trim().split('\n').filter(line => line.trim() !== '');
                if (articleLines.length === 0) {
                    alert('Please enter at least one valid article.');
                    e.preventDefault();
                    return false;
                }
                
                const wordcountTextarea = document.querySelector('textarea[name="wordcount_textarea"]');
                if (!wordcountTextarea || wordcountTextarea.value.trim() === '') {
                    alert('Please enter word count.');
                    e.preventDefault();
                    return false;
                }
                
                const wordcountLines = wordcountTextarea.value.trim().split('\n').filter(line => line.trim() !== '');
                if (wordcountLines.length === 0) {
                    alert('Please enter valid word count.');
                    e.preventDefault();
                    return false;
                }
                
                for (let i = 0; i < wordcountLines.length; i++) {
                    if (isNaN(parseInt(wordcountLines[i])) || parseInt(wordcountLines[i]) <= 0) {
                        alert(`Word count on line ${i+1} is not a valid number greater than 0.`);
                        e.preventDefault();
                        return false;
                    }
                }
            }
            
            return true;
        });
        
        // Initialize on page load
        document.addEventListener('DOMContentLoaded', function() {
            updateRemoveButtons();

            const jobDateInput = document.querySelector('input[name="job_date"]');
            const dueDateInput = document.querySelector('input[name="due_date"]');
            if (jobDateInput && dueDateInput) {
                if (jobDateInput.value) {
                    dueDateInput.min = jobDateInput.value;
                }
                jobDateInput.addEventListener('change', function() {
                    dueDateInput.min = this.value;
                    if (dueDateInput.value && dueDateInput.value < this.value) {
                        dueDateInput.value = this.value;
                    }
                });
            }
        });
    </script>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>