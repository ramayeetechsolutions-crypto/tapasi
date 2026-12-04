<?php
require 'db.php';
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);
if (session_status() === PHP_SESSION_NONE) { session_start(); }

// Auto-migrate publisher_master status column from ENUM to VARCHAR(50) so status sync never fails
try {
    $checkPubStatus = $mysqli->query("SHOW COLUMNS FROM `publisher_master` LIKE 'status'");
    if ($checkPubStatus && ($sRow = $checkPubStatus->fetch_assoc())) {
        if (stripos($sRow['Type'], 'enum') !== false) {
            $mysqli->query("ALTER TABLE `publisher_master` MODIFY COLUMN `status` VARCHAR(50) DEFAULT 'Active'");
        }
    }
    $checkClientTeam = $mysqli->query("SHOW COLUMNS FROM `client_master` LIKE 'client_team'");
    if ($checkClientTeam && $checkClientTeam->num_rows === 0) {
        $mysqli->query("ALTER TABLE `client_master` ADD COLUMN `client_team` VARCHAR(20) NOT NULL DEFAULT 'Common' AFTER `team_client_name`");
    }
} catch (Throwable $e) {}

// Include SimpleXLSX library for Excel import
$libPath = dirname(__DIR__) . '/simplexlsx-master/src/SimpleXLSX.php';
if (!file_exists($libPath)) $libPath = dirname(__DIR__) . '/simplexlsx-master/SimpleXLSX.php';
if (!file_exists($libPath)) $libPath = 'simplexlsx-master/src/SimpleXLSX.php';
if (!file_exists($libPath)) $libPath = 'simplexlsx-master/SimpleXLSX.php';

// Helper functions
function h($s){ return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function redirect_with($params =[]) {
    $base = 'client_master.php';
    if (!empty($params)) $base .= '?' . http_build_query($params);
    header("Location: $base");
    exit;
}

// ---------------------------------------------------------
// EXCEL IMPORT HANDLER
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
                redirect_with(['msg' => 'SimpleXLSX library not found. Please install it.', 'type' => 'danger']);
            }
            require_once $libPath;
            $xlsx = Shuchkin\SimpleXLSX::parse($_FILES['excel_file']['tmp_name']);
            if ($xlsx) {
                $rows = $xlsx->rows();
            }
        }

        if ($rows !== null) {
            $count_added = 0;
            $count_updated = 0;
            $count_skipped = 0;
            $errors =[];

            // Detect whether Client Type is in Column B (index 1) or legacy Column V (index 21)
            $header_col_1 = strtolower(trim((string)($rows[0][1] ?? '')));
            $client_type_front = (strpos($header_col_1, 'client type') !== false || strpos($header_col_1, 'client_type') !== false);

            foreach ($rows as $k => $r) {
                if ($k === 0) continue; // Skip Header row

                try {
                    if ($client_type_front) {
                        $client_team_raw = trim($r[1] ?? 'Common'); // B: Client Type
                        $off = 1;
                    } else {
                        $client_team_raw = trim($r[21] ?? 'Common'); // V: Legacy Client Type
                        $off = 0;
                    }
                    if ($client_team_raw === 'Common') $client_team_raw = 'UQ & XML';
                    $client_team = in_array($client_team_raw, ['UQ', 'XML', 'UQ & XML', 'WK', 'WK XML'], true) ? $client_team_raw : 'UQ & XML';

                    $country = trim($r[1 + $off] ?? 'India');         // Country
                    $currency = trim($r[2 + $off] ?? '');             // Currency
                    $payment = trim($r[3 + $off] ?? '');              // Payment
                    $frequency = trim($r[4 + $off] ?? '');            // Frequency
                    
                    // Handle Y0J (Year Only)
                    $date_raw = $r[5 + $off] ?? '';
                    $date = date('Y'); // Default to current year
                    if (!empty($date_raw)) {
                        if (is_numeric($date_raw)) {
                            if ($date_raw >= 1900 && $date_raw <= 2100) {
                                $date = $date_raw;
                            } else {
                                $unix = ($date_raw - 25569) * 86400;
                                $date = gmdate("Y", (int)$unix);
                            }
                        } else {
                            $ts = strtotime($date_raw);
                            if ($ts !== false) {
                                $date = date('Y', $ts);
                            } else {
                                $date = substr(trim($date_raw), 0, 4);
                            }
                        }
                    }

                    $initial = trim($r[6 + $off] ?? '');              // Initial
                    $client_name = trim($r[7 + $off] ?? '');          // Client Name
                    $team_client_name = trim($r[8 + $off] ?? '');     // Team Client name
                    $company_name = trim($r[9 + $off] ?? '');         // Invoice name
                    $address = trim($r[10 + $off] ?? '');             // Invoice address
                    $gst_no = trim($r[11 + $off] ?? '');              // GST No.
                    $invoice_email = trim($r[12 + $off] ?? '');       // Email Invoice
                    $email_files = trim($r[13 + $off] ?? '');         // Email Files
                    $email = trim($r[14 + $off] ?? '');               // Payment Queries
                    $link = trim($r[15 + $off] ?? '');                // Link
                    $phone = trim($r[16 + $off] ?? '');               // Contact Number
                    $contact_person = trim($r[17 + $off] ?? '');      // Contact Person
                    $payment_mode = trim($r[18 + $off] ?? '');        // Pay Mode
                    $remarks = trim($r[19 + $off] ?? '');             // Remarks
                    $status = trim($r[20 + $off] ?? 'Active');        // Status

                    // Created Date is handled automatically now since it's removed from excel
                    $created_date = date('Y-m-d H:i:s');

                    if (empty($client_name)) {
                        $count_skipped++;
                        continue;
                    }
                    if (empty($country)) $country = 'India';
                    if (empty($currency)) $currency = ($country === 'India' ? 'INR' : 'USD');
                    if (empty($status)) $status = 'Active';
                    
                    // Escape all string variables to prevent SQL break on special characters/quotes
                    $e_client_name = $mysqli->real_escape_string($client_name);
                    $e_team_client_name = $mysqli->real_escape_string($team_client_name);
                    $e_client_team = $mysqli->real_escape_string($client_team);
                    $e_initial = $mysqli->real_escape_string($initial);
                    $e_company_name = $mysqli->real_escape_string($company_name);
                    $e_contact_person = $mysqli->real_escape_string($contact_person);
                    $e_email = $mysqli->real_escape_string($email);
                    $e_email_files = $mysqli->real_escape_string($email_files);
                    $e_invoice_email = $mysqli->real_escape_string($invoice_email);
                    $e_phone = $mysqli->real_escape_string($phone);
                    $e_address = $mysqli->real_escape_string($address);
                    $e_gst_no = $mysqli->real_escape_string($gst_no);
                    $e_country = $mysqli->real_escape_string($country);
                    $e_remarks = $mysqli->real_escape_string($remarks);
                    $e_status = $mysqli->real_escape_string($status);
                    $e_currency = $mysqli->real_escape_string($currency);
                    $e_date = $mysqli->real_escape_string($date);
                    $e_payment = $mysqli->real_escape_string($payment);
                    $e_frequency = $mysqli->real_escape_string($frequency);
                    $e_link = $mysqli->real_escape_string($link);
                    $e_payment_mode = $mysqli->real_escape_string($payment_mode);
                    $e_created_date = $mysqli->real_escape_string($created_date);

                    $check_stmt = $mysqli->prepare("SELECT client_id FROM client_master WHERE client_name = ?");
                    $check_stmt->bind_param("s", $client_name);
                    $check_stmt->execute();
                    $check_stmt->store_result();
                    
                    if ($check_stmt->num_rows > 0) {
                        $sql = "UPDATE client_master SET 
                                team_client_name = '$e_team_client_name', client_team = '$e_client_team', initial = '$e_initial', company_name = '$e_company_name', contact_person = '$e_contact_person', 
                                email = '$e_email', email_files = '$e_email_files', invoice_email = '$e_invoice_email', 
                                phone = '$e_phone', address = '$e_address', gst_no = '$e_gst_no', country = '$e_country', remarks = '$e_remarks', 
                                status = '$e_status', currency = '$e_currency', 
                                date = '$e_date', payment = '$e_payment', frequency = '$e_frequency', link = '$e_link', payment_mode = '$e_payment_mode',
                                updated_date = NOW()
                                WHERE client_name = '$e_client_name'";
                        
                        if ($mysqli->query($sql)) {
                            $count_updated++;
                        } else {
                            $errors[] = "Row " . ($k + 1) . ": Update error - " . $mysqli->error;
                            $count_skipped++;
                        }
                    } else {
                        $sql = "INSERT INTO client_master 
                                (client_name, team_client_name, client_team, initial, company_name, contact_person, email, email_files, 
                                invoice_email, phone, address, country, remarks, 
                                status, currency, date, payment, frequency, link, payment_mode, created_date, 
                                general_email, production_email, additional_mobile, additional_address, 
                                preferred_communication, preferred_language, paypal_email, nda, 
                                word_rate, page_rate, math_rate, ref_rate, gst_no, template, tds_percentage, igst) 
                                VALUES 
                                ('$e_client_name', '$e_team_client_name', '$e_client_team', '$e_initial', '$e_company_name', '$e_contact_person', '$e_email', '$e_email_files', 
                                '$e_invoice_email', '$e_phone', '$e_address', '$e_country', '$e_remarks', 
                                '$e_status', '$e_currency', '$e_date', '$e_payment', '$e_frequency', '$e_link', '$e_payment_mode', '$e_created_date', 
                                '', '', '', '', 'Email', 'English', '', '', 0, 0, 0, 0, '$e_gst_no', '', 0, 0)";
                        if ($mysqli->query($sql)) {
                            $count_added++;
                        } else {
                            $errors[] = "Row " . ($k + 1) . ": Insert error - " . $mysqli->error;
                            $count_skipped++;
                        }
                    }
                    $check_stmt->close();
                } catch (Exception $e) {
                    $errors[] = "Row " . ($k + 1) . ": Processing error - " . $e->getMessage();
                    $count_skipped++;
                }  
            }      
            
            $msg = "Process Complete.<br>";
            $msg .= "<strong>Imported:</strong> $count_added new clients.<br>";
            $msg .= "<strong>Updated:</strong> $count_updated existing clients.<br>";
            $msg .= "<strong>Skipped:</strong> $count_skipped rows.";
            
            if (!empty($errors)) {
                $msg .= "<br><small class='text-danger'>" . implode("<br>", array_slice($errors, 0, 5)) . "</small>";
                if (count($errors) > 5) {
                    $msg .= "<br>... and " . (count($errors) - 5) . " more errors.";
                }
            }
            
            $type = ($count_added > 0 || $count_updated > 0) ? 'success' : 'warning';
            redirect_with(['msg' => $msg, 'type' => $type]);
            
        } else {
            redirect_with(['msg' => 'Failed to parse Excel file. Please check the file format.', 'type' => 'danger']);
        }
    } else {
        redirect_with(['msg' => 'No file uploaded or file error.', 'type' => 'danger']);
    }
    exit;
}

