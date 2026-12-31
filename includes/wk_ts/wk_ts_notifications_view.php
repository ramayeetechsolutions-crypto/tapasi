<?php
require __DIR__ . '/wk_ts_layout.php';

$notifications = [
    [
        'sno' => 1, 'date' => '2026-12-12', 'category' => 'Instruction', 'pe' => 'Mubeen',
        'journal' => 'IJA', 'title' => 'Fw: Content of the manuscripts',
        'details' => "1) Square brackets should be outside followed by round brackets inside if two or more brackets are to be inserted in the same context.\n2) Ensure to write 'Author contributions' and not 'Authors contributions' or 'Author Contributions'\n3) ORCID and not ORCIDS\n4) large language models (LLMs)",
        'posted_by' => 'Shanthi'
    ],
    [
        'sno' => 2, 'date' => '2026-05-12', 'category' => 'New Journal', 'pe' => 'Nikita',
        'journal' => 'JCBS', 'title' => 'JCBS: Journal of Clinical and Biomedical Sciences',
        'details' => "Language Style: American English\nAffiliation Numbering: Start from 0\nPubcode: JCBS\nJournal Abbreviation (HTC Section): J Clin Biomed Sci\nAdditional Editing Instructions: Follow standard format instructions\nReference Style: ICMJE [Medknow Standard Style] – citations in text: superscript, square brackets, after punctuation marks. Medknow Standard Style is highly recommended.",
        'posted_by' => 'Shanthi'
    ]
];
?>
    <div class="wk-ts-header-bar">
        <div class="d-flex align-items-center gap-2">
            <h4><i class="fas fa-bell me-2"></i>TS Notification</h4>
            <span class="badge <?= $wk_ts_role_badge_cls ?>"><?= wk_ts_h($wk_ts_role_badge) ?> View</span>
        </div>
        <?php if ($wk_ts_is_lead): ?>
        <button type="button" class="btn btn-success btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#addTsNotificationModal">
            <i class="fas fa-plus me-1"></i> Add Notification
        </button>
        <?php endif; ?>
    </div>

    <div class="wk-table-card">
        <div class="table-responsive">
            <table class="table table-bordered table-hover align-middle mb-0 wk-table">
                <thead>
                    <tr>
                        <th>S.No</th>
                        <th>Date</th>
                        <th>Category</th>
                        <th>PE Name</th>
                        <th>Journal</th>
                        <th>Title / Subject</th>
                        <th style="min-width: 340px;">Description / Details</th>
                        <th>Posted By</th>
                        <?php if ($wk_ts_is_lead): ?>
                        <th>Actions</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($notifications as $n): ?>
                        <tr>
                            <td><?= (int)$n['sno'] ?></td>
                            <td class="text-nowrap"><?= wk_ts_h($n['date']) ?></td>
                            <td>
                                <span class="badge <?= $n['category'] === 'Instruction' ? 'bg-primary' : 'bg-info text-dark' ?>">
                                    <?= wk_ts_h($n['category']) ?>
                                </span>
                            </td>
                            <td><?= wk_ts_h($n['pe']) ?></td>
                            <td class="fw-bold text-primary"><?= wk_ts_h($n['journal']) ?></td>
                            <td class="text-start fw-semibold"><?= wk_ts_h($n['title']) ?></td>
                            <td class="text-start" style="white-space: pre-line; font-size: 0.78rem;"><?= wk_ts_h($n['details']) ?></td>
                            <td><?= wk_ts_h($n['posted_by']) ?></td>
                            <?php if ($wk_ts_is_lead): ?>
                            <td class="text-nowrap">
                                <button type="button" class="btn btn-sm btn-warning" title="Edit"><i class="fas fa-edit"></i></button>
                                <?php if ($wk_ts_can_delete): ?>
                                    <button type="button" class="btn btn-sm btn-danger" title="Delete (TL Only)"><i class="fas fa-trash"></i></button>
                                <?php endif; ?>
                            </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php if ($wk_ts_is_lead): ?>
<!-- Add Notification Modal -->
<div class="modal fade" id="addTsNotificationModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title"><i class="fas fa-bell me-2"></i>Add TS Notification</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2">
                    <div class="col-md-4"><label class="form-label small fw-semibold">Date</label><input type="date" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Category</label><select class="form-select form-select-sm"><option>Instruction</option><option>New Journal</option><option>Process Update</option></select></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">PE Name</label><input type="text" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label small fw-semibold">Journal</label><input type="text" class="form-control form-control-sm" placeholder="e.g. IJA"></div>
                    <div class="col-md-8"><label class="form-label small fw-semibold">Title / Subject</label><input type="text" class="form-control form-control-sm"></div>
                    <div class="col-12"><label class="form-label small fw-semibold">Description / Details</label><textarea class="form-control form-control-sm" rows="4"></textarea></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-success btn-sm" data-bs-dismiss="modal">Post Notification</button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>
