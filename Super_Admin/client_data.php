<?php
require 'db.php';
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check login
if (!isset($_SESSION['uid'])) {
    header("Location: ../index.php");
    exit;
}

// Helper functions
function h($s) {
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function cellVal($v) {
    $v = trim((string)$v);
    return $v !== '' ? h($v) : '<span class="text-muted">—</span>';
}

function redirect_with($params = []) {
    $base = 'client_data.php';
    if (!empty($params)) {
        $base .= '?' . http_build_query($params);
    }
    header("Location: $base");
    exit;
}

// Ensure client_team column exists (same safeguard as Sales/client_master.php)
try {
    $checkClientTeam = $mysqli->query("SHOW COLUMNS FROM `client_master` LIKE 'client_team'");
    if ($checkClientTeam && $checkClientTeam->num_rows === 0) {
        $mysqli->query("ALTER TABLE `client_master` ADD COLUMN `client_team` VARCHAR(20) NOT NULL DEFAULT 'Common' AFTER `team_client_name`");
    }
} catch (Throwable $e) {}

// Include SimpleXLSX library for Excel import
$libPath = dirname(__DIR__) . '/simplexlsx-master/src/SimpleXLSX.php';
if (!file_exists($libPath)) $libPath = dirname(__DIR__) . '/simplexlsx-master/SimpleXLSX.php';

// ---------------------------------------------------------
// EXCEL / CSV IMPORT HANDLER
// ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'import_excel') {
    if (isset($_FILES['excel_file']) && $_FILES['excel_file']['error'] === 0) {
        $rows = null;
        $ext = strtolower(pathinfo($_FILES['excel_file']['name'] ?? '', PATHINFO_EXTENSION));
        if ($ext === 'csv') {
            if (($handle = fopen($_FILES['excel_file']['tmp_name'], 'r')) !== false) {
                $rows = [];
                while (($data = fgetcsv($handle)) !== false) {
                    if (!empty($data) && count(array_filter($data, fn($v) => trim((string)$v) !== '')) > 0) {
                        if (empty($rows) && isset($data[0])) {
                            $data[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string)$data[0]);
                        }
                        $rows[] = $data;
                    }
                }
                fclose($handle);
            }
        } else {
            if (!file_exists($libPath)) {
                redirect_with(['msg' => 'SimpleXLSX library not found.', 'type' => 'danger']);
            }
            require_once $libPath;
            $xlsx = \Shuchkin\SimpleXLSX::parse($_FILES['excel_file']['tmp_name']);
            if ($xlsx) {
                $rows = $xlsx->rows();
            }
        }

        if ($rows !== null) {
            $count_added = 0;
            $count_updated = 0;
            $count_skipped = 0;

            $header_col_1 = strtolower(trim((string)($rows[0][1] ?? '')));
            $client_type_front = (strpos($header_col_1, 'client type') !== false || strpos($header_col_1, 'client_type') !== false);

            foreach ($rows as $k => $r) {
                if ($k === 0) continue; // Skip header row

                if ($client_type_front) {
                    $client_team_raw = trim((string)($r[1] ?? 'Common'));
                    $off = 1;
                } else {
                    $client_team_raw = trim((string)($r[21] ?? 'Common'));
                    $off = 0;
                }
                if ($client_team_raw === 'Common' || $client_team_raw === '') $client_team_raw = 'UQ & XML';
                $client_team = in_array($client_team_raw, ['UQ', 'XML', 'UQ & XML', 'WK', 'WK XML'], true) ? $client_team_raw : 'UQ & XML';

                $country   = trim((string)($r[1 + $off] ?? 'India'));
                $currency  = trim((string)($r[2 + $off] ?? ''));
                $payment   = trim((string)($r[3 + $off] ?? ''));
                $frequency = trim((string)($r[4 + $off] ?? ''));

                $date_raw = $r[5 + $off] ?? '';
                $date = date('Y');
                if (!empty($date_raw)) {
                    if (is_numeric($date_raw)) {
                        if ($date_raw >= 1900 && $date_raw <= 2100) {
                            $date = (string)$date_raw;
                        } else {
                            $unix = ($date_raw - 25569) * 86400;
                            $date = gmdate("Y", (int)$unix);
                        }
                    } else {
                        $ts = strtotime((string)$date_raw);
                        $date = $ts !== false ? date('Y', $ts) : substr(trim((string)$date_raw), 0, 4);
                    }
                }

                $initial          = trim((string)($r[6 + $off] ?? ''));
                $client_name      = trim((string)($r[7 + $off] ?? ''));
                $team_client_name = trim((string)($r[8 + $off] ?? ''));
                $company_name     = trim((string)($r[9 + $off] ?? ''));
                $address          = trim((string)($r[10 + $off] ?? ''));
                $gst_no           = trim((string)($r[11 + $off] ?? ''));
                $invoice_email    = trim((string)($r[12 + $off] ?? ''));
                $email_files      = trim((string)($r[13 + $off] ?? ''));
                $email            = trim((string)($r[14 + $off] ?? ''));
                $link             = trim((string)($r[15 + $off] ?? ''));
                $phone            = trim((string)($r[16 + $off] ?? ''));
                $contact_person   = trim((string)($r[17 + $off] ?? ''));
                $payment_mode     = trim((string)($r[18 + $off] ?? ''));
                $remarks          = trim((string)($r[19 + $off] ?? ''));
                $status           = trim((string)($r[20 + $off] ?? 'Active'));

                if ($client_name === '') {
                    $count_skipped++;
                    continue;
                }
                if ($country === '') $country = 'India';
                if ($currency === '') $currency = ($country === 'India' ? 'INR' : 'USD');
                if (!in_array($status, ['Active', 'Passive', 'Inactive'], true)) $status = 'Active';

                $check_stmt = $mysqli->prepare("SELECT client_id FROM client_master WHERE client_name = ?");
                $check_stmt->bind_param("s", $client_name);
                $check_stmt->execute();
                $check_stmt->store_result();

                if ($check_stmt->num_rows > 0) {
                    $upd = $mysqli->prepare("UPDATE client_master SET team_client_name=?, client_team=?, initial=?, company_name=?, contact_person=?, email=?, email_files=?, invoice_email=?, phone=?, address=?, gst_no=?, country=?, remarks=?, status=?, currency=?, date=?, payment=?, frequency=?, link=?, payment_mode=?, updated_date=NOW() WHERE client_name=?");
                    $upd->bind_param("sssssssssssssssssssss", $team_client_name, $client_team, $initial, $company_name, $contact_person, $email, $email_files, $invoice_email, $phone, $address, $gst_no, $country, $remarks, $status, $currency, $date, $payment, $frequency, $link, $payment_mode, $client_name);
                    if ($upd->execute()) {
                        $count_updated++;
                    } else {
                        $count_skipped++;
                    }
                    $upd->close();
                } else {
                    $ins = $mysqli->prepare("INSERT INTO client_master (client_name, team_client_name, client_team, initial, company_name, contact_person, email, email_files, invoice_email, phone, address, country, remarks, status, currency, date, payment, frequency, link, payment_mode, created_date, general_email, production_email, additional_mobile, additional_address, preferred_communication, preferred_language, paypal_email, nda, word_rate, page_rate, math_rate, ref_rate, gst_no, template, tds_percentage, igst) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW(),'','','','','Email','English','','',0,0,0,0,?,'',0,0)");
                    $ins->bind_param("sssssssssssssssssssss", $client_name, $team_client_name, $client_team, $initial, $company_name, $contact_person, $email, $email_files, $invoice_email, $phone, $address, $country, $remarks, $status, $currency, $date, $payment, $frequency, $link, $payment_mode, $gst_no);
                    if ($ins->execute()) {
                        $count_added++;
                    } else {
                        $count_skipped++;
                    }
                    $ins->close();
                }
                $check_stmt->close();
            }

            $type = ($count_added > 0 || $count_updated > 0) ? 'success' : 'warning';
            redirect_with(['msg' => "Import complete: $count_added added, $count_updated updated, $count_skipped skipped.", 'type' => $type]);
        } else {
            redirect_with(['msg' => 'Failed to parse Excel/CSV file.', 'type' => 'danger']);
        }
    } else {
        redirect_with(['msg' => 'No file uploaded or upload error.', 'type' => 'danger']);
    }
}

