<?php
/**
 * Sync Query / Query Sent / Query Received remarks to the `queries` table for UQ team (team_id = 2).
 */
function syncUqRemarkToQueries(mysqli $mysqli, string $sourceRef, string $remarkVal, string $jobDate, string $client, string $issue, string $article, ?int $legacyCeId = null): void
{
    $norm = strtolower(trim($remarkVal));
    if (!in_array($norm, ['query', 'query sent', 'query received'], true)) {
        return;
    }

    $username = trim((string)($_SESSION['username'] ?? ''));
    $uid = (int)($_SESSION['uid'] ?? 0);
    if ($username === '' && $uid <= 0) {
        return;
    }

    // Verify user belongs to UQ team (team_id = 2)
    $empName = $username;
    $teamId = 0;
    $uStmt = $uid > 0
        ? $mysqli->prepare("SELECT employee_username, employee_name, team_id FROM employee_master WHERE employee_id = ? LIMIT 1")
        : $mysqli->prepare("SELECT employee_username, employee_name, team_id FROM employee_master WHERE employee_username = ? LIMIT 1");
    if ($uStmt) {
        if ($uid > 0) {
            $uStmt->bind_param("i", $uid);
        } else {
            $uStmt->bind_param("s", $username);
        }
        $uStmt->execute();
        $uRow = $uStmt->get_result()->fetch_assoc();
        $uStmt->close();
        if ($uRow) {
            $teamId = (int)($uRow['team_id'] ?? 0);
            if ($username === '') {
                $username = trim((string)($uRow['employee_username'] ?? ''));
            }
            if (!empty($uRow['employee_name'])) {
                $empName = $uRow['employee_name'];
            }
        }
    }
    if ($teamId !== 2) {
        return;
    }

    // Ensure required tracking columns exist
    foreach (['ce_id' => 'INT NULL DEFAULT NULL', 'query_received_date' => 'DATE NULL DEFAULT NULL', 'source_ref' => 'VARCHAR(100) NULL DEFAULT NULL'] as $colName => $colDef) {
        $chk = $mysqli->query("SHOW COLUMNS FROM queries LIKE '$colName'");
        if ($chk && $chk->num_rows === 0) {
            $mysqli->query("ALTER TABLE queries ADD COLUMN `$colName` $colDef");
        }
    }

    $qDate = $jobDate !== '' ? substr($jobDate, 0, 10) : date('Y-m-d');
    if ($qDate === '0000-00-00') {
        $qDate = date('Y-m-d');
    }
    $label = ($norm === 'query received') ? 'Query Received' : (($norm === 'query sent') ? 'Query Sent' : 'Query');

    // Find existing record by legacy ce_id or source_ref
    $exId = 0;
    if ($legacyCeId !== null && $legacyCeId > 0) {
        $exStmt = $mysqli->prepare("SELECT id FROM queries WHERE ce_id = ? LIMIT 1");
        if ($exStmt) {
            $exStmt->bind_param("i", $legacyCeId);
            $exStmt->execute();
            $exRow = $exStmt->get_result()->fetch_assoc();
            $exId = (int)($exRow['id'] ?? 0);
            $exStmt->close();
        }
    }
    if ($exId === 0 && $sourceRef !== '') {
        $exStmt = $mysqli->prepare("SELECT id FROM queries WHERE source_ref = ? LIMIT 1");
        if ($exStmt) {
            $exStmt->bind_param("s", $sourceRef);
            $exStmt->execute();
            $exRow = $exStmt->get_result()->fetch_assoc();
            $exId = (int)($exRow['id'] ?? 0);
            $exStmt->close();
        }
    }

    if ($label === 'Query Received') {
        $todayQ = date('Y-m-d');
        if ($exId > 0) {
            $uq = $mysqli->prepare("UPDATE queries SET query = 'Query Received', query_received_date = ?, source_ref = COALESCE(NULLIF(source_ref, ''), ?) WHERE id = ?");
            if ($uq) {
                $uq->bind_param("ssi", $todayQ, $sourceRef, $exId);
                $uq->execute();
                $uq->close();
            }
        } else {
            $iq = $mysqli->prepare("INSERT INTO queries (employee_username, name, query_date, query, client, issue, article, status, ce_id, query_received_date, source_ref) VALUES (?, ?, ?, 'Query Received', ?, ?, ?, 'pending', ?, ?, ?)");
            if ($iq) {
                $iq->bind_param("ssssssiss", $username, $empName, $qDate, $client, $issue, $article, $legacyCeId, $todayQ, $sourceRef);
                $iq->execute();
                $iq->close();
            }
        }
    } else {
        if ($exId > 0) {
            $uq = $mysqli->prepare("UPDATE queries SET query = ?, query_date = ?, client = ?, issue = ?, article = ?, query_received_date = NULL, source_ref = COALESCE(NULLIF(source_ref, ''), ?) WHERE id = ?");
            if ($uq) {
                $uq->bind_param("ssssssi", $label, $qDate, $client, $issue, $article, $sourceRef, $exId);
                $uq->execute();
                $uq->close();
            }
        } else {
            $iq = $mysqli->prepare("INSERT INTO queries (employee_username, name, query_date, query, client, issue, article, status, ce_id, source_ref) VALUES (?, ?, ?, ?, ?, ?, ?, 'pending', ?, ?)");
            if ($iq) {
                $iq->bind_param("sssssssis", $username, $empName, $qDate, $label, $client, $issue, $article, $legacyCeId, $sourceRef);
                $iq->execute();
                $iq->close();
            }
        }
    }
}
