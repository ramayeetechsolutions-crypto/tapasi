<?php
require __DIR__ . '/wk_ce_layout.php';

$tat_rows = [
    ['sno' => 1, 'journal' => 'HJOO', 'pubcode' => 'HROP', 'article_id' => 'HJOO_48_26',       'status' => 'Uploaded', 'received' => '2026-11-04', 'due' => '2026-11-11', 'delivered' => '2026-11-10', 'comment' => ''],
    ['sno' => 2, 'journal' => 'LI',   'pubcode' => 'LUNG', 'article_id' => 'lungindia_927_26', 'status' => 'Via Mail', 'received' => '2026-11-13', 'due' => '2026-11-20', 'delivered' => '2026-11-18', 'comment' => ''],
];
?>
    <div class="wk-ce-header-bar">
        <h4><i class="fas fa-clock me-2"></i>CE TAT Report (WK-CE)</h4>
        <button type="button" class="btn btn-light btn-sm fw-semibold">
            <i class="fas fa-file-excel me-1 text-success"></i> Export Excel
        </button>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-2">
            <form class="row g-2 align-items-end">
                <div class="col-md-4"><label class="form-label small fw-semibold mb-1">Search</label><input type="text" class="form-control form-control-sm" placeholder="Journal, Pubcode, Article ID..."></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">Status</label><select class="form-select form-select-sm"><option value="">All</option><option>Uploaded</option><option>Via Mail</option></select></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">From Date</label><input type="date" class="form-control form-control-sm"></div>
                <div class="col-md-2"><label class="form-label small fw-semibold mb-1">To Date</label><input type="date" class="form-control form-control-sm"></div>
                <div class="col-md-2"><button type="button" class="btn btn-primary btn-sm w-100"><i class="fas fa-filter me-1"></i> Filter</button></div>
            </form>
        </div>
    </div>

    <div class="wk-table-card">
        <div class="table-responsive" style="max-height: 70vh;">
            <table class="table table-bordered table-hover align-middle mb-0 wk-table">
                <thead style="position: sticky; top: 0; z-index: 5;">
                    <tr>
                        <th>S.no</th>
                        <th>Journal</th>
                        <th>Pubcode</th>
                        <th>Article ID</th>
                        <th>Status</th>
                        <th>Received</th>
                        <th>Due</th>
                        <th>Delivered</th>
                        <th style="min-width: 220px;">Comment</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($tat_rows as $tr): ?>
                    <tr>
                        <td><?= (int)$tr['sno'] ?></td>
                        <td class="fw-semibold"><?= wk_h($tr['journal']) ?></td>
                        <td><span class="badge bg-secondary"><?= wk_h($tr['pubcode']) ?></span></td>
                        <td class="fw-semibold text-primary"><?= wk_h($tr['article_id']) ?></td>
                        <td><span class="badge <?= $tr['status'] === 'Uploaded' ? 'bg-success' : 'bg-info text-dark' ?>"><?= wk_h($tr['status']) ?></span></td>
                        <td class="text-nowrap"><?= wk_h($tr['received']) ?></td>
                        <td class="text-nowrap"><?= wk_h($tr['due']) ?></td>
                        <td class="text-nowrap"><?= wk_h($tr['delivered']) ?></td>
                        <td class="text-start"><?= wk_h($tr['comment'] ?: '—') ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