// ---------------------------------------------------------
// MANUAL FORM SUBMISSIONS (Add/Edit/Delete/Toggle)
// ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $client_name = trim($_POST['client_name'] ?? '');

    if (($action === 'add' || $action === 'edit') && $client_name === '') {
        redirect_with(['msg'=>'Client Name is required.','type'=>'danger']);
    }

    if ($action === 'add') {
        $client_name = $mysqli->real_escape_string(trim($_POST['client_name'] ?? ''));
        $team_client = $mysqli->real_escape_string(trim($_POST['team_client_name'] ?? ''));
        $initial = $mysqli->real_escape_string(trim($_POST['initial'] ?? ''));
        $company = $mysqli->real_escape_string(trim($_POST['company_name'] ?? ''));
        $contact = $mysqli->real_escape_string(trim($_POST['contact_person'] ?? ''));
        $email = $mysqli->real_escape_string(trim($_POST['email'] ?? ''));
        $general_email = $mysqli->real_escape_string(trim($_POST['general_email'] ?? ''));
        $invoice_email = $mysqli->real_escape_string(trim($_POST['invoice_email'] ?? ''));
        $production_email = $mysqli->real_escape_string(trim($_POST['production_email'] ?? ''));
        $phone = $mysqli->real_escape_string(trim($_POST['phone'] ?? ''));
        $additional_mobile = $mysqli->real_escape_string(trim($_POST['additional_mobile'] ?? ''));
        $address = $mysqli->real_escape_string(trim($_POST['address'] ?? ''));
        $gst_no = $mysqli->real_escape_string(trim($_POST['gst_no'] ?? ''));
        $additional_address = $mysqli->real_escape_string(trim($_POST['additional_address'] ?? ''));
        $country = $mysqli->real_escape_string(trim($_POST['country'] ?? 'India'));
        $pref = $mysqli->real_escape_string(trim($_POST['preferred_communication'] ?? ''));
        $language = $mysqli->real_escape_string(trim($_POST['preferred_language'] ?? ''));
        $paypal_email = $mysqli->real_escape_string(trim($_POST['paypal_email'] ?? ''));
        $currency = $mysqli->real_escape_string(trim($_POST['currency'] ?? ($country === 'India' ? 'INR' : 'USD')));
        $date = $mysqli->real_escape_string(trim($_POST['date'] ?? date('Y')));
        $remarks = $mysqli->real_escape_string(trim($_POST['remarks'] ?? ''));
        
        $payment = $mysqli->real_escape_string(trim($_POST['payment'] ?? ''));
        $frequency = $mysqli->real_escape_string(trim($_POST['frequency'] ?? ''));
        $link = $mysqli->real_escape_string(trim($_POST['link'] ?? ''));
        $payment_mode = $mysqli->real_escape_string(trim($_POST['payment_mode'] ?? ''));
        $client_team = trim($_POST['client_team'] ?? 'UQ & XML');
        if ($client_team === 'Common') $client_team = 'UQ & XML';
        if (!in_array($client_team, ['UQ', 'XML', 'UQ & XML', 'WK', 'WK XML'], true)) {
            $client_team = 'UQ & XML';
        }
        $client_team = $mysqli->real_escape_string($client_team);
        $status = trim($_POST['status'] ?? 'Active');
        if (!in_array($status, ['Active', 'Passive', 'Inactive'])) {
            $status = 'Active';
        }
        $status = $mysqli->real_escape_string($status);

        $word_rate = floatval($_POST['word_rate'] ?? 0);
        $page_rate = floatval($_POST['page_rate'] ?? 0);
        $math_rate = floatval($_POST['math_rate'] ?? 0);
        $ref_rate = floatval($_POST['ref_rate'] ?? 0);

        $sql = "INSERT INTO client_master 
            (client_name, team_client_name, client_team, initial, company_name, contact_person, email, general_email, invoice_email, production_email, phone, additional_mobile, address, gst_no, additional_address, country, remarks, paypal_email, preferred_communication, preferred_language, created_date, status, word_rate, page_rate, math_rate, ref_rate, currency, date, payment, frequency, link, payment_mode, template, tds_percentage, igst) 
            VALUES (
                '$client_name', 
                '$team_client',
                '$client_team',
                '$initial', 
                '$company', 
                '$contact', 
                '$email', 
                '$general_email', 
                '$invoice_email', 
                '$production_email', 
                '$phone', 
                '$additional_mobile', 
                '$address', 
                '$gst_no',
                '$additional_address', 
                '$country', 
                '$remarks', 
                '$paypal_email', 
                '$pref', 
                '$language', 
                NOW(), 
                '$status', 
                $word_rate, 
                $page_rate, 
                $math_rate, 
                $ref_rate, 
                '$currency',
                '$date',
                '$payment',
                '$frequency',
                '$link',
                '$payment_mode',
                '',
                0,
                0
            )";
        
        if ($mysqli->query($sql)) {
            redirect_with(['msg'=>'Client added successfully!','type'=>'success']);
        } else {
            redirect_with(['msg'=>'Error adding client: ' . $mysqli->error,'type'=>'danger']);
        }
    }
    
    if ($action === 'edit') {
        $id = (int)($_POST['client_id'] ?? 0);
        if ($id > 0) {
            $client_name = trim($_POST['client_name'] ?? '');
            $team_client = trim($_POST['team_client_name'] ?? '');
            $initial = trim($_POST['initial'] ?? '');
            $company = trim($_POST['company_name'] ?? '');
            $contact = trim($_POST['contact_person'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $general_email = trim($_POST['general_email'] ?? '');
            $invoice_email = trim($_POST['invoice_email'] ?? '');
            $production_email = trim($_POST['production_email'] ?? '');
            $phone = trim($_POST['phone'] ?? '');
            $additional_mobile = trim($_POST['additional_mobile'] ?? '');
            $address = trim($_POST['address'] ?? '');
            $gst_no = trim($_POST['gst_no'] ?? '');
            $additional_address = trim($_POST['additional_address'] ?? '');
            $country = trim($_POST['country'] ?? 'India');
            $pref = trim($_POST['preferred_communication'] ?? '');
            $language = trim($_POST['preferred_language'] ?? '');
            $paypal_email = trim($_POST['paypal_email'] ?? '');
            $ref_rate = (float)($_POST['ref_rate'] ?? 0);
            $date = trim($_POST['date'] ?? date('Y'));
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
            if (!in_array($status, ['Active', 'Passive', 'Inactive'])) {
                $status = 'Active';
            }
            
            $currency = trim($_POST['currency'] ?? ($country === 'India' ? 'INR' : 'USD'));
            $word_rate = floatval($_POST['word_rate'] ?? 0);
            $page_rate = floatval($_POST['page_rate'] ?? 0);
            $math_rate = floatval($_POST['math_rate'] ?? 0);

            $stmt = $mysqli->prepare("UPDATE client_master SET
                client_name=?, team_client_name=?, client_team=?, initial=?, company_name=?, contact_person=?, email=?, general_email=?, invoice_email=?, production_email=?,
                phone=?, additional_mobile=?, address=?, gst_no=?, additional_address=?, country=?, preferred_communication=?, preferred_language=?,
                word_rate=?, page_rate=?, math_rate=?, ref_rate=?, currency=?, paypal_email=?, date=?,
                payment=?, frequency=?, link=?, payment_mode=?, remarks=?, status=?
                WHERE client_id=?");
            
            if (!$stmt) {
                redirect_with(['msg'=>'Database error: ' . $mysqli->error,'type'=>'danger']);
            }
            
            // Total 32 Params
            $stmt->bind_param(
                "ssssssssssssssssssddddsssssssssi",
                $client_name,          // 1: s
                $team_client,          // 2: s
                $client_team,          // 3: s
                $initial,              // 4: s
                $company,              // 3: s
                $contact,              // 4: s
                $email,                // 5: s
                $general_email,        // 6: s
                $invoice_email,        // 7: s
                $production_email,     // 8: s
                $phone,                // 9: s
                $additional_mobile,    // 10: s
                $address,              // 11: s
                $gst_no,               // 12: s
                $additional_address,   // 13: s
                $country,              // 14: s
                $pref,                 // 15: s
                $language,             // 16: s
                $word_rate,            // 17: d
                $page_rate,            // 18: d
                $math_rate,            // 19: d
                $ref_rate,             // 20: d
                $currency,             // 21: s
                $paypal_email,         // 22: s
                $date,                 // 23: s
                $payment,              // 24: s
                $frequency,            // 25: s
                $link,                 // 26: s
                $payment_mode,         // 27: s
                $remarks,              // 28: s
                $status,               // 29: s
                $id                    // 30: i
            );

            if ($stmt->execute()) {
                // Replicate status to publisher_master
                try {
                    $sync = $mysqli->prepare("UPDATE publisher_master SET status=? WHERE publisher_name=? COLLATE utf8mb4_general_ci");
                    if ($sync) {
                        $sync->bind_param("ss", $status, $client_name);
                        $sync->execute();
                        $sync->close();
                    }
                } catch (Throwable $e) {
                    error_log("Failed to sync status to publisher_master: " . $e->getMessage());
                }

                redirect_with(['msg'=>"Client '$client_name' updated successfully",'type'=>'success']);
            } else {
                redirect_with(['msg'=>'Error updating client: ' . $stmt->error,'type'=>'danger']);
            }
            $stmt->close();
        }
    }

    if ($action === 'delete') {
        $id = (int)($_POST['client_id'] ?? 0);
        $name = '';
        if ($id > 0) {
            $res = $mysqli->prepare("SELECT client_name FROM client_master WHERE client_id=?");
            $res->bind_param("i", $id);
            $res->execute();
            $row = $res->get_result()->fetch_assoc();
            $res->close();
            if ($row) $name = $row['client_name'];

            $del = $mysqli->prepare("DELETE FROM client_master WHERE client_id=?");
            $del->bind_param("i", $id);
            $del->execute();
            $del->close();
        }
        redirect_with(['msg'=>"Client '$name' deleted",'type'=>'warning']);
    }

    if ($action === 'toggle') {
        $id = (int)($_POST['client_id'] ?? 0);
        if ($id > 0) {
            $res = $mysqli->prepare("SELECT status, client_name FROM client_master WHERE client_id=?");
            $res->bind_param("i", $id);
            $res->execute();
            $row = $res->get_result()->fetch_assoc();
            $res->close();
            if ($row) {
                $req_status = trim($_POST['new_status'] ?? '');
                if (in_array($req_status, ['Active', 'Passive', 'Inactive'])) {
                    $newStatus = $req_status;
                } else {
                    if ($row['status'] === 'Active') {
                        $newStatus = 'Passive';
                    } elseif ($row['status'] === 'Passive') {
                        $newStatus = 'Inactive';
                    } else {
                        $newStatus = 'Active';
                    }
                }
                $upd = $mysqli->prepare("UPDATE client_master SET status=? WHERE client_id=?");
                $upd->bind_param("si", $newStatus, $id);
                $upd->execute();
                $upd->close();

                // Replicate status to publisher_master
                try {
                    $sync = $mysqli->prepare("UPDATE publisher_master SET status=? WHERE publisher_name=? COLLATE utf8mb4_general_ci");
                    if ($sync) {
                        $sync->bind_param("ss", $newStatus, $row['client_name']);
                        $sync->execute();
                        $sync->close();
                    }
                } catch (Throwable $e) {
                    error_log("Failed to sync status to publisher_master: " . $e->getMessage());
                }

                redirect_with(['msg'=>"Client '{$row['client_name']}' status changed to $newStatus",'type'=>'info']);
            }
        }
    }

    if ($action !== 'import_excel') {
        redirect_with();
    }
}

// ---------------------------------------------------------
// VIEW / EDIT SETUP
// ---------------------------------------------------------
$mode = $_GET['mode'] ?? 'view';
$editClient = null;
if ($mode === 'edit') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id > 0) {
        $stmt = $mysqli->prepare("SELECT * FROM client_master WHERE client_id=?");
        if ($stmt) {
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $editClient = $stmt->get_result()->fetch_assoc();
            $stmt->close();
        }
    }
    if (!$editClient) $mode = 'view';
}

