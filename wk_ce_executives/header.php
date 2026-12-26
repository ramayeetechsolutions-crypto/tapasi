<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
if (!isset($_SESSION['uid'])) {
    header("Location: ../Executive/login.php");
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WK-CE Executive Portal</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css"/>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css"/>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js" defer></script>
</head>
<body class="bg-light">
<nav class="navbar navbar-expand-lg navbar-dark bg-secondary mb-3 px-3 shadow-sm">
    <a class="navbar-brand fw-bold" href="wk_ce.php">
        <i class="fas fa-book-open me-2"></i>Tapasi — WK-CE Executive
    </a>
    <div class="ms-auto d-flex align-items-center gap-2">
        <span class="text-white small fw-semibold">
            <i class="fas fa-user-circle me-1"></i><?= htmlspecialchars((string)($_SESSION['username'] ?? 'Executive'), ENT_QUOTES, 'UTF-8') ?>
        </span>
        <a href="../Executive/dashboard_exec.php" class="btn btn-outline-light btn-sm">
            <i class="fas fa-arrow-left me-1"></i> Main Portal
        </a>
        <a href="../logout.php" class="btn btn-danger btn-sm">
            <i class="fas fa-sign-out-alt me-1"></i> Logout
        </a>
    </div>
</nav>