// ---------------------------------------------------------
// ADD CLIENT HANDLER
// ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add') {
    $client_name = trim($_POST['client_name'] ?? '');
    if ($client_name === '') {
        redirect_with(['msg' => 'Client Name is required.', 'type' => 'danger']);
    }

    $team_client = trim($_POST['team_client_name'] ?? '');
    $initial = trim($_POST['initial'] ?? '');
    $company = trim($_POST['company_name'] ?? '');
    $contact = trim($_POST['contact_person'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $general_email = trim($_POST['general_email'] ?? '');
    $invoice_email = trim($_POST['invoice_email'] ?? '');
    $email_files = trim($_POST['email_files'] ?? '');
    $production_email = trim($_POST['production_email'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $additional_mobile = trim($_POST['additional_mobile'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $gst_no = trim($_POST['gst_no'] ?? '');
    $additional_address = trim($_POST['additional_address'] ?? '');
    $country = trim($_POST['country'] ?? 'India');
    if ($country === '') $country = 'India';
    $pref = trim($_POST['preferred_communication'] ?? 'Email');
    $language = trim($_POST['preferred_language'] ?? 'English');
    $paypal_email = trim($_POST['paypal_email'] ?? '');
    $currency = trim($_POST['currency'] ?? ($country === 'India' ? 'INR' : 'USD'));
    if ($currency === '') $currency = ($country === 'India' ? 'INR' : 'USD');
    $date = trim($_POST['date'] ?? date('Y'));
    if ($date === '') $date = date('Y');
    $remarks = trim($_POST['remarks'] ?? '');
    $payment = trim($_POST['payment'] ?? '');
    $frequency = trim($_POST['frequency'] ?? '');
    $link = trim($_POST['link'] ?? '');
    $payment_mode = trim($_POST['payment_mode'] ?? '');

    $client_team = trim($_POST['client_team'] ?? 'UQ & XML');
    if ($client_team === 'Common') $client_team = 'UQ & XML';
    if (!in_array($client_team, ['UQ', 'XML', 'UQ & XML', 'WK', 'WK XML'], true)) {
        $client_team = 'UQ & XML';
    }

    $status = trim($_POST['status'] ?? 'Active');
    if (!in_array($status, ['Active', 'Passive', 'Inactive'], true)) {
        $status = 'Active';
    }

    $word_rate = floatval($_POST['word_rate'] ?? 0);
    $page_rate = floatval($_POST['page_rate'] ?? 0);
    $math_rate = floatval($_POST['math_rate'] ?? 0);
    $ref_rate = floatval($_POST['ref_rate'] ?? 0);

    $stmt = $mysqli->prepare("INSERT INTO client_master
        (client_name, team_client_name, client_team, initial, company_name, contact_person, email, email_files, general_email, invoice_email, production_email, phone, additional_mobile, address, gst_no, additional_address, country, remarks, paypal_email, preferred_communication, preferred_language, created_date, status, word_rate, page_rate, math_rate, ref_rate, currency, date, payment, frequency, link, payment_mode, template, tds_percentage, igst)
        VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,NOW(),?,?,?,?,?,?,?,?,?,?,?,'',0,0)");
    $stmt->bind_param(
        "ssssssssssssssssssssssddddssssss",
        $client_name, $team_client, $client_team, $initial, $company, $contact, $email, $email_files,
        $general_email, $invoice_email, $production_email, $phone, $additional_mobile, $address, $gst_no,
        $additional_address, $country, $remarks, $paypal_email, $pref, $language, $status,
        $word_rate, $page_rate, $math_rate, $ref_rate, $currency, $date, $payment, $frequency, $link, $payment_mode
    );

    if ($stmt->execute()) {
        $stmt->close();
        redirect_with(['msg' => 'Client added successfully!', 'type' => 'success']);
    } else {
        $err = $stmt->error;
        $stmt->close();
        redirect_with(['msg' => 'Error adding client: ' . $err, 'type' => 'danger']);
    }
}

// ---------------------------------------------------------
// EDIT CLIENT HANDLER
// ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'edit') {
    $id = (int)($_POST['client_id'] ?? 0);
    $client_name = trim($_POST['client_name'] ?? '');
    if ($id <= 0 || $client_name === '') {
        redirect_with(['msg' => 'Invalid client or Client Name is required.', 'type' => 'danger']);
    }

    $team_client   = trim($_POST['team_client_name'] ?? '');
    $initial       = trim($_POST['initial'] ?? '');
    $company       = trim($_POST['company_name'] ?? '');
    $contact       = trim($_POST['contact_person'] ?? '');
    $email         = trim($_POST['email'] ?? '');
    $invoice_email = trim($_POST['invoice_email'] ?? '');
    $email_files   = trim($_POST['email_files'] ?? '');
    $phone         = trim($_POST['phone'] ?? '');
    $address       = trim($_POST['address'] ?? '');
    $gst_no        = trim($_POST['gst_no'] ?? '');
    $country       = trim($_POST['country'] ?? 'India');
    if ($country === '') $country = 'India';
    $currency      = trim($_POST['currency'] ?? ($country === 'India' ? 'INR' : 'USD'));
    if ($currency === '') $currency = ($country === 'India' ? 'INR' : 'USD');
    $date          = trim($_POST['date'] ?? date('Y'));
    if ($date === '') $date = date('Y');
    $remarks       = trim($_POST['remarks'] ?? '');
    $payment       = trim($_POST['payment'] ?? '');
    $frequency     = trim($_POST['frequency'] ?? '');
    $link          = trim($_POST['link'] ?? '');
    $payment_mode  = trim($_POST['payment_mode'] ?? '');

    $client_team = trim($_POST['client_team'] ?? 'UQ & XML');
    if ($client_team === 'Common') $client_team = 'UQ & XML';
    if (!in_array($client_team, ['UQ', 'XML', 'UQ & XML', 'WK', 'WK XML'], true)) {
        $client_team = 'UQ & XML';
    }

    $status = trim($_POST['status'] ?? 'Active');
    if (!in_array($status, ['Active', 'Passive', 'Inactive'], true)) {
        $status = 'Active';
    }

    $stmt = $mysqli->prepare("UPDATE client_master SET
        client_name=?, team_client_name=?, client_team=?, initial=?, company_name=?, contact_person=?,
        email=?, email_files=?, invoice_email=?, phone=?, address=?, gst_no=?, country=?, remarks=?,
        status=?, currency=?, date=?, payment=?, frequency=?, link=?, payment_mode=?, updated_date=NOW()
        WHERE client_id=?");
    $stmt->bind_param(
        "sssssssssssssssssssssi",
        $client_name, $team_client, $client_team, $initial, $company, $contact,
        $email, $email_files, $invoice_email, $phone, $address, $gst_no, $country, $remarks,
        $status, $currency, $date, $payment, $frequency, $link, $payment_mode, $id
    );

    if ($stmt->execute()) {
        $stmt->close();
        redirect_with(['msg' => 'Client updated successfully!', 'type' => 'success']);
    } else {
        $err = $stmt->error;
        $stmt->close();
        redirect_with(['msg' => 'Error updating client: ' . $err, 'type' => 'danger']);
    }
}

// ---------------------------------------------------------
// DELETE CLIENT HANDLER
// ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete') {
    $id = (int)($_POST['client_id'] ?? 0);
    if ($id > 0) {
        $stmt = $mysqli->prepare("DELETE FROM client_master WHERE client_id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $stmt->close();
        redirect_with(['msg' => 'Client deleted successfully.', 'type' => 'danger']);
    }
    redirect_with(['msg' => 'Invalid client ID.', 'type' => 'danger']);
}

// ---------------------------------------------------------
// KPI STATS
// ---------------------------------------------------------
$stats = ['total' => 0, 'active' => 0, 'passive' => 0, 'inactive' => 0];
$statsRes = $mysqli->query("
    SELECT
        COUNT(*) AS total,
        SUM(CASE WHEN status = 'Active' THEN 1 ELSE 0 END) AS active,
        SUM(CASE WHEN status = 'Passive' THEN 1 ELSE 0 END) AS passive,
        SUM(CASE WHEN status = 'Inactive' THEN 1 ELSE 0 END) AS inactive
    FROM client_master
");
if ($statsRes && $sRow = $statsRes->fetch_assoc()) {
    $stats['total'] = (int)$sRow['total'];
    $stats['active'] = (int)$sRow['active'];
    $stats['passive'] = (int)$sRow['passive'];
    $stats['inactive'] = (int)$sRow['inactive'];
}

// ---------------------------------------------------------
// FILTERS & SORTING (Matching Sales TL Client Master)
// ---------------------------------------------------------
$q = trim($_GET['q'] ?? '');
$fstatus = trim($_GET['status'] ?? '');
$fclient_team = trim($_GET['client_team'] ?? '');
$sort = $_GET['sort'] ?? 'default';

$sortOptions = [
    'default'          => ['label' => 'Default Order', 'col' => ''],
    'country'          => ['label' => 'Sort by Country',          'col' => 'cm.country'],
    'currency'         => ['label' => 'Sort by Currency',         'col' => 'cm.currency'],
    'payment'          => ['label' => 'Sort by Payment',          'col' => 'cm.payment'],
    'frequency'        => ['label' => 'Sort by Frequency',        'col' => 'cm.frequency'],
    'yoj'              => ['label' => 'Sort by YOJ',              'col' => 'cm.date'],
    'initial'          => ['label' => 'Sort by Initial',          'col' => 'cm.initial'],
    'client_name'      => ['label' => 'Sort by Client Name',      'col' => 'cm.client_name'],
    'team_client_name' => ['label' => 'Sort by Team Client Name', 'col' => 'cm.team_client_name'],
    'company_name'     => ['label' => 'Sort by Invoice Name',     'col' => 'cm.company_name'],
    'address'          => ['label' => 'Sort by Invoice Address',  'col' => 'cm.address'],
    'gst_no'           => ['label' => 'Sort by GST No.',          'col' => 'cm.gst_no'],
    'invoice_email'    => ['label' => 'Sort by Email Invoice',    'col' => 'cm.invoice_email'],
    'email_files'      => ['label' => 'Sort by Email Files',      'col' => 'cm.email_files'],
    'email'            => ['label' => 'Sort by Payment Queries',  'col' => 'cm.email'],
    'link'             => ['label' => 'Sort by Link',             'col' => 'cm.link'],
    'phone'            => ['label' => 'Sort by Contact Number',   'col' => 'cm.phone'],
    'contact_person'   => ['label' => 'Sort by Contact Person',   'col' => 'cm.contact_person'],
    'payment_mode'     => ['label' => 'Sort by Pay Mode',         'col' => 'cm.payment_mode'],
    'remarks'          => ['label' => 'Sort by Remarks',          'col' => 'cm.remarks'],
    'status'           => ['label' => 'Sort by Status',           'col' => 'cm.status'],
];
if (!array_key_exists($sort, $sortOptions)) $sort = 'default';
$dir = strtolower($_GET['dir'] ?? 'asc');
$dir = ($dir === 'desc') ? 'desc' : 'asc';

$sql = "SELECT cm.client_id, cm.client_name, cm.team_client_name, cm.client_team, cm.company_name, cm.contact_person, cm.initial, cm.email_files, cm.email, cm.general_email, cm.invoice_email, cm.production_email, cm.phone, cm.additional_mobile, cm.address, cm.gst_no, cm.additional_address, cm.country, cm.preferred_communication, cm.preferred_language, cm.status, cm.created_date, cm.word_rate, cm.page_rate, cm.math_rate, cm.ref_rate, cm.remarks, cm.currency, cm.paypal_email, cm.nda, cm.date, cm.payment, cm.frequency, cm.link, cm.payment_mode
        FROM client_master cm WHERE 1=1";

$cond = [];
$params = [];
$types = '';

if ($q !== '') {
    $cond[] = "(cm.client_name LIKE ? OR cm.team_client_name LIKE ? OR cm.company_name LIKE ? OR cm.contact_person LIKE ? OR cm.email LIKE ? OR cm.phone LIKE ? OR cm.remarks LIKE ? OR cm.nda LIKE ? OR cm.initial LIKE ? OR cm.country LIKE ? OR cm.currency LIKE ? OR cm.payment_mode LIKE ? OR cm.gst_no LIKE ?)";
    $like = "%$q%";
    $params = array_fill(0, 13, $like);
    $types = str_repeat('s', 13);
}
if (in_array($fstatus, ['Active', 'Passive', 'Inactive'], true)) {
    $cond[] = "cm.status = ?";
    $params[] = $fstatus;
    $types .= 's';
}
if (in_array($fclient_team, ['UQ', 'XML', 'UQ & XML', 'WK', 'WK XML'], true)) {
    if ($fclient_team === 'UQ & XML') {
        $cond[] = "COALESCE(NULLIF(cm.client_team, ''), 'UQ & XML') IN ('UQ & XML', 'Common')";
    } else {
        $cond[] = "cm.client_team = ?";
        $params[] = $fclient_team;
        $types .= 's';
    }
}

if (!empty($cond)) {
    $sql .= " AND " . implode(" AND ", $cond);
}

if ($sort === 'default') {
    $sql .= " ORDER BY cm.client_id ASC";
} else {
    $orderCol = $sortOptions[$sort]['col'];
    $sql .= " ORDER BY $orderCol $dir";
}

$clients = false;
$error = '';
try {
    if ($types !== '') {
        $stmt = $mysqli->prepare($sql);
        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $clients = $stmt->get_result();
        } else {
            $error = "Prepare failed: " . $mysqli->error;
        }
    } else {
        $clients = $mysqli->query($sql);
        if (!$clients) {
            $error = "Query failed: " . $mysqli->error;
        }
    }
} catch (Throwable $e) {
    $error = "Database error: " . $e->getMessage();
}

// ---------------------------------------------------------
// EXPORT CSV HANDLER
// ---------------------------------------------------------
if (isset($_GET['export']) && $_GET['export'] === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="client_data_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, [
        'Sl No.', 'Client Type', 'Country', 'Currency', 'Payment', 'Frequency', 'Y0J', 'Initial',
        'Client Name', 'Team Client Name', 'Invoice Name', 'Invoice Address', 'GST No.',
        'Email Invoice', 'Email Files', 'Payment Queries', 'Link', 'Contact Number',
        'Contact Person', 'Pay Mode', 'Remarks', 'Status'
    ]);
    if ($clients && $clients->num_rows > 0) {
        $sl = 0;
        while ($row = $clients->fetch_assoc()) {
            $sl++;
            $ct_val = trim((string)($row['client_team'] ?? 'UQ & XML'));
            if ($ct_val === '' || $ct_val === 'Common') $ct_val = 'UQ & XML';
            fputcsv($out, [
                $sl,
                $ct_val,
                $row['country'] ?? '',
                $row['currency'] ?? '',
                $row['payment'] ?? '',
                $row['frequency'] ?? '',
                $row['date'] ?? '',
                $row['initial'] ?? '',
                $row['client_name'] ?? '',
                $row['team_client_name'] ?? '',
                $row['company_name'] ?? '',
                $row['address'] ?? '',
                $row['gst_no'] ?? '',
                $row['invoice_email'] ?? '',
                $row['email_files'] ?? '',
                $row['email'] ?? '',
                $row['link'] ?? '',
                trim(($row['phone'] ?? '') . (!empty($row['additional_mobile']) ? ' / ' . $row['additional_mobile'] : '')),
                $row['contact_person'] ?? '',
                $row['payment_mode'] ?? '',
                $row['remarks'] ?? '',
                $row['status'] ?? 'Active',
            ]);
        }
    }
    fclose($out);
    exit;
}

$filteredCount = $clients ? $clients->num_rows : 0;
$exportParams = array_filter([
    'export' => 'csv',
    'q' => $q,
    'client_team' => $fclient_team,
    'status' => $fstatus,
    'sort' => $sort !== 'default' ? $sort : '',
], fn($v) => $v !== '');
$exportUrl = 'client_data.php?' . http_build_query($exportParams);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Client Data - Super Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <link rel="stylesheet" href="../custom_style.css?v=<?= file_exists(__DIR__ . '/../custom_style.css') ? filemtime(__DIR__ . '/../custom_style.css') : 1 ?>">
    <style>
        body {
            background: #f4f6f9;
            font-family: 'Inter', 'Segoe UI', system-ui, -apple-system, sans-serif;
        }
        .main-content {
            padding: 22px 26px;
            margin-top: 70px;
        }

        /* Header Banner */
        .page-title-container {
            background: linear-gradient(135deg, #5d666e 0%, #6c757d 100%) !important;
            color: #fff !important;
            padding: 16px 22px !important;
            border-radius: 14px !important;
            margin-bottom: 20px !important;
            display: flex !important;
            flex-wrap: wrap;
            justify-content: space-between !important;
            align-items: center !important;
            gap: 12px;
            box-shadow: 0 4px 14px rgba(108, 117, 125, 0.22);
        }
        .page-hero-title {
            display: flex;
            align-items: center;
            gap: 12px;
        }
        .page-hero-icon {
            width: 42px;
            height: 42px;
            border-radius: 10px;
            background: rgba(255, 255, 255, 0.16);
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            color: #fff !important;
        }
        .page-title-container h4 {
            margin: 0;
            font-size: 1.25rem;
            font-weight: 700;
            color: #fff !important;
        }
        .page-title-container p {
            margin: 2px 0 0;
            font-size: 0.82rem;
            color: rgba(255, 255, 255, 0.85) !important;
        }
        .btn-hero-white {
            background: #ffffff !important;
            color: #1e293b !important;
            border: 1px solid rgba(255, 255, 255, 0.9) !important;
            font-weight: 600;
        }
        .btn-hero-white:hover {
            background: #f8fafc !important;
            color: #0f172a !important;
        }

        /* Tinted KPI Card Backgrounds */
        html body .sys-kpi-grid .sys-kpi-card.kpi-blue {
            background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%) !important;
            border-color: #bfdbfe !important;
        }
        html body .sys-kpi-grid .sys-kpi-card.kpi-green {
            background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%) !important;
            border-color: #a7f3d0 !important;
        }
        html body .sys-kpi-grid .sys-kpi-card.kpi-amber {
            background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%) !important;
            border-color: #fde68a !important;
        }
        html body .sys-kpi-grid .sys-kpi-card.kpi-rose {
            background: linear-gradient(135deg, #fef2f2 0%, #fee2e2 100%) !important;
            border-color: #fecaca !important;
        }

        /* Filter & Surface Cards */
        .filter-card {
            background: #fff;
            border: 1px solid #e9ecef;
            border-radius: 12px;
            padding: 12px 16px;
            margin-bottom: 18px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.03);
        }
        .search-input-wrap {
            position: relative;
        }
        .search-input-wrap i {
            position: absolute;
            left: 12px;
            top: 50%;
            transform: translateY(-50%);
            color: #94a3b8;
            font-size: 0.85rem;
        }
        .search-input-wrap input {
            padding-left: 34px;
        }
        .surface-card {
            background: #fff;
            border: 1px solid #e9ecef;
            border-radius: 14px;
            box-shadow: 0 3px 14px rgba(15, 23, 42, 0.04);
            overflow: hidden;
        }
        .surface-card-header {
            background: #6c757d;
            color: #fff;
            padding: 12px 18px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-weight: 600;
            font-size: 0.95rem;
        }
        .count-pill {
            background: #fff;
            color: #334155;
            font-size: 0.75rem;
            font-weight: 700;
            padding: 4px 12px;
            border-radius: 999px;
        }

        /* Table */
        .client-table-wrap {
            max-height: 66vh;
            overflow: auto;
        }
        .client-table {
            width: 100%;
            font-size: 12px;
            margin-bottom: 0;
            border-collapse: separate;
            border-spacing: 0;
        }
        html body table.client-table thead {
            position: static !important;
        }
        html body table.client-table thead th {
            background-color: #6c757d !important;
            color: #fff !important;
            white-space: nowrap;
            text-transform: uppercase;
            font-size: 10.5px;
            font-weight: 700;
            letter-spacing: 0.4px;
            padding: 10px 9px;
            border-bottom: 1px solid #5a6268;
            position: sticky !important;
            top: 0 !important;
            z-index: 100 !important;
        }
        .client-table tbody td {
            padding: 9px 9px;
            vertical-align: middle;
            border-bottom: 1px solid #eef2f6;
            background: #fff;
            color: #334155;
            white-space: nowrap;
        }
        .client-table tbody tr:hover td {
            background-color: #f8fafc;
        }
        html body table.client-table thead th.sticky-sl {
            position: sticky !important;
            left: 0 !important;
            top: 0 !important;
            z-index: 120 !important;
            box-shadow: 4px 0 8px rgba(0, 0, 0, 0.12) !important;
        }
        html body table.client-table tbody td.sticky-sl {
            position: sticky !important;
            left: 0 !important;
            z-index: 10 !important;
            background: #fff !important;
            box-shadow: 4px 0 8px rgba(15, 23, 42, 0.05) !important;
        }
        html body table.client-table tbody tr:hover td.sticky-sl {
            background: #f8fafc !important;
        }
        html body table.client-table thead th.sticky-actions {
            position: sticky !important;
            right: 0 !important;
            top: 0 !important;
            z-index: 120 !important;
            box-shadow: -4px 0 8px rgba(0, 0, 0, 0.12) !important;
        }
        html body table.client-table tbody td.sticky-actions {
            position: sticky !important;
            right: 0 !important;
            z-index: 10 !important;
            background: #fff !important;
            box-shadow: -4px 0 8px rgba(15, 23, 42, 0.05) !important;
        }
        html body table.client-table tbody tr:hover td.sticky-actions {
            background: #f8fafc !important;
        }

        .status-pill {
            display: inline-block;
            padding: 3px 10px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 700;
        }
        .status-active { background: #dcfce7; color: #166534; }
        .status-passive { background: #fef3c7; color: #92400e; }
        .status-inactive { background: #fee2e2; color: #991b1b; }
        .btn-view-icon,
        .btn-edit-icon,
        .btn-delete-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 28px;
            height: 28px;
            border-radius: 7px;
            border: none;
            transition: all 0.16s ease;
        }
        .btn-view-icon {
            color: #0d6efd;
            background: rgba(13, 110, 253, 0.09);
        }
        .btn-view-icon:hover {
            background: #0d6efd;
            color: #fff;
            transform: translateY(-1px);
        }
        .btn-edit-icon {
            color: #d97706;
            background: rgba(245, 158, 11, 0.12);
        }
        .btn-edit-icon:hover {
            background: #f59e0b;
            color: #fff;
            transform: translateY(-1px);
        }
        .btn-delete-icon {
            color: #dc3545;
            background: rgba(220, 53, 69, 0.10);
        }
        .btn-delete-icon:hover {
            background: #dc3545;
            color: #fff;
            transform: translateY(-1px);
        }
        .form-section-title {
            font-size: 0.78rem;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            color: #475569;
            padding-bottom: 5px;
            border-bottom: 1px solid #e2e8f0;
            margin-top: 6px;
        }
    </style>
</head>
<body>
    <?php require 'header.php'; ?>

    <div class="main-content container-fluid">
        <?php if (!empty($_GET['msg'])): ?>
            <div class="alert alert-<?= h($_GET['type'] ?? 'info') ?> alert-dismissible fade show shadow-sm">
                <?= h($_GET['msg']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if ($error !== ''): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <?= h($error) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Page Banner -->
        <div class="page-title-container">
            <div class="page-hero-title">
                <span class="page-hero-icon"><i class="fas fa-address-book"></i></span>
                <div>
                    <h4>Client Data</h4>
                    <p>Live client directory synced with Sales TL Client Master</p>
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-hero-white btn-sm shadow-sm" data-bs-toggle="modal" data-bs-target="#importModal">
                    <i class="fas fa-file-import text-success me-1"></i> Import
                </button>
                <a href="<?= h($exportUrl) ?>" class="btn btn-hero-white btn-sm shadow-sm">
                    <i class="fas fa-file-export text-primary me-1"></i> Export
                </a>
                <button type="button" class="btn btn-success btn-sm fw-semibold shadow-sm" data-bs-toggle="modal" data-bs-target="#addClientModal">
                    <i class="fas fa-plus me-1"></i> Add Client
                </button>
            </div>
        </div>

        <!-- KPI Summary Cards -->
        <div class="sys-kpi-grid">
            <div class="sys-kpi-card kpi-blue" style="--kpi-accent: #2563eb; --kpi-accent-end: #1d4ed8;">
                <div class="sys-kpi-icon"><i class="fas fa-handshake"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Total Clients</div>
                    <div class="sys-kpi-value"><?= $stats['total'] ?></div>
                    <div class="sys-kpi-sub">All Sales TL records</div>
                </div>
            </div>
            <div class="sys-kpi-card kpi-green" style="--kpi-accent: #10b981; --kpi-accent-end: #059669;">
                <div class="sys-kpi-icon"><i class="fas fa-check-circle"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Active Clients</div>
                    <div class="sys-kpi-value"><?= $stats['active'] ?></div>
                    <div class="sys-kpi-sub">Currently active</div>
                </div>
            </div>
            <div class="sys-kpi-card kpi-amber" style="--kpi-accent: #f59e0b; --kpi-accent-end: #d97706;">
                <div class="sys-kpi-icon"><i class="fas fa-clock"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Passive Clients</div>
                    <div class="sys-kpi-value"><?= $stats['passive'] ?></div>
                    <div class="sys-kpi-sub">On hold / passive</div>
                </div>
            </div>
            <div class="sys-kpi-card kpi-rose" style="--kpi-accent: #ef4444; --kpi-accent-end: #dc2626;">
                <div class="sys-kpi-icon"><i class="fas fa-ban"></i></div>
                <div class="sys-kpi-body">
                    <div class="sys-kpi-label">Inactive Clients</div>
                    <div class="sys-kpi-value"><?= $stats['inactive'] ?></div>
                    <div class="sys-kpi-sub">Discontinued</div>
                </div>
            </div>
        </div>

        <!-- Filter Bar -->
        <div class="filter-card">
            <form method="get" class="row g-2 align-items-center">
                <div class="col-md-3">
                    <div class="search-input-wrap">
                        <i class="fas fa-search"></i>
                        <input type="text" name="q" class="form-control form-control-sm" placeholder="Search client, invoice, contact, GST, country..." value="<?= h($q) ?>">
                    </div>
                </div>
                <div class="col-6 col-md-2">
                    <select name="client_team" class="form-select form-select-sm">
                        <option value="">All Client Types</option>
                        <?php foreach (['UQ', 'XML', 'UQ & XML', 'WK', 'WK XML'] as $ctOpt): ?>
                            <option value="<?= h($ctOpt) ?>" <?= $fclient_team === $ctOpt ? 'selected' : '' ?>><?= h($ctOpt) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <select name="status" class="form-select form-select-sm">
                        <option value="">All Status</option>
                        <?php foreach (['Active', 'Passive', 'Inactive'] as $stOpt): ?>
                            <option value="<?= h($stOpt) ?>" <?= $fstatus === $stOpt ? 'selected' : '' ?>><?= h($stOpt) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <select name="sort" class="form-select form-select-sm">
                        <?php foreach ($sortOptions as $k => $opt): ?>
                            <option value="<?= h($k) ?>" <?= $sort === $k ? 'selected' : '' ?>><?= h($opt['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-auto d-flex align-items-center gap-2">
                    <button type="submit" class="btn btn-primary btn-sm text-nowrap">
                        <i class="fas fa-filter me-1"></i> Apply Filters
                    </button>
                    <a href="client_data.php" class="btn btn-outline-secondary btn-sm text-nowrap">
                        <i class="fas fa-undo me-1"></i> Reset
                    </a>
                </div>
            </form>
        </div>

        <!-- Client Data Table -->
        <div class="surface-card">
            <div class="surface-card-header">
                <span><i class="fas fa-list-ul me-2"></i>Client List</span>
                <span class="count-pill">Showing <?= $filteredCount ?> of <?= $stats['total'] ?></span>
            </div>
            <div class="client-table-wrap">
                <table class="table client-table align-middle">
                    <thead>
                        <tr>
                            <th class="text-center sticky-sl">Sl No.</th>
                            <th>Client Type</th>
                            <th>Country</th>
                            <th>Currency</th>
                            <th>Payment</th>
                            <th>Frequency</th>
                            <th>Y0J</th>
                            <th>Initial</th>
                            <th>Client Name</th>
                            <th>Team Client Name</th>
                            <th>Invoice Name</th>
                            <th>Invoice Address</th>
                            <th>GST No.</th>
                            <th>Email Invoice</th>
                            <th>Email Files</th>
                            <th>Payment Queries</th>
                            <th>Link</th>
                            <th>Contact Number</th>
                            <th>Contact Person</th>
                            <th>Pay Mode</th>
                            <th>Remarks</th>
                            <th>Status</th>
                            <th class="text-center sticky-actions">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($clients && $clients->num_rows > 0): $i = 0; ?>
                            <?php while ($row = $clients->fetch_assoc()): $i++; ?>
                                <?php
                                    $ct_val = trim((string)($row['client_team'] ?? 'UQ & XML'));
                                    if ($ct_val === '' || $ct_val === 'Common') $ct_val = 'UQ & XML';
                                    $st_val = trim((string)($row['status'] ?? 'Active'));
                                    $st_cls = 'status-active';
                                    if ($st_val === 'Passive') $st_cls = 'status-passive';
                                    elseif ($st_val === 'Inactive') $st_cls = 'status-inactive';
                                ?>
                                <tr>
                                    <td class="text-center text-muted fw-semibold sticky-sl"><?= $i ?></td>
                                    <td><span class="badge bg-light text-dark border"><?= h($ct_val) ?></span></td>
                                    <td><span class="badge bg-light text-dark border"><?= cellVal($row['country']) ?></span></td>
                                    <td class="fw-bold"><?= cellVal($row['currency'] ?? '') ?></td>
                                    <td><?= cellVal($row['payment'] ?? '') ?></td>
                                    <td><?= cellVal($row['frequency'] ?? '') ?></td>
                                    <td>
                                        <?php if (!empty($row['date'])): ?>
                                            <span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25"><?= h($row['date']) ?></span>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><strong><?= cellVal($row['initial']) ?></strong></td>
                                    <td class="fw-bold text-primary"><?= cellVal($row['client_name']) ?></td>
                                    <td><?= cellVal($row['team_client_name'] ?? '') ?></td>
                                    <td><?= cellVal($row['company_name']) ?></td>
                                    <td>
                                        <?php if (trim((string)($row['address'] ?? '')) !== ''): ?>
                                            <span class="d-inline-block text-truncate text-muted" style="max-width: 170px;" title="<?= h($row['address']) ?>">
                                                <?= h($row['address']) ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= cellVal($row['gst_no'] ?? '') ?></td>
                                    <td><?= cellVal($row['invoice_email']) ?></td>
                                    <td><?= cellVal($row['email_files']) ?></td>
                                    <td><?= cellVal($row['email']) ?></td>
                                    <td>
                                        <?php if (!empty($row['link'])): ?>
                                            <?php $href = preg_match('~^https?://~i', $row['link']) ? $row['link'] : 'http://' . $row['link']; ?>
                                            <a href="<?= h($href) ?>" target="_blank" rel="noopener noreferrer" class="text-decoration-none">
                                                <i class="fas fa-external-link-alt text-primary me-1"></i><?= h($row['link']) ?>
                                            </a>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?= cellVal($row['phone']) ?>
                                        <?php if (trim((string)($row['additional_mobile'] ?? '')) !== ''): ?>
                                            <br><small class="text-muted"><?= h($row['additional_mobile']) ?></small>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= cellVal($row['contact_person']) ?></td>
                                    <td><?= cellVal($row['payment_mode'] ?? '') ?></td>
                                    <td>
                                        <?php if (trim((string)($row['remarks'] ?? '')) !== ''): ?>
                                            <span class="d-inline-block text-truncate text-muted" style="max-width: 170px;" title="<?= h($row['remarks']) ?>">
                                                <?= h($row['remarks']) ?>
                                            </span>
                                        <?php else: ?>
                                            <span class="text-muted">—</span>
                                        <?php endif; ?>
                                    </td>
                                    <td><span class="status-pill <?= $st_cls ?>"><?= h($st_val) ?></span></td>
                                    <td class="text-center sticky-actions">
                                        <div class="d-flex justify-content-center align-items-center gap-1">
                                            <button type="button"
                                                    class="btn-view-icon"
                                                    title="View Full Client Details"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#clientDetailModal"
                                                    data-client="<?= h(json_encode($row, JSON_UNESCAPED_UNICODE)) ?>">
                                                <i class="fas fa-eye"></i>
                                            </button>
                                            <button type="button"
                                                    class="btn-edit-icon"
                                                    title="Edit Client"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#editClientModal"
                                                    data-client="<?= h(json_encode($row, JSON_UNESCAPED_UNICODE)) ?>">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <form method="post" onsubmit="return confirm('Delete client <?= h(addslashes($row['client_name'])) ?>?')" style="display:inline;">
                                                <input type="hidden" name="action" value="delete">
                                                <input type="hidden" name="client_id" value="<?= (int)$row['client_id'] ?>">
                                                <button type="submit" class="btn-delete-icon" title="Delete Client">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="23" class="text-center text-muted py-5">
                                    <i class="fas fa-address-book fa-2x mb-2 d-block opacity-50"></i>
                                    No client records found.
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Add Client Modal -->
    <div class="modal fade" id="addClientModal" tabindex="-1">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-0 shadow">
                <form method="post">
                    <input type="hidden" name="action" value="add">
                    <div class="modal-header text-white" style="background-color: #6c757d;">
                        <h5 class="modal-title fw-bold text-white"><i class="fas fa-user-plus me-2"></i>Add New Client</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div class="row g-3">
                            <div class="col-12"><div class="form-section-title">Basic &amp; Team Information</div></div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">Client Name <span class="text-danger">*</span></label>
                                <input type="text" name="client_name" class="form-control form-control-sm" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">Team Client Name</label>
                                <input type="text" name="team_client_name" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small fw-bold">Client Type</label>
                                <select name="client_team" class="form-select form-select-sm">
                                    <option value="UQ & XML">UQ &amp; XML</option>
                                    <option value="UQ">UQ</option>
                                    <option value="XML">XML</option>
                                    <option value="WK">WK</option>
                                    <option value="WK XML">WK XML</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small fw-bold">Initial</label>
                                <input type="text" name="initial" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small fw-bold">Status</label>
                                <select name="status" class="form-select form-select-sm">
                                    <option value="Active">Active</option>
                                    <option value="Passive">Passive</option>
                                    <option value="Inactive">Inactive</option>
                                </select>
                            </div>

                            <div class="col-12"><div class="form-section-title">Billing, Location &amp; Payment</div></div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">Invoice Name</label>
                                <input type="text" name="company_name" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">GST No.</label>
                                <input type="text" name="gst_no" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small fw-bold">Country</label>
                                <input type="text" name="country" id="addCountry" class="form-control form-control-sm" value="India">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small fw-bold">Currency</label>
                                <input type="text" name="currency" id="addCurrency" class="form-control form-control-sm" value="INR">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small fw-bold">Y0J (Year)</label>
                                <input type="text" name="date" class="form-control form-control-sm" value="<?= date('Y') ?>">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">Payment</label>
                                <input type="text" name="payment" class="form-control form-control-sm" placeholder="e.g. Net 30">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">Frequency</label>
                                <input type="text" name="frequency" class="form-control form-control-sm" placeholder="e.g. Monthly">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">Pay Mode</label>
                                <input type="text" name="payment_mode" class="form-control form-control-sm" placeholder="e.g. Bank / PayPal">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">Link</label>
                                <input type="text" name="link" class="form-control form-control-sm" placeholder="https://...">
                            </div>
                            <div class="col-md-12">
                                <label class="form-label small fw-bold">Invoice Address</label>
                                <input type="text" name="address" class="form-control form-control-sm">
                            </div>

                            <div class="col-12"><div class="form-section-title">Contact &amp; Emails</div></div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">Contact Person</label>
                                <input type="text" name="contact_person" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">Contact Number</label>
                                <input type="text" name="phone" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">Email Invoice</label>
                                <input type="email" name="invoice_email" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">Email Files</label>
                                <input type="email" name="email_files" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold">Payment Queries Email</label>
                                <input type="email" name="email" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-8">
                                <label class="form-label small fw-bold">Remarks</label>
                                <input type="text" name="remarks" class="form-control form-control-sm">
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary btn-sm px-4">
                            <i class="fas fa-save me-1"></i> Save Client
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Import Clients Modal -->
    <div class="modal fade" id="importModal" tabindex="-1">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content border-0 shadow">
                <form method="post" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="import_excel">
                    <div class="modal-header text-white" style="background-color: #6c757d;">
                        <h5 class="modal-title fw-bold text-white"><i class="fas fa-file-excel me-2"></i>Import Clients from Excel / CSV</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div class="row align-items-end g-3 mb-3 bg-light p-3 rounded border">
                            <div class="col-md-8">
                                <label class="form-label fw-bold small text-dark">Select Excel / CSV File (.xlsx, .xls, .csv)</label>
                                <input type="file" name="excel_file" class="form-control form-control-sm" accept=".xlsx,.xls,.csv" required>
                            </div>
                            <div class="col-md-4">
                                <button type="button" class="btn btn-success btn-sm w-100" onclick="downloadSample()">
                                    <i class="fas fa-download me-1"></i> Download Sample
                                </button>
                            </div>
                        </div>
                        <div class="alert alert-secondary small mb-0">
                            <strong>22-Column Order:</strong><br>
                            1. Sl No., 2. Client Type, 3. Country, 4. Currency, 5. Payment, 6. Frequency, 7. Y0J, 8. Initial, 9. Client Name (Required), 10. Team Client Name, 11. Invoice Name, 12. Invoice Address, 13. GST No., 14. Email Invoice, 15. Email Files, 16. Payment Queries, 17. Link, 18. Contact Number, 19. Contact Person, 20. Pay Mode, 21. Remarks, 22. Status
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-dark btn-sm px-4">
                            <i class="fas fa-cloud-upload-alt me-1"></i> Import Data
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Edit Client Modal -->
    <div class="modal fade" id="editClientModal" tabindex="-1">
        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-0 shadow">
                <form method="post">
                    <input type="hidden" name="action" value="edit">
                    <input type="hidden" name="client_id" id="edit_client_id">
                    <div class="modal-header text-white" style="background-color: #6c757d;">
                        <h5 class="modal-title fw-bold text-white"><i class="fas fa-edit me-2"></i>Edit Client</h5>
                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body p-4">
                        <div class="row g-3">
                            <div class="col-12"><div class="form-section-title">Basic &amp; Team Information</div></div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">Client Name <span class="text-danger">*</span></label>
                                <input type="text" name="client_name" id="edit_client_name" class="form-control form-control-sm" required>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">Team Client Name</label>
                                <input type="text" name="team_client_name" id="edit_team_client_name" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small fw-bold">Client Type</label>
                                <select name="client_team" id="edit_client_team" class="form-select form-select-sm">
                                    <option value="UQ & XML">UQ &amp; XML</option>
                                    <option value="UQ">UQ</option>
                                    <option value="XML">XML</option>
                                    <option value="WK">WK</option>
                                    <option value="WK XML">WK XML</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small fw-bold">Initial</label>
                                <input type="text" name="initial" id="edit_initial" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small fw-bold">Status</label>
                                <select name="status" id="edit_status" class="form-select form-select-sm">
                                    <option value="Active">Active</option>
                                    <option value="Passive">Passive</option>
                                    <option value="Inactive">Inactive</option>
                                </select>
                            </div>

                            <div class="col-12"><div class="form-section-title">Billing, Location &amp; Payment</div></div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">Invoice Name</label>
                                <input type="text" name="company_name" id="edit_company_name" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">GST No.</label>
                                <input type="text" name="gst_no" id="edit_gst_no" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small fw-bold">Country</label>
                                <input type="text" name="country" id="edit_country" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small fw-bold">Currency</label>
                                <input type="text" name="currency" id="edit_currency" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small fw-bold">Y0J (Year)</label>
                                <input type="text" name="date" id="edit_date" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">Payment</label>
                                <input type="text" name="payment" id="edit_payment" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">Frequency</label>
                                <input type="text" name="frequency" id="edit_frequency" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">Pay Mode</label>
                                <input type="text" name="payment_mode" id="edit_payment_mode" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">Link</label>
                                <input type="text" name="link" id="edit_link" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-12">
                                <label class="form-label small fw-bold">Invoice Address</label>
                                <input type="text" name="address" id="edit_address" class="form-control form-control-sm">
                            </div>

                            <div class="col-12"><div class="form-section-title">Contact &amp; Emails</div></div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">Contact Person</label>
                                <input type="text" name="contact_person" id="edit_contact_person" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">Contact Number</label>
                                <input type="text" name="phone" id="edit_phone" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">Email Invoice</label>
                                <input type="email" name="invoice_email" id="edit_invoice_email" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-bold">Email Files</label>
                                <input type="email" name="email_files" id="edit_email_files" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-bold">Payment Queries Email</label>
                                <input type="email" name="email" id="edit_email" class="form-control form-control-sm">
                            </div>
                            <div class="col-md-8">
                                <label class="form-label small fw-bold">Remarks</label>
                                <input type="text" name="remarks" id="edit_remarks" class="form-control form-control-sm">
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer bg-light">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary btn-sm px-4">
                            <i class="fas fa-save me-1"></i> Update Client
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Client Detail Modal -->
    <div class="modal fade" id="clientDetailModal" tabindex="-1">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content border-0 shadow">
                <div class="modal-header text-white" style="background-color: #6c757d;">
                    <h5 class="modal-title fw-bold text-white"><i class="fas fa-user-tie me-2"></i><span id="modalClientTitle">Client Details</span></h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="row g-3" id="modalClientBody"></div>
                </div>
                <div class="modal-footer bg-light">
                    <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
    function downloadSample() {
        const sampleContent = "Sl No.,Client Type,Country,Currency,Payment,Frequency,Y0J,Initial,Client Name,Team Client name,Invoice name,Invoice address,GST No.,Email Invoice,Email Files,Payment Queries,Link,Contact Number,Contact Person,Pay Mode,Remarks,Status\n" +
                              "1,UQ,India,INR,Net 30,Monthly,2026,ABC,ABC Corp,Team Alpha,ABC Inc.,123 Main St Tamilnadu,22AAAAA0000A1Z5,inv@abc.com,files@abc.com,pay@abc.com,https://abc.com,9876543210,John Doe,Bank,Standard client,Active";
        const blob = new Blob([sampleContent], { type: 'text/csv;charset=utf-8;' });
        const url = window.URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'sample_client_import.csv';
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        window.URL.revokeObjectURL(url);
    }

    document.getElementById('editClientModal').addEventListener('show.bs.modal', function (event) {
        const btn = event.relatedTarget;
        const data = JSON.parse(btn.getAttribute('data-client') || '{}');
        document.getElementById('edit_client_id').value = data.client_id || '';
        document.getElementById('edit_client_name').value = data.client_name || '';
        document.getElementById('edit_team_client_name').value = data.team_client_name || '';
        const ct = (!data.client_team || data.client_team === 'Common') ? 'UQ & XML' : data.client_team;
        document.getElementById('edit_client_team').value = ct;
        document.getElementById('edit_initial').value = data.initial || '';
        document.getElementById('edit_status').value = data.status || 'Active';
        document.getElementById('edit_company_name').value = data.company_name || '';
        document.getElementById('edit_gst_no').value = data.gst_no || '';
        document.getElementById('edit_country').value = data.country || '';
        document.getElementById('edit_currency').value = data.currency || '';
        document.getElementById('edit_date').value = data.date || '';
        document.getElementById('edit_payment').value = data.payment || '';
        document.getElementById('edit_frequency').value = data.frequency || '';
        document.getElementById('edit_payment_mode').value = data.payment_mode || '';
        document.getElementById('edit_link').value = data.link || '';
        document.getElementById('edit_address').value = data.address || '';
        document.getElementById('edit_contact_person').value = data.contact_person || '';
        document.getElementById('edit_phone').value = data.phone || '';
        document.getElementById('edit_invoice_email').value = data.invoice_email || '';
        document.getElementById('edit_email_files').value = data.email_files || '';
        document.getElementById('edit_email').value = data.email || '';
        document.getElementById('edit_remarks').value = data.remarks || '';
    });

    document.getElementById('clientDetailModal').addEventListener('show.bs.modal', function (event) {
        const btn = event.relatedTarget;
        const data = JSON.parse(btn.getAttribute('data-client') || '{}');
        document.getElementById('modalClientTitle').textContent = data.client_name || 'Client Details';

        const fields = [
            ['Client Type', data.client_team || 'UQ & XML'],
            ['Status', data.status],
            ['Initial', data.initial],
            ['Team Client Name', data.team_client_name],
            ['Country', data.country],
            ['Currency', data.currency],
            ['Payment', data.payment],
            ['Frequency', data.frequency],
            ['Y0J', data.date],
            ['Pay Mode', data.payment_mode],
            ['Invoice Name', data.company_name],
            ['GST No.', data.gst_no],
            ['Invoice Address', data.address],
            ['Additional Address', data.additional_address],
            ['Contact Person', data.contact_person],
            ['Contact Number', [data.phone, data.additional_mobile].filter(Boolean).join(' / ')],
            ['Email Invoice', data.invoice_email],
            ['Email Files', data.email_files],
            ['Payment Queries', data.email],
            ['PayPal Email', data.paypal_email],
            ['Link', data.link],
            ['NDA', data.nda],
            ['Preferred Comm.', data.preferred_communication],
            ['Preferred Language', data.preferred_language],
            ['Remarks', data.remarks]
        ];

        const container = document.getElementById('modalClientBody');
        container.innerHTML = '';
        fields.forEach(([label, val]) => {
            const col = document.createElement('div');
            col.className = 'col-md-6';
            const clean = (val !== null && val !== undefined && String(val).trim() !== '') ? String(val) : '—';
            col.innerHTML = `<div class="p-2 rounded border bg-light h-100">
                <div class="text-uppercase text-muted fw-bold" style="font-size: 10.5px;">${label}</div>
                <div class="fw-semibold text-dark mt-1" style="font-size: 13px; word-break: break-word;"></div>
            </div>`;
            col.querySelector('div.fw-semibold').textContent = clean;
            container.appendChild(col);
        });
    });
    </script>
</body>
</html>
