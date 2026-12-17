<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require 'db.php';
require 'header.php';
?>
<div class="container-fluid py-4">
    <div class="card shadow-sm border-0">
        <div class="card-body text-center py-5 text-muted">
            <i class="fas fa-tachometer-alt fa-2x mb-2"></i>
            <h5 class="mb-1">WK-CE Dashboard</h5>
        </div>
    </div>
</div>