$languages =[];
$langResult = $mysqli->query("SELECT language_name FROM language_master WHERE status='Active' ORDER BY language_name");
if ($langResult) {
    while ($row = $langResult->fetch_assoc()) {
        $languages[] = $row['language_name'];
    }
} else {
    $languages =['English', 'Hindi', 'Spanish', 'French', 'German'];
}

$currencies =[];
$currencyResult = $mysqli->query("SELECT currency_code, currency_name FROM currency_master WHERE status='Active' ORDER BY currency_code");
if ($currencyResult) {
    while ($row = $currencyResult->fetch_assoc()) {
        $currencies[$row['currency_code']] = $row['currency_name'];
    }
} else {
    $currencies =['USD' => 'US Dollar', 'INR' => 'Indian Rupee', 'EUR' => 'Euro', 'GBP' => 'British Pound'];
}

// ---------------------------------------------------------
// FILTERS & SORTING
// ---------------------------------------------------------
$q = trim($_GET['q'] ?? '');
$fstatus = $_GET['status'] ?? '';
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
$dir = strtolower($_GET['dir'] ?? 'desc');
$dir = ($dir === 'asc') ? 'asc' : 'desc';

$sql = "SELECT cm.client_id, cm.client_name, cm.team_client_name, cm.client_team, cm.company_name, cm.contact_person, cm.initial, cm.email_files, cm.email, cm.general_email, cm.invoice_email, cm.production_email, cm.phone, cm.additional_mobile, cm.address, cm.gst_no, cm.additional_address, cm.country, cm.preferred_communication, cm.preferred_language, cm.status, cm.created_date, cm.word_rate, cm.page_rate, cm.math_rate, cm.ref_rate, cm.remarks, cm.currency, cm.paypal_email, cm.nda, cm.date, cm.payment, cm.frequency, cm.link, cm.payment_mode
     FROM client_master cm WHERE 1=1";

$cond = []; $params = []; $types = '';
if ($q !== '') {
    $cond[] = "(cm.client_name LIKE ? OR cm.company_name LIKE ? OR cm.contact_person LIKE ? OR cm.email LIKE ? OR cm.phone LIKE ? OR cm.remarks LIKE ? OR cm.nda LIKE ? OR cm.initial LIKE ? OR cm.country LIKE ? OR cm.currency LIKE ? OR cm.payment_mode LIKE ? OR cm.gst_no LIKE ?)";
    $like = "%$q%";
    $params = array_fill(0, 12, $like);
    $types = str_repeat('s', count($params));
}
if (in_array($fstatus, ['Active', 'Passive', 'Inactive'])) {
    $cond[] = "cm.status=?";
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

if ($cond) {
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
    if ($types) {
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
} catch (Exception $e) {
    $error = "Database error: " . $e->getMessage();
}

require 'header.php';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Client Master</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body {
            background-color: #f4f7f6;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .main-content {
            padding: 25px;
            max-width: 100%;
        }
        /* Stylish Card */
        .card {
            border: none;
            box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.08);
            border-radius: 0.75rem;
        }
        .card-header-gradient {
            background: #6c757d !important;
            background-color: #6c757d !important;
            color: white;
            border-top-left-radius: 0.75rem !important;
            border-top-right-radius: 0.75rem !important;
        }
        /* Table Styling */
        .table-responsive {
            overflow-x: auto;
            overflow-y: auto;
            max-height: calc(100vh - 280px);
            border-radius: 0.5rem;
        }
        .table {
            margin-bottom: 0;
        }
        .table th {
            position: sticky;
            top: 0;
            z-index: 8;
            background-color: #6c757d !important;
            color: white;
            border: none;
            font-size: 0.80rem;
            white-space: nowrap;
            padding: 12px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        .table td {
            vertical-align: middle;
            font-size: 0.78rem;
            white-space: nowrap;
            padding: 10px 12px;
        }
        .table-hover tbody tr:hover {
            background-color: #e8f4fd;
            transition: all 0.2s ease-in-out;
        }
        .btn-group-sm > .btn {
            padding: 0.25rem 0.5rem;
        }
        /* Sticky Actions Column */
        #clientTable thead th.sticky-actions-col,
        .table th.sticky-actions-col {
            position: sticky !important;
            top: 0 !important;
            right: 0 !important;
            z-index: 120 !important;
            background-color: #6c757d !important;
            box-shadow: -2px 0 6px rgba(0, 0, 0, 0.15) !important;
        }
        .table td.sticky-actions-col {
            position: sticky !important;
            right: 0 !important;
            z-index: 5 !important;
            background-color: #ffffff !important;
            box-shadow: -2px 0 6px rgba(0, 0, 0, 0.08) !important;
        }
        .table-hover tbody tr:hover td.sticky-actions-col {
            background-color: #e8f4fd !important;
        }
        /* Sticky Front Columns (Sl No. through Frequency) */
        #clientTable thead th.sticky-left-col,
        .table th.sticky-left-col {
            position: sticky !important;
            top: 0 !important;
            z-index: 120 !important;
            background-color: #6c757d !important;
        }
        .table td.sticky-left-col {
            position: sticky !important;
            z-index: 5 !important;
            background-color: #ffffff !important;
        }
        .table-hover tbody tr:hover td.sticky-left-col {
            background-color: #e8f4fd !important;
        }
        .table th.sticky-left-last {
            box-shadow: 2px 0 6px rgba(0, 0, 0, 0.15) !important;
        }
        .table td.sticky-left-last {
            box-shadow: 2px 0 6px rgba(0, 0, 0, 0.08) !important;
        }
        .status-badge {
            font-size: 0.75rem;
            padding: 0.35em 0.85em;
            border-radius: 50rem;
            font-weight: 600;
            display: inline-block;
        }
        .status-badge-active {
            background-color: #198754 !important;
            color: #ffffff !important;
            border: 1px solid #198754 !important;
        }
        .status-badge-passive {
            background-color: #fd7e14 !important;
            color: #ffffff !important;
            border: 1px solid #fd7e14 !important;
        }
        .status-badge-inactive {
            background-color: #dc3545 !important;
            color: #ffffff !important;
            border: 1px solid #dc3545 !important;
        }
        .form-label {
            font-weight: 600;
            color: #495057;
        }
        /* Fancy inputs */
        .form-control-sm, .form-select-sm {
            border-radius: 0.4rem;
            border: 1px solid #ced4da;
        }
        .form-control-sm:focus, .form-select-sm:focus {
            box-shadow: 0 0 0 0.2rem rgba(42, 82, 152, 0.25);
            border-color: #2a5298;
        }
    </style>
</head>
<body>
    
    <div class="container-fluid py-4 main-content">

    <?php if (!empty($_GET['msg'])): ?>
    <div class="alert alert-<?= h($_GET['type'] ?? 'info') ?> alert-dismissible fade show shadow-sm" role="alert">
        <?= $_GET['msg'] ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <?php if($mode==='add'||$mode==='edit'): ?>
    
    <!-- ADD/EDIT FORM -->
    <div class="page-title-container" style="background-color: #6c757d !important; background: #6c757d !important; color: #ffffff !important; padding: 12px 20px !important; border-radius: 12px !important; margin-top: 0 !important; margin-bottom: 20px !important; display: flex !important; justify-content: space-between !important; align-items: center !important;">
        <h4 class="fw-bold mb-0 text-white" style="color: #ffffff !important; font-size: 1.25rem !important;"><i class="fas fa-user-edit me-2" style="color: #ffffff !important;"></i><?= $mode==='edit'?'Edit Client':'Add New Client' ?></h4>
        <a href="client_master.php" class="btn btn-outline-light text-white btn-sm shadow-sm">
            <i class="fas fa-arrow-left me-1"></i> Back to List
        </a>
    </div>

    <div class="card mb-3 mx-auto">
        <div class="card-header card-header-gradient py-3">
            <h6 class="mb-0"><i class="fas fa-info-circle me-2"></i>Client Details</h6>
        </div>
      <div class="card-body p-4">
            <form method="post" autocomplete="off" id="clientForm">
                <input type="hidden" name="action" value="<?= $mode==='edit'?'edit':'add' ?>">
                <?php if($mode==='edit'): ?><input type="hidden" name="client_id" value="<?= (int)($editClient['client_id'] ?? 0) ?>"><?php endif; ?>

                <div class="row g-3">
                    
                    <!-- Country -->
                    <div class="col-md-3">
                        <label class="form-label small">Country</label>
                        <input type="text" name="country" id="country" class="form-control form-control-sm" value="<?= h($editClient['country'] ?? 'India') ?>" onchange="autoSelectCurrency()" onkeyup="autoSelectCurrency()">
                    </div>

                    <!-- Currency -->
                    <div class="col-md-3">
                        <label class="form-label small">Currency</label>
                        <select name="currency" id="currency" class="form-select form-select-sm" required>
                            <option value="">Select Currency</option>
                            <?php 
                            $defaultCurrency = 'USD';
                            if (isset($editClient)) {
                                $defaultCurrency = $editClient['currency'] ?? 'USD';
                            } elseif (!isset($editClient) && ($editClient['country'] ?? 'India') === 'India') {
                                $defaultCurrency = 'INR';
                            }
                            foreach($currencies as $code => $name): 
                                $selected = ($defaultCurrency === $code) ? 'selected' : '';
                            ?>
                                <option value="<?= h($code) ?>" <?= $selected ?>>
                                    <?= h($code) ?> - <?= h($name) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Payment -->
                    <div class="col-md-3">
                        <label class="form-label small">Payment</label>
                        <select name="payment" class="form-select form-select-sm">
                            <option value="">Select Payment</option>
                            <?php 
                            $pay_opts =['Monthly', 'Bimonthly', 'Quarterly', 'Flexible','Biannual', 'Annually'];
                            foreach($pay_opts as $p): ?>
                                <option value="<?= h($p) ?>" <?= ($editClient['payment'] ?? '')===$p?'selected':'' ?>><?= h($p) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Frequency -->
                    <div class="col-md-3">
                        <label class="form-label small">Frequency</label>
                        <select name="frequency" class="form-select form-select-sm">
                            <option value="">Select Frequency</option>
                            <?php 
                            $freq_opts =['Monthly', 'Bimonthly', 'Quarterly', 'Random', 'Biannual','Annually'];
                            foreach($freq_opts as $f): ?>
                                <option value="<?= h($f) ?>" <?= ($editClient['frequency'] ?? '')===$f?'selected':'' ?>><?= h($f) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Y0J -->
                    <div class="col-md-2">
                        <label class="form-label small text-info fw-bold">Y0J (Year)</label>
                        <input type="number" name="date" class="form-control form-control-sm bg-info bg-opacity-10" min="1990" max="2100" placeholder="YYYY" value="<?= h($editClient['date'] ?? date('Y')) ?>">
                    </div>

                    <!-- Initial -->
                    <div class="col-md-2">
                        <label class="form-label small">Initial</label>
                        <input type="text" name="initial" class="form-control form-control-sm" value="<?= h($editClient['initial'] ?? '') ?>">
                    </div>

                    <!-- Client Name -->
                    <div class="col-md-4"> 
                        <label class="form-label small">Client Name <span class="text-danger">*</span></label>
                        <input type="text" name="client_name" class="form-control form-control-sm bg-light" required value="<?= h($editClient['client_name'] ?? '') ?>">
                    </div>
                    
                    <!-- Team Client Name -->
                    <div class="col-md-4"> 
                        <label class="form-label small">Team Client name</label>
                        <input type="text" name="team_client_name" class="form-control form-control-sm" value="<?= h($editClient['team_client_name'] ?? '') ?>">
                    </div>

                    <!-- Invoice name -->
                    <div class="col-md-4">
                        <label class="form-label small">Invoice name (Company)</label>
                        <input type="text" name="company_name" class="form-control form-control-sm" value="<?= h($editClient['company_name'] ?? '') ?>">
                    </div>

                    <!-- Invoice address -->
                    <div class="col-md-4">
                        <label class="form-label small">Invoice address</label>
                        <textarea name="address" id="address" class="form-control form-control-sm" rows="2"><?= h($editClient['address'] ?? '') ?></textarea>
                    </div>

                    <!-- GST No. -->
                    <div class="col-md-4">
                        <label class="form-label small">GST No.</label>
                        <input type="text" name="gst_no" class="form-control form-control-sm" value="<?= h($editClient['gst_no'] ?? '') ?>" placeholder="Enter GST Number">
                    </div>

                    <!-- Additional address -->
                    <div class="col-md-4">
                        <label class="form-label small">Additional Address</label>
                        <textarea name="additional_address" class="form-control form-control-sm" rows="2"><?= h($editClient['additional_address'] ?? '') ?></textarea>
                    </div>

                    <!-- Email_Invoice -->
                    <div class="col-md-3">
                        <label class="form-label small">Email Invoice</label>
                        <input type="text" name="invoice_email" class="form-control form-control-sm" value="<?= h($editClient['invoice_email'] ?? '') ?>">
                    </div>

                    <!-- Email_Files -->
                    <div class="col-md-3">
                        <label class="form-label small">Email Files</label>
                        <input type="text" name="general_email" class="form-control form-control-sm" value="<?= h($editClient['general_email'] ?? '') ?>">
                    </div>

                    <!-- Email_Payment Queries -->
                    <div class="col-md-3">
                        <label class="form-label small">Payment Queries</label>
                        <input type="text" name="email" class="form-control form-control-sm" value="<?= h($editClient['email'] ?? '') ?>">
                    </div>

                    <!-- Link -->
                    <div class="col-md-3">
                        <label class="form-label small">Link</label>
                        <input type="text" name="link" class="form-control form-control-sm" value="<?= h($editClient['link'] ?? '') ?>">
                    </div>

                    <!-- Contact Number -->
                    <div class="col-md-3">
                        <label class="form-label small">Contact Number</label>
                        <input type="text" name="phone" class="form-control form-control-sm" value="<?= h($editClient['phone'] ?? '') ?>">
                    </div>

                    <!-- Additional Mobile -->
                    <div class="col-md-3">
                        <label class="form-label small">Additional Mobile</label>
                        <input type="text" name="additional_mobile" class="form-control form-control-sm" value="<?= h($editClient['additional_mobile'] ?? '') ?>">
                    </div>

                    <!-- Contact Person -->
                    <div class="col-md-3">
                        <label class="form-label small">Contact Person</label>
                        <input type="text" name="contact_person" class="form-control form-control-sm" value="<?= h($editClient['contact_person'] ?? '') ?>">
                    </div>

                    <!-- Payment mode -->
                    <div class="col-md-3">
                        <label class="form-label small">Payment mode</label>
                        <select name="payment_mode" class="form-select form-select-sm">
                            <option value="">Select Mode</option>
                            <option value="Bank" <?= ($editClient['payment_mode'] ?? '')==='Bank'?'selected':'' ?>>Bank</option>
                            <option value="PayPal" <?= ($editClient['payment_mode'] ?? '')==='PayPal'?'selected':'' ?>>PayPal</option>
                        </select>
                    </div>

                    <!-- Client Type (UQ / XML / UQ & XML / WK / WK XML) -->
                    <div class="col-md-3">
                        <label class="form-label small">Client Type</label>
                        <?php $curr_ct = ($editClient['client_team'] ?? 'UQ & XML'); if ($curr_ct === '' || $curr_ct === 'Common') $curr_ct = 'UQ & XML'; ?>
                        <select name="client_team" class="form-select form-select-sm">
                            <option value="UQ" <?= $curr_ct==='UQ'?'selected':'' ?>>UQ</option>
                            <option value="XML" <?= $curr_ct==='XML'?'selected':'' ?>>XML</option>
                            <option value="UQ & XML" <?= $curr_ct==='UQ & XML'?'selected':'' ?>>UQ &amp; XML</option>
                            <option value="WK" <?= $curr_ct==='WK'?'selected':'' ?>>WK</option>
                            <option value="WK XML" <?= $curr_ct==='WK XML'?'selected':'' ?>>WK XML</option>
                        </select>
                    </div>

                    <!-- Remarks -->
                    <div class="col-md-12 mt-2">
                        <label class="form-label small">Remarks</label>
                        <textarea name="remarks" class="form-control form-control-sm" rows="2" placeholder="Enter any additional notes or remarks"><?= h($editClient['remarks'] ?? '') ?></textarea>
                    </div>

                    <!-- Extra System Info -->
                    <div class="col-12 mt-3 mb-1 border-top pt-2">
                        <h6 class="text-secondary fw-bold small mb-0"><i class="fas fa-cogs me-1"></i> System Settings</h6>
                    </div>
                    
                    <div class="col-md-3">
                        <label class="form-label small">PayPal Email</label>
                        <input type="text" name="paypal_email" id="paypal_email" class="form-control form-control-sm" value="<?= h($editClient['paypal_email'] ?? '') ?>">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label small">Additional Email (Production)</label>
                        <input type="text" name="production_email" class="form-control form-control-sm" value="<?= h($editClient['production_email'] ?? '') ?>">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label small">Preferred Communication</label>
                        <select name="preferred_communication" class="form-select form-select-sm">
                            <option value="">Select</option>
                            <option value="Email" <?= ($editClient['preferred_communication'] ?? '')==='Email'?'selected':'' ?>>Email</option>
                            <option value="Phone" <?= ($editClient['preferred_communication'] ?? '')==='Phone'?'selected':'' ?>>Phone</option>
                            <option value="Portal" <?= ($editClient['preferred_communication'] ?? '')==='Portal'?'selected':'' ?>>Portal</option>
                        </select>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label small">Preferred Language</label>
                        <select name="preferred_language" class="form-select form-select-sm">
                            <option value="">Select Language</option>
                            <?php foreach($languages as $lang): ?>
                                <option value="<?= h($lang) ?>" <?= ($editClient['preferred_language'] ?? '')===$lang?'selected':'' ?>><?= h($lang) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <!-- Client Status Dropdown -->
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Status</label>
                        <select name="status" class="form-select form-select-sm">
                            <option value="Active" <?= ($editClient['status'] ?? 'Active')==='Active'?'selected':'' ?>>Active</option>
                            <option value="Passive" <?= ($editClient['status'] ?? '')==='Passive'?'selected':'' ?>>Passive</option>
                            <option value="Inactive" <?= ($editClient['status'] ?? '')==='Inactive'?'selected':'' ?>>Inactive</option>
                        </select>
                    </div>
                    
                </div>
                
                <div class="d-flex justify-content-end gap-2 mt-4 pt-3 border-top">
                    <a href="client_master.php" class="btn btn-light border shadow-sm px-4">Cancel</a>
                    <button type="submit" class="btn btn-primary shadow-sm px-4">
                        <i class="fas fa-save me-2"></i><?= $mode==='edit'?'Update Client':'Save Client' ?>
                    </button>
                </div>
            </form>
        </div>
      </div>

    <?php else: ?>
    
    <!-- LIST VIEW -->
    <div class="page-title-container" style="background-color: #6c757d !important; background: #6c757d !important; color: #ffffff !important; padding: 12px 20px !important; border-radius: 12px !important; margin-top: 0 !important; margin-bottom: 20px !important; display: flex !important; justify-content: space-between !important; align-items: center !important;">
        <div>
            <h4 class="fw-bold mb-0 text-white" style="color: #ffffff !important; font-size: 1.25rem !important;"><i class="fas fa-building me-2" style="color: #ffffff !important;"></i>Client Master <?= ($fstatus === 'Passive') ? '<span class="badge bg-warning text-dark shadow-sm ms-2">Passive Clients</span>' : ($fstatus ? '<span class="badge bg-info text-white shadow-sm ms-2">' . h($fstatus) . ' Clients</span>' : '') ?></h4>
            <p class="mb-0 text-white opacity-75" style="color: rgba(255,255,255,0.85) !important;">Manage client directory and billing configurations</p>
        </div>
        <div>
            <button type="button" class="btn btn-warning text-dark fw-bold btn-sm shadow-sm me-2" data-bs-toggle="modal" data-bs-target="#importModal">
                <i class="fas fa-file-excel me-2"></i> Import Excel
            </button>
            <a href="client_master.php?mode=add" class="btn btn-primary btn-sm shadow-sm">
                <i class="fas fa-plus me-1"></i> Add Client
            </a>
        </div>
    </div>

    <!-- Search and Filter Form -->
    <div class="card mb-4">
        <div class="card-body py-3">
            <form method="get" class="row g-2 align-items-center">
                <div class="col-md-3">
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-white text-muted border-end-0"><i class="fas fa-search"></i></span>
                        <input type="text" name="q" class="form-control border-start-0 ps-0" 
                               placeholder="Sort by client / company / contact / email / country / remarks..." value="<?= h($q) ?>">
                    </div>
                </div>
                <div class="col-md-2">
                    <select name="client_team" class="form-select form-select-sm" id="clientTeamFilter">
                        <option value="">Sort by Client Type</option>
                        <option value="UQ" <?= $fclient_team==='UQ'?'selected':'' ?>>UQ</option>
                        <option value="XML" <?= $fclient_team==='XML'?'selected':'' ?>>XML</option>
                        <option value="UQ & XML" <?= $fclient_team==='UQ & XML'?'selected':'' ?>>UQ &amp; XML</option>
                        <option value="WK" <?= $fclient_team==='WK'?'selected':'' ?>>WK</option>
                        <option value="WK XML" <?= $fclient_team==='WK XML'?'selected':'' ?>>WK XML</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <select name="status" class="form-select form-select-sm" id="statusFilter">
                        <option value="">Sort by Status</option>
                        <option value="Active" <?= $fstatus==='Active'?'selected':'' ?>>Active</option>
                        <option value="Passive" <?= $fstatus==='Passive'?'selected':'' ?>>Passive</option>
                        <option value="Inactive" <?= $fstatus==='Inactive'?'selected':'' ?>>Inactive</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <select name="sort" class="form-select form-select-sm">
                        
                        <?php foreach($sortOptions as $sKey => $sInfo): ?>
                            <option value="<?= $sKey ?>" <?= $sort===$sKey?'selected':'' ?>><?= h($sInfo['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                   <div class="col-md-2 d-flex gap-1">
                    <button type="submit" class="btn btn-primary btn-sm flex-grow-1 shadow-sm"><i class="fas fa-filter me-1"></i> Apply Filters</button>
                    <a href="client_master.php" class="btn btn-outline-secondary btn-sm flex-grow-1 shadow-sm"><i class="fas fa-undo me-1"></i> Reset</a>
                </div>
            </form>
        </div>
    </div>

    <!-- Table Container -->
    <div class="card shadow-sm border-0">
        <div class="card-header bg-header-grey d-flex justify-content-between align-items-center py-3" style="background-color: #6c757d !important; background: #6c757d !important;">
            <h6 class="mb-0 fw-bold text-white"><i class="fas fa-list-ul me-2"></i> Client List</h6>
            <span class="badge bg-white text-dark rounded-pill shadow-sm px-3 py-2">Total Records: <?= $clients ? $clients->num_rows : 0 ?></span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" id="clientTable">
                    <thead class="table-light">
                        <tr>
                            <th class="sticky-left-col">Sl No.</th>
                            <th class="sticky-left-col">Client Type</th>
                            <th class="sticky-left-col">Country</th>
                            <th class="sticky-left-col">Currency</th>
                            <th class="sticky-left-col">Payment</th>
                            <th class="sticky-left-col sticky-left-last">Frequency</th>
                            <th>Y0J</th>
                            <th>Initial</th>
                            <th>Client Name</th>
                            <th>Team Client name</th>
                            <th>Invoice name</th>
                            <th>Invoice address</th>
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
                            <th class="text-center sticky-actions-col" style="width: 120px;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if($clients && $clients->num_rows):$i=0;
                            while($row = $clients->fetch_assoc()): $i=$i+1;?>
                        <tr>
                            <td class="text-muted text-center sticky-left-col"><?= $i ?></td>
                            <td class="sticky-left-col">
                                <?php
                                    $ct_val = trim((string)($row['client_team'] ?? 'UQ & XML'));
                                    if ($ct_val === '' || $ct_val === 'Common') $ct_val = 'UQ & XML';
                                ?>
                                <span class="badge bg-light text-dark border"><?= h($ct_val) ?></span>
                            </td>
                            <td class="sticky-left-col"><span class="badge bg-light text-dark border"><?= h($row['country']) ?></span></td>
                            <td class="sticky-left-col"><strong><?= h($row['currency'] ?? '') ?></strong></td>
                            <td class="sticky-left-col"><?= h($row['payment'] ?? '') ?></td>
                            <td class="sticky-left-col sticky-left-last"><?= h($row['frequency'] ?? '') ?></td>
                            <td><span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25"><?= !empty($row['date']) ? h($row['date']) : 'â€”'; ?></span></td>
                            <td><strong><?= h($row['initial']) ?></strong></td>
                            <td class="fw-bold text-primary"><?= h($row['client_name']) ?></td>
                            <td><?= h($row['team_client_name'] ?? '') ?></td>
                            <td><?= h($row['company_name']) ?></td>
                            <td>
                                <span class="d-inline-block text-truncate text-muted" style="max-width: 150px;" title="<?= h($row['address']) ?>">
                                    <?= h($row['address']) ?>
                                </span>
                            </td>
                            <td><?= h($row['gst_no'] ?? '') ?></td>
                            <td><?= h($row['invoice_email']) ?></td>
                            <td><?= h($row['email_files']) ?></td>
                            <td><?= h($row['email']) ?></td>
                            <td>
                                <?php if(!empty($row['link'])): ?>
                                    <a href="<?php echo "http://". h($row['link']) ?>" target="_blank" class="text-decoration-none"><i class="fas fa-external-link-alt text-primary"></i> <?php echo "http://". h($row['link']) ?></a>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= h($row['phone'])?> 
                                <?php if($row['additional_mobile']!='') { echo "<br><small class='text-muted'>" . h($row['additional_mobile']) . "</small>"; } ?>
                            </td>
                            <td><?= h($row['contact_person']) ?></td>
                            <td><?= h($row['payment_mode'] ?? '') ?></td>
                            <td>
                                <span class="d-inline-block text-truncate text-muted" style="max-width: 150px;" title="<?= h($row['remarks'] ?? '') ?>">
                                    <?= h($row['remarks'] ?? '') ?>
                                </span>
                            </td>
                            <td>
                                <?php
                                    $st_val = trim((string)($row['status'] ?? 'Active'));
                                    $st_class = 'status-badge-active';
                                    if ($st_val === 'Passive') {
                                        $st_class = 'status-badge-passive';
                                    } elseif ($st_val === 'Inactive') {
                                        $st_class = 'status-badge-inactive';
                                    }
                                ?>
                                <div class="dropdown d-inline-block">
                                    <button type="button" class="btn btn-sm shadow-sm status-badge <?= $st_class ?> dropdown-toggle" data-bs-toggle="dropdown" aria-expanded="false" title="Click to change status">
                                        <?= h($st_val) ?>
                                    </button>
                                    <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 py-1" style="font-size: 12px; min-width: 125px;">
                                        <li>
                                            <form method="post" class="m-0 p-0">
                                                <input type="hidden" name="action" value="toggle">
                                                <input type="hidden" name="client_id" value="<?= (int)$row['client_id'] ?>">
                                                <input type="hidden" name="new_status" value="Active">
                                                <button type="submit" class="dropdown-item py-1 fw-bold text-success d-flex align-items-center gap-2 <?= $st_val==='Active'?'bg-light':'' ?>">
                                                    <span class="rounded-circle" style="width: 8px; height: 8px; background-color: #198754; display: inline-block;"></span> Active
                                                </button>
                                            </form>
                                        </li>
                                        <li>
                                            <form method="post" class="m-0 p-0">
                                                <input type="hidden" name="action" value="toggle">
                                                <input type="hidden" name="client_id" value="<?= (int)$row['client_id'] ?>">
                                                <input type="hidden" name="new_status" value="Passive">
                                                <button type="submit" class="dropdown-item py-1 fw-bold d-flex align-items-center gap-2 <?= $st_val==='Passive'?'bg-light':'' ?>" style="color: #fd7e14;">
                                                    <span class="rounded-circle" style="width: 8px; height: 8px; background-color: #fd7e14; display: inline-block;"></span> Passive
                                                </button>
                                            </form>
                                        </li>
                                        <li>
                                            <form method="post" class="m-0 p-0">
                                                <input type="hidden" name="action" value="toggle">
                                                <input type="hidden" name="client_id" value="<?= (int)$row['client_id'] ?>">
                                                <input type="hidden" name="new_status" value="Inactive">
                                                <button type="submit" class="dropdown-item py-1 fw-bold text-danger d-flex align-items-center gap-2 <?= $st_val==='Inactive'?'bg-light':'' ?>">
                                                    <span class="rounded-circle" style="width: 8px; height: 8px; background-color: #dc3545; display: inline-block;"></span> Inactive
                                                </button>
                                            </form>
                                        </li>
                                    </ul>
                                </div>
                            </td>
                            <td class="text-center sticky-actions-col">
                                <div class="btn-group btn-group-sm shadow-sm" role="group">
                                    <a class="btn btn-outline-primary" href="client_master.php?mode=edit&id=<?= (int)$row['client_id'] ?>" title="Edit Client">
                                        <i class="fas fa-edit"></i>
                                    </a>
                                    <form method="post" style="display:inline;" onsubmit="return confirm('Delete client <?= h($row['client_name']) ?>?')">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="client_id" value="<?= (int)$row['client_id'] ?>">
                                        <button class="btn btn-outline-danger" title="Delete Client" style="border-top-left-radius:0; border-bottom-left-radius:0;">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                        <?php endwhile; else: ?>
                        <tr>
                            <td colspan="21" class="text-center py-5">
                                <div class="text-muted my-4">
                                    <i class="fas fa-folder-open fa-3x mb-3 text-secondary opacity-50"></i>
                                    <h5>No clients found</h5>
                                    <?php if ($error): ?>
                                        <p class="text-danger"><?= h($error) ?></p>
                                    <?php else: ?>
                                        <p class="mb-0">Try changing your search filters or add a new client.</p>
                                    <?php endif; ?>
                                    <a href="client_master.php?mode=add" class="btn btn-primary mt-3 shadow-sm">
                                        <i class="fas fa-plus me-1"></i> Add Client
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="card-footer bg-white border-top text-muted text-center small py-3">
                <?php if($clients && $clients->num_rows): ?>
                    Showing <strong><?= $clients->num_rows ?></strong> clients.
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php endif; ?>

    <!-- IMPORT MODAL -->
    <div class="modal fade" id="importModal" tabindex="-1">
        <div class="modal-dialog modal-xl">
            <div class="modal-content border-0 shadow-lg">
                <div class="modal-header text-white border-0" style="background-color: #6c757d !important; background: #6c757d !important;">
                    <h5 class="modal-title fw-bold text-white">
                        <i class="fas fa-file-excel me-2 text-white"></i>Import Clients from Excel
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                
                <form action="" method="post" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="import_excel">
                    
                    <div class="modal-body p-4">
                        <div class="row bg-light rounded p-3 mb-4 shadow-sm border">
                            <div class="col-md-8">
                                <div>
                                    <label class="form-label fw-bold text-dark">Select Excel / CSV File (.xlsx, .xls, .csv)</label>
                                    <input type="file" name="excel_file" class="form-control" accept=".xlsx, .xls, .csv" required>
                                    <small class="text-muted d-block mt-1"><i class="fas fa-info-circle me-1"></i>Maximum file size: 10MB</small>
                                </div>
                            </div>
                            <div class="col-md-4 d-flex align-items-end">
                                <button type="button" class="btn btn-success w-100 shadow-sm" onclick="downloadSample()">
                                    <i class="fas fa-download me-2"></i> Download Sample Format
                                </button>
                            </div>
                        </div>
                        
                        <div class="alert alert-secondary border-0 shadow-sm">
                            <h6 class="fw-bold text-dark mb-3"><i class="fas fa-list-ol me-2 text-primary"></i>Excel Format Requirements (22 Columns):</h6>
                            <p class="mb-2 text-muted small">Your Excel file must strictly follow this exact column ordering. Do not skip or add columns.</p>
                           <div class="table-responsive bg-white rounded shadow-sm border mb-3">
                                <table class="table table-sm table-bordered mb-0 align-middle">
                                    <thead class="table-light text-center small">
                                        <tr>
                                            <th>Col</th><th>Field Name</th>
                                            <th>Col</th><th>Field Name</th>
                                            <th>Col</th><th>Field Name</th>
                                        </tr>
                                    </thead>
                                    <tbody class="small text-center">
                                        <tr><td>A</td><td>Sl No.</td><td>I</td><td class="fw-bold text-primary">Client Name (Req)</td><td>Q</td><td>Link</td></tr>
                                        <tr><td>B</td><td class="fw-bold text-primary">Client Type (UQ/XML/Common)</td><td>J</td><td class="fw-bold text-success">Team Client name</td><td>R</td><td>Contact Number</td></tr>
                                        <tr><td>C</td><td>Country</td><td>K</td><td>Invoice name</td><td>S</td><td>Contact Person</td></tr>
                                        <tr><td>D</td><td>Currency</td><td>L</td><td>Invoice address</td><td>T</td><td>Pay Mode</td></tr>
                                        <tr><td>E</td><td>Payment</td><td>M</td><td class="fw-bold text-dark">GST No.</td><td>U</td><td>Remarks</td></tr>
                                        <tr><td>F</td><td>Frequency</td><td>N</td><td>Email Invoice</td><td>V</td><td>Status</td></tr>
                                        <tr><td>G</td><td>Y0J</td><td>O</td><td>Email Files</td><td></td><td></td></tr>
                                        <tr><td>H</td><td>Initial</td><td>P</td><td>Payment Queries</td><td></td><td></td></tr>
                                    </tbody>
                                </table>
                            </div>
                            <div class="row text-muted small">
                                <div class="col-md-6">
                                    <ul class="mb-0">
                                        <li><i class="fas fa-check text-success me-1"></i>First row must be headers (skipped automatically).</li>
                                        <li><i class="fas fa-exclamation-circle text-warning me-1"></i><strong>Client Name</strong> (Column H) is mandatory to recognize rows.</li>
                                    </ul>
                                </div>
                                <div class="col-md-6">
                                    <ul class="mb-0">
                                        <li><i class="fas fa-plus-circle text-primary me-1"></i>New names will be <span class="badge bg-success">INSERTED</span></li>
                                        <li><i class="fas fa-sync text-info me-1"></i>Existing names will be <span class="badge bg-warning text-dark">UPDATED</span></li>
                                    </ul>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="modal-footer bg-light border-0">
                        <button type="button" class="btn btn-outline-secondary px-4" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-dark px-4 shadow-sm">
                            <i class="fas fa-cloud-upload-alt me-2"></i> Import Data
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function() {
    const table = document.getElementById('clientTable');
    if (!table) return;
    const applyStickyLeftOffsets = () => {
        const headerCells = table.querySelectorAll('thead tr th.sticky-left-col');
        if (!headerCells.length) return;
        const offsets = [];
        let left = 0;
        headerCells.forEach((th, idx) => {
            offsets[idx] = left;
            th.style.left = left + 'px';
            left += th.getBoundingClientRect().width;
        });
        table.querySelectorAll('tbody tr').forEach(tr => {
            const cells = tr.querySelectorAll('td.sticky-left-col');
            cells.forEach((td, idx) => {
                if (offsets[idx] !== undefined) {
                    td.style.left = offsets[idx] + 'px';
                }
            });
        });
    };
    applyStickyLeftOffsets();
    window.addEventListener('resize', applyStickyLeftOffsets);
});
</script>
    <script>
    // Automatic Currency Selection based on Country Field
    function autoSelectCurrency() {
        const countryField = document.getElementById('country');
        if(!countryField) return;

        const country = countryField.value.trim().toLowerCase();
        const currencySelect = document.getElementById('currency');

        if (country === 'india' || country === 'ind') {
            if (currencySelect) {
                for (let i = 0; i < currencySelect.options.length; i++) {
                    if (currencySelect.options[i].value === 'INR') {
                        currencySelect.selectedIndex = i;
                        break;
                    }
                }
            }
        } else {
            if (currencySelect && currencySelect.value === 'INR') {
                for (let i = 0; i < currencySelect.options.length; i++) {
                    if (currencySelect.options[i].value === 'USD') {
                        currencySelect.selectedIndex = i;
                        break;
                    }
                }
            }
        }
    }

    // Download sample Excel file formatted for clients
    function downloadSample() {
        const sampleContent = "Sl No.,Client Type,Country,Currency,Payment,Frequency,Y0J,Initial,Client Name,Team Client name,Invoice name,Invoice address,GST No.,Email Invoice,Email Files,Payment Queries,Link,Contact Number,Contact Person,Pay Mode,Remarks,Status\n" +
                             "1,UQ,India,INR,Net 30,Monthly,2026,ABC,ABC Corp,Team Alpha,ABC Inc.,123 Main St Tamilnadu,22AAAAA0000A1Z5,inv@abc.com,files@abc.com,pay@abc.com,https://abc.com,9876543210,John Doe,Bank,Standard client,Active\n" +
                             "2,Common,USA,USD,Due on Receipt,Weekly,2026,XYZ,XYZ LLC,Team Beta,XYZ LLC,456 Market St,,billing@xyz.com,,,https://xyz.com,1234567890,Jane Smith,PayPal,Requires early invoicing,Active";
        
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

    document.addEventListener('DOMContentLoaded', function() {
        autoSelectCurrency();

        // Auto-dismiss alerts after 5 seconds
        const alerts = document.querySelectorAll('.alert');
        alerts.forEach(alert => {
            setTimeout(() => {
                if (alert.isConnected) {
                    const bsAlert = new bootstrap.Alert(alert);
                    bsAlert.close();
                }
            }, 5000);
        });
    });
    </script>
</body>
</html>