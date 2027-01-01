<?php
// Isolated WK JATS Unassigned Jobs Panel (included in xml/xml.php below main table)
$wk_show_completed = isset($_GET['show_completed']) && $_GET['show_completed'] == '1';
?>
<style>
    .wk-unassigned-wrap {
        margin-top: 0;
    }
    .wk-unassigned-header {
        background-color: #5e6b77;
        color: #ffffff !important;
        padding: 10px 16px;
        border-radius: 10px;
        margin-bottom: 14px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 10px;
        box-shadow: 0 2px 6px rgba(0,0,0,0.06);
    }
    .wk-unassigned-header h6,
    .wk-unassigned-header i {
        color: #ffffff !important;
    }
    .wk-unassigned-filters {
        padding: 12px 16px;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        margin-bottom: 14px;
        box-shadow: 0 2px 6px rgba(0,0,0,0.04);
    }
    .wk-unassigned-table-card {
        border: 1px solid #e2e8f0;
        border-radius: 10px;
        background: #fff;
        box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        overflow: hidden;
    }
    .wk-unassigned-scroll {
        max-height: 460px;
        overflow: auto;
    }
    div.wk-unassigned-scroll::-webkit-scrollbar { width: 5px !important; height: 5px !important; }
    div.wk-unassigned-scroll::-webkit-scrollbar-track { background: #f1f5f9 !important; border-radius: 4px !important; }
    div.wk-unassigned-scroll::-webkit-scrollbar-thumb { background: #94a3b8 !important; border-radius: 4px !important; }
    div.wk-unassigned-scroll::-webkit-scrollbar-thumb:hover { background: #64748b !important; }

    #wkJatsUnassignedTable {
        border-collapse: separate;
        border-spacing: 0;
        width: 100%;
        font-size: 11.5px;
        margin-bottom: 0;
    }
    #wkJatsUnassignedTable thead th {
        position: sticky;
        top: 0;
        z-index: 4;
        background: #5a6268;
        color: #fff;
        text-align: center;
        vertical-align: middle;
        font-weight: 700;
        padding: 8px 6px;
        border: 1px solid #495057;
        white-space: nowrap;
        font-size: 11px;
    }
    #wkJatsUnassignedTable tbody td {
        padding: 6px 8px;
        vertical-align: middle;
        text-align: center;
        border: 1px solid #dee2e6;
        white-space: nowrap;
    }
    #wkJatsUnassignedTable tbody td.wk-cell-assign,
    #wkJatsUnassignedTable tbody tr:hover td.wk-cell-assign {
        background-color: #0d6efd !important;
        --bs-table-bg: #0d6efd !important;
        color: #ffffff !important;
        font-weight: 700 !important;
    }
    #wkJatsUnassignedTable tbody td.wk-cell-preassigned,
    #wkJatsUnassignedTable tbody tr:hover td.wk-cell-preassigned {
        background-color: #c27ba0 !important;
        --bs-table-bg: #c27ba0 !important;
        color: #ffffff !important;
        font-weight: 700 !important;
    }
    #wkJatsUnassignedTable tbody td.wk-cell-assigned,
    #wkJatsUnassignedTable tbody tr:hover td.wk-cell-assigned {
        background-color: #fd7e14 !important;
        --bs-table-bg: #fd7e14 !important;
        color: #ffffff !important;
        font-weight: 700 !important;
    }
    #wkJatsUnassignedTable tbody td.wk-cell-completed,
    #wkJatsUnassignedTable tbody tr:hover td.wk-cell-completed {
        background-color: #198754 !important;
        --bs-table-bg: #198754 !important;
        color: #ffffff !important;
        font-weight: 700 !important;
    }
</style>

<div class="wk-unassigned-wrap">
    <div class="wk-unassigned-header">
        <div class="d-flex align-items-center gap-2">
            <i class="fas fa-sitemap"></i>
            <h6 class="mb-0 fw-bold">WK JATS Unassigned Jobs</h6>
        </div>
        <div class="d-flex align-items-center gap-3">
            <span class="badge bg-light text-dark border px-3 py-2 fw-medium rounded-pill">
                <i class="bi bi-person-circle me-1" style="color: #5e6b77 !important;"></i> <?= htmlspecialchars((string)($_SESSION['username'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
            </span>
            <div class="form-check form-switch mb-0">
                <input class="form-check-input" type="checkbox" id="wkShowCompletedToggle" <?= $wk_show_completed ? 'checked' : '' ?> onchange="wkLoadUnassignedJobs()" style="cursor: pointer;">
                <label class="form-check-label small fw-medium text-white" for="wkShowCompletedToggle" style="cursor: pointer; padding-top:2px;">Show Completed</label>
            </div>
        </div>
    </div>

    <!-- Filter Bar for WK JATS Unassigned Jobs -->
    <div class="wk-unassigned-filters">
        <div class="row g-2 align-items-end">
            <div class="col-md-2">
                <input type="text" id="wkUnassignedSearch" class="form-control form-control-sm" placeholder="Search Journal, Pubcode, ISSN, PE's...">
            </div>
            <div class="col-md-2">
                <div class="dropdown wk-un-filter-wrap" id="wkun_journal_wrap" style="position:relative;">
                    <button type="button" class="btn btn-white border form-select form-select-sm text-start text-truncate wk-un-filter-btn" data-placeholder="All Journals" id="wkun_journal_btn" style="background:#fff; padding-right:24px;">
                        <span id="wkun_journal_text">All Journals</span>
                    </button>
                    <ul class="dropdown-menu p-2 shadow-sm wk-un-filter-menu" id="wkun_journal_menu" style="top:100%; left:0; margin-top:2px; min-width:220px; width:max-content; max-height:none; overflow-y:visible; font-size:11.5px; z-index:1065;"></ul>
                </div>
            </div>
            <div class="col-md-1">
                <div class="dropdown wk-un-filter-wrap" id="wkun_rec_date_wrap" style="position:relative;">
                    <button type="button" class="btn btn-white border form-select form-select-sm text-start text-truncate wk-un-filter-btn" data-placeholder="Rec. Date" id="wkun_rec_date_btn" style="background:#fff; padding-right:24px;">
                        <span id="wkun_rec_date_text">Rec. Date</span>
                    </button>
                    <ul class="dropdown-menu p-2 shadow-sm wk-un-filter-menu" id="wkun_rec_date_menu" style="top:100%; left:0; margin-top:2px; min-width:180px; width:max-content; max-height:none; overflow-y:visible; font-size:11.5px; z-index:1065;"></ul>
                </div>
            </div>
            <div class="col-md-2">
                <div class="dropdown wk-un-filter-wrap" id="wkun_tm_wrap" style="position:relative;">
                    <button type="button" class="btn btn-white border form-select form-select-sm text-start text-truncate wk-un-filter-btn" data-placeholder="All Team Members" id="wkun_tm_btn" style="background:#fff; padding-right:24px;">
                        <span id="wkun_tm_text">All Team Members</span>
                    </button>
                    <ul class="dropdown-menu p-2 shadow-sm wk-un-filter-menu" id="wkun_tm_menu" style="top:100%; left:0; margin-top:2px; min-width:220px; width:max-content; max-height:none; overflow-y:visible; font-size:11.5px; z-index:1065;"></ul>
                </div>
            </div>
            <div class="col-md-1">
                <div class="dropdown wk-un-filter-wrap" id="wkun_status_wrap" style="position:relative;">
                    <button type="button" class="btn btn-white border form-select form-select-sm text-start text-truncate wk-un-filter-btn" data-placeholder="All Status" id="wkun_status_btn" style="background:#fff; padding-right:24px;">
                        <span id="wkun_status_text">All Status</span>
                    </button>
                    <ul class="dropdown-menu p-2 shadow-sm wk-un-filter-menu" id="wkun_status_menu" style="top:100%; left:0; margin-top:2px; min-width:180px; width:max-content; max-height:none; overflow-y:visible; font-size:11.5px; z-index:1065;"></ul>
                </div>
            </div>
            <div class="col-md-1">
                <div class="dropdown wk-un-filter-wrap" id="wkun_process_wrap" style="position:relative;">
                    <button type="button" class="btn btn-white border form-select form-select-sm text-start text-truncate wk-un-filter-btn" data-placeholder="All Process" id="wkun_process_btn" style="background:#fff; padding-right:24px;">
                        <span id="wkun_process_text">All Process</span>
                    </button>
                    <ul class="dropdown-menu p-2 shadow-sm wk-un-filter-menu" id="wkun_process_menu" style="top:100%; left:0; margin-top:2px; min-width:160px; width:max-content; max-height:none; overflow-y:visible; font-size:11.5px; z-index:1065;"></ul>
                </div>
            </div>
            <div class="col-md-1">
                <div class="dropdown wk-un-filter-wrap" id="wkun_eq_wrap" style="position:relative;">
                    <button type="button" class="btn btn-white border form-select form-select-sm text-start text-truncate wk-un-filter-btn" data-placeholder="EQ/Permalink" id="wkun_eq_btn" style="background:#fff; padding-right:24px;">
                        <span id="wkun_eq_text">EQ/Permalink</span>
                    </button>
                    <ul class="dropdown-menu p-2 shadow-sm wk-un-filter-menu" id="wkun_eq_menu" style="top:100%; left:0; margin-top:2px; min-width:220px; width:max-content; max-height:none; overflow-y:visible; font-size:11.5px; z-index:1065;"></ul>
                </div>
            </div>
            <div class="col-md-1">
                <div class="dropdown wk-un-filter-wrap" id="wkun_ref_wrap" style="position:relative;">
                    <button type="button" class="btn btn-white border form-select form-select-sm text-start text-truncate wk-un-filter-btn" data-placeholder="Reference" id="wkun_ref_btn" style="background:#fff; padding-right:24px;">
                        <span id="wkun_ref_text">Reference</span>
                    </button>
                    <ul class="dropdown-menu p-2 shadow-sm wk-un-filter-menu" id="wkun_ref_menu" style="top:100%; right:0; left:auto; margin-top:2px; min-width:220px; width:max-content; max-height:none; overflow-y:visible; font-size:11.5px; z-index:1065;"></ul>
                </div>
            </div>
            <div class="col-md-1">
                <div class="dropdown wk-un-filter-wrap" id="wkun_qc_wrap" style="position:relative;">
                    <button type="button" class="btn btn-white border form-select form-select-sm text-start text-truncate wk-un-filter-btn" data-placeholder="QC" id="wkun_qc_btn" style="background:#fff; padding-right:24px;">
                        <span id="wkun_qc_text">QC</span>
                    </button>
                    <ul class="dropdown-menu p-2 shadow-sm wk-un-filter-menu" id="wkun_qc_menu" style="top:100%; right:0; left:auto; margin-top:2px; min-width:220px; width:max-content; max-height:none; overflow-y:visible; font-size:11.5px; z-index:1065;"></ul>
                </div>
            </div>
            <div class="col-md-12 d-flex justify-content-end gap-2 mt-1">
                <button type="button" class="btn btn-primary btn-sm px-3" onclick="wkLoadUnassignedJobs()"><i class="fas fa-filter me-1"></i> Apply Filters</button>
                <button type="button" class="btn btn-outline-secondary btn-sm px-3" onclick="wkResetUnassignedFilters()"><i class="fas fa-undo me-1"></i> Reset</button>
            </div>
        </div>
    </div>

    <div class="wk-unassigned-table-card">
    <div class="wk-unassigned-scroll">
        <table id="wkJatsUnassignedTable" class="table table-bordered table-hover">
            <thead>
                <tr>
                    <th>S.NO</th>
                    <th>REC. DATE</th>
                    <th>JOURNAL</th>
                    <th>YEAR_VOLUME_ISSUE</th>
                    <th>PUBCODE</th>
                    <th>ISSN</th>
                    <th>PAGES</th>
                    <th>PATH</th>
                    <th>PE'S</th>
                    <th>MAIL REFERENCE</th>
                    <th>STATUS</th>
                    <th>PUBLISHED DATE</th>
                    <th>PROCESS</th>
                    <th>IMAGE</th>
                    <th>XML MEDIUM</th>
                    <th>XML COMPLEX</th>
                    <th>XML QC</th>
                    <th>OCR</th>
                    <th>OCR QC</th>
                    <th>DOAJ</th>
                    <th>DOAJ QC</th>
                    <th>DES. DATE</th>
                    <th>TAT</th>
                    <th>BILLED</th>
                    <th>REMARKS</th>
                    <th>ACTION</th>
                </tr>
            </thead>
            <tbody id="wkJatsUnassignedBody">
                <tr>
                    <td colspan="26" class="text-center text-muted py-3">Loading WK JATS jobs...</td>
                </tr>
            </tbody>
        </table>
    </div>
    </div>
</div>

<script>
(function() {
    const WK_API = 'wk_jats_unassigned_api.php';
    const WK_SHOW_COMPLETED = <?= $wk_show_completed ? '1' : '0' ?>;
    const WK_STAGES = ['image_user', 'xml_medium_user', 'xml_complex_user', 'xml_qc_user', 'ocr_user', 'ocr_qc_user', 'doaj_user', 'doaj_qc_user'];
    let wkFilterPopulated = false;

    function escHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function fmtDate(d) {
        if (!d || d === '0000-00-00') return '—';
        const dt = new Date(d + 'T00:00:00');
        if (isNaN(dt.getTime())) return escHtml(d);
        return dt.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' }).replace(/ /g, '-');
    }

    function statusBadgeHtml(st) {
        const s = String(st || '').trim();
        const low = s.toLowerCase();
        let bg = '#6c757d';
        if (low === 'completed' || low === 'uploaded' || low === 'despatched') bg = '#198754';
        else if (low === 'in progress' || low === 'in-process' || low === 'inprocess') bg = '#fd7e14';
        else if (low === 'need to assign') bg = '#0d6efd';
        else if (low === 'query') bg = '#dc3545';
        else if (low === 'pnr') bg = '#8b5cf6';
        else if (low === 'package send') bg = '#0ea5e9';
        return `<span class="badge rounded-pill px-2 py-1" style="background-color:${bg}; color:#fff;">${escHtml(s || 'Need to Assign')}</span>`;
    }

    function isTokenCompleted(tok) {
        const low = tok.toLowerCase();
        return tok.indexOf('✓') !== -1 || low.indexOf('done') !== -1 || low.indexOf('completed') !== -1;
    }

    function populateMultiMenu(targetId, title, items) {
        const menu = document.getElementById(targetId + '_menu');
        if (!menu) return;
        let html = `<li class="d-flex justify-content-between align-items-center px-2 pb-1 mb-1 border-bottom">
            <span class="text-muted fw-bold" style="font-size:10.5px;">${escHtml(title)}</span>
            <a href="javascript:void(0)" class="text-danger small text-decoration-none wk-un-filter-clear" data-target="${targetId}" style="font-size:10.5px;">Clear</a>
        </li>`;
        items.forEach((it, idx) => {
            const chkId = `${targetId}_opt_${idx}`;
            html += `<li class="px-2 py-0" style="line-height:1.35;">
                <div class="form-check mb-0">
                    <input class="form-check-input wk-un-filter-chk" type="checkbox" value="${escHtml(it.value)}" data-label="${escHtml(it.label)}" data-target="${targetId}" id="${chkId}">
                    <label class="form-check-label w-100 text-nowrap" for="${chkId}" style="cursor:pointer;">${escHtml(it.label)}</label>
                </div>
            </li>`;
        });
        menu.innerHTML = html;
    }

    function updateUnFilterText(targetId) {
        const btn = document.getElementById(targetId + '_btn');
        const textEl = document.getElementById(targetId + '_text');
        if (!btn || !textEl) return;
        const ph = btn.dataset.placeholder || 'Select';
        const checked = Array.from(document.querySelectorAll('.wk-un-filter-chk[data-target="' + targetId + '"]:checked'));
        if (checked.length === 0) textEl.textContent = ph;
        else if (checked.length === 1) textEl.textContent = checked[0].dataset.label || checked[0].value;
        else textEl.textContent = checked.length + ' Selected';
    }

    function getCheckedValues(targetId) {
        return Array.from(document.querySelectorAll('.wk-un-filter-chk[data-target="' + targetId + '"]:checked')).map(c => c.value);
    }

    document.addEventListener('click', function(e) {
        const fBtn = e.target.closest('.wk-un-filter-btn');
        if (fBtn) {
            const wrap = fBtn.closest('.wk-un-filter-wrap');
            const menu = wrap ? wrap.querySelector('.wk-un-filter-menu') : null;
            document.querySelectorAll('.wk-un-filter-menu').forEach(m => {
                if (m !== menu) m.classList.remove('show');
            });
            if (menu) menu.classList.toggle('show');
            return;
        }
        if (e.target.closest('.wk-un-filter-menu')) {
            const clr = e.target.closest('.wk-un-filter-clear');
            if (clr) {
                const tid = clr.dataset.target;
                document.querySelectorAll('.wk-un-filter-chk[data-target="' + tid + '"]').forEach(c => c.checked = false);
                updateUnFilterText(tid);
            }
            return;
        }
        document.querySelectorAll('.wk-un-filter-menu').forEach(m => m.classList.remove('show'));
    });

    document.addEventListener('change', function(e) {
        if (e.target.classList.contains('wk-un-filter-chk')) {
            updateUnFilterText(e.target.dataset.target);
        }
    });

    function renderStageCell(row, col, currentUser, isTL) {
        const raw = (row[col + '_raw'] || '').trim();
        const disp = (row[col + '_display'] || '').trim();

        if (raw.toLowerCase() === 'n/a' || raw.toLowerCase() === 'na') {
            return `<td><span style="font-size:11px; font-weight:600;" class="text-muted">N/A</span></td>`;
        }
        if (raw === '' || raw === '-') {
            return `<td class="wk-cell-assign">
                <button type="button" class="btn btn-sm rounded-pill px-3 py-0 shadow-sm"
                    style="font-size:11px; height:24px; line-height:22px; color:#0d6efd !important; background-color:#ffffff !important; font-weight:700; border:none;"
                    onclick="${isTL ? 'return false;' : `wkAssignToMe(${row.id}, '${col}')`}">
                    <span style="color:#0d6efd !important; font-weight:700;">Assign</span>
                </button>
            </td>`;
        }

        const rawTokens = raw.split(',').map(t => t.trim()).filter(t => t !== '' && t !== '-');
        const dispTokens = disp.split(',').map(t => t.trim()).filter(Boolean);

        const renderInputCtrl = (displayToken) => {
            const p = displayToken.split('/');
            const userLabel = p[0] || displayToken || currentUser;
            const seq = p[2] ? p[2].replace('✓', '').trim() : '';
            return `<div class="d-flex align-items-center justify-content-center gap-1">
                <span class="fw-semibold text-white" style="font-size:11px;">${escHtml(userLabel)}</span>
                <input type="text" id="wk_seq_${col}_${row.id}" class="form-control text-center px-1 shadow-none"
                    style="width:38px; height:24px; font-size:11px; border:1px solid #ffffff; border-radius:4px; color:#000; background-color:#ffffff;"
                    placeholder="#" value="${escHtml(seq)}"
                    onkeydown="if(event.key === 'Enter') { wkCompleteStage(${row.id}, '${col}', this.value); }">
                <button type="button" class="btn btn-sm btn-light p-0 d-flex align-items-center justify-content-center shadow-sm"
                    style="width:24px; height:24px; border-radius:4px; border:none; color:#fd7e14; background-color:#ffffff;"
                    onclick="wkCompleteStage(${row.id}, '${col}')" title="Complete Task">
                    <i class="bi bi-check-lg" style="font-size:13px; font-weight:bold;"></i>
                </button>
            </div>`;
        };

        if (isTL) {
            const allDone = rawTokens.length > 0 && rawTokens.every(isTokenCompleted);
            if (allDone) {
                return `<td class="wk-cell-completed"><span style="font-size:11.5px;">${escHtml(disp)}</span></td>`;
            }
            const anyStarted = rawTokens.some(t => t.includes('/'));
            if (!anyStarted) {
                const assignedNames = dispTokens.map(t => t.split('/')[0].trim()).join(', ');
                return `<td class="wk-cell-preassigned"><span class="fw-semibold text-white" style="font-size:11px;">Assigned to ${escHtml(assignedNames)}</span></td>`;
            }
            if (rawTokens.length > 1 || (rawTokens.length === 1 && rawTokens[0].split('/')[0].trim().toLowerCase() !== currentUser.toLowerCase())) {
                return `<td class="wk-cell-assigned"><span class="fw-semibold text-white" style="font-size:11px;">${escHtml(disp)}</span></td>`;
            }
            return `<td class="wk-cell-assigned">${renderInputCtrl(dispTokens[0] || disp)}</td>`;
        } else {
            const myIdx = rawTokens.findIndex(t => t.split('/')[0].trim().toLowerCase() === currentUser.toLowerCase());
            if (myIdx === -1) {
                return `<td><span class="text-muted" style="font-size:11px;">-</span></td>`;
            }
            const myDisp = dispTokens[myIdx] || rawTokens[myIdx];
            if (isTokenCompleted(rawTokens[myIdx])) {
                return `<td class="wk-cell-completed"><span style="font-size:11.5px;">${escHtml(myDisp)}</span></td>`;
            }
            if (!rawTokens[myIdx].includes('/')) {
                const tmName = myDisp.split('/')[0].trim();
                return `<td class="wk-cell-preassigned">
                    <button type="button" class="btn btn-sm rounded-pill px-3 py-0 shadow-sm"
                        style="font-size:11px; height:24px; line-height:22px; color:#c27ba0 !important; background-color:#ffffff !important; font-weight:700; border:none;"
                        onclick="wkAssignToMe(${row.id}, '${col}')">
                        <span style="color:#c27ba0 !important; font-weight:700;">Assigned to ${escHtml(tmName)}</span>
                    </button>
                </td>`;
            }
            return `<td class="wk-cell-assigned">${renderInputCtrl(myDisp)}</td>`;
        }
    }

    window.wkLoadUnassignedJobs = function() {
        const params = new URLSearchParams();
        const showCompEl = document.getElementById('wkShowCompletedToggle');
        params.set('fetch', 'data');
        params.set('show_completed', (showCompEl && showCompEl.checked) ? '1' : '0');
        params.set('search', document.getElementById('wkUnassignedSearch').value.trim());
        getCheckedValues('wkun_status').forEach(v => params.append('statuses[]', v));
        getCheckedValues('wkun_process').forEach(v => params.append('processes[]', v));
        getCheckedValues('wkun_journal').forEach(v => params.append('journals[]', v));
        getCheckedValues('wkun_rec_date').forEach(v => params.append('rec_dates[]', v));
        getCheckedValues('wkun_tm').forEach(v => params.append('tms[]', v));
        getCheckedValues('wkun_eq').forEach(v => params.append('eq_tms[]', v));
        getCheckedValues('wkun_ref').forEach(v => params.append('ref_tms[]', v));
        getCheckedValues('wkun_qc').forEach(v => params.append('qc_tms[]', v));

        fetch(`${WK_API}?${params.toString()}`)
            .then(r => r.json())
            .then(res => {
                const tbody = document.getElementById('wkJatsUnassignedBody');
                if (!res || !res.success) {
                    tbody.innerHTML = `<tr><td colspan="26" class="text-danger text-center py-3">Failed to load WK JATS jobs.</td></tr>`;
                    return;
                }

                if (!wkFilterPopulated && res.filter_options) {
                    wkFilterPopulated = true;
                    const jOpts = (res.filter_options.journals || []).map(j => ({ value: j, label: j }));
                    const dOpts = (res.filter_options.rec_dates || []).map(d => ({ value: d, label: fmtDate(d) }));
                    const eOpts = (res.filter_options.employees || []).map(em => ({ value: em.username, label: `${em.name} (${em.username})` }));
                    const sOpts = ['Need to Assign', 'Uploaded', 'Inprocess', 'Hold', 'Query', 'PNR', 'Package Send'].map(s => ({ value: s, label: s }));
                    const pOpts = ['SSO', 'DOAJ', 'AOP', 'OCR'].map(p => ({ value: p, label: p }));
                    populateMultiMenu('wkun_journal', 'ALL JOURNALS', jOpts);
                    populateMultiMenu('wkun_rec_date', 'REC. DATE', dOpts);
                    populateMultiMenu('wkun_tm', 'TEAM MEMBERS', eOpts);
                    populateMultiMenu('wkun_status', 'ALL STATUS', sOpts);
                    populateMultiMenu('wkun_process', 'ALL PROCESS', pOpts);
                    populateMultiMenu('wkun_eq', 'EQ / PERMALINK', eOpts);
                    populateMultiMenu('wkun_ref', 'REFERENCE', eOpts);
                    populateMultiMenu('wkun_qc', 'QC', eOpts);
                }

                const rows = res.data || [];
                const curUser = res.username || '';
                const isTL = !!res.is_tl;

                if (rows.length === 0) {
                    tbody.innerHTML = `<tr><td colspan="26" class="text-center text-muted py-3">No WK JATS jobs found.</td></tr>`;
                    return;
                }

                tbody.innerHTML = rows.map((row, idx) => {
                    const stageCells = WK_STAGES.map(col => renderStageCell(row, col, curUser, isTL)).join('');
                    const desDateDisplay = row.all_stages_completed ? fmtDate(row.des_date) : '—';
                    const tatVal = row.tat_display || row.tat || '';
                    const tatHtml = (tatVal && tatVal !== '—')
                        ? `<span class="badge rounded-pill px-2 py-1" style="background-color:#fee2e2; color:#b91c1c; border:1px solid #fecaca; font-weight:700;">${escHtml(tatVal)}</span>`
                        : '—';
                    return `<tr>
                        <td class="fw-bold">${idx + 1}</td>
                        <td>${fmtDate(row.rec_date)}</td>
                        <td class="text-start fw-semibold">${escHtml(row.journal_name || '—')}</td>
                        <td>${escHtml(row.year_volume_issue || '—')}</td>
                        <td><span class="badge bg-light text-dark border">${escHtml(row.pubcode || '—')}</span></td>
                        <td>${escHtml(row.issn || '—')}</td>
                        <td class="fw-bold">${parseInt(row.pages || 0, 10)}</td>
                        <td class="text-start" style="max-width:150px; overflow:hidden; text-overflow:ellipsis;" title="${escHtml(row.path || '')}">${escHtml(row.path || '—')}</td>
                        <td>${escHtml(row.pes || '—')}</td>
                        <td class="text-start" style="max-width:160px; overflow:hidden; text-overflow:ellipsis;" title="${escHtml(row.mail_reference || '')}">${escHtml(row.mail_reference || '—')}</td>
                        <td>${statusBadgeHtml(row.status)}</td>
                        <td>${escHtml(row.published_date || '—')}</td>
                        <td><span class="badge bg-info text-dark">${escHtml(row.process_type || '—')}</span></td>
                        ${stageCells}
                        <td>${desDateDisplay}</td>
                        <td>${tatHtml}</td>
                        <td>${row.billed ? escHtml(row.billed) : '—'}</td>
                        <td><input type="text" id="wk_remarks_${row.id}" class="form-control form-control-sm" style="min-width:140px;" value="${escHtml(row.remarks || '')}"></td>
                        <td>
                            <button type="button" class="btn btn-primary btn-sm px-3 text-nowrap" onclick="wkSaveRow(${row.id})">
                                <i class="bi bi-save me-1"></i> Save
                            </button>
                        </td>
                    </tr>`;
                }).join('');
            })
            .catch(() => {
                document.getElementById('wkJatsUnassignedBody').innerHTML =
                    `<tr><td colspan="26" class="text-danger text-center py-3">Error loading WK JATS jobs.</td></tr>`;
            });
    };

    window.wkResetUnassignedFilters = function() {
        document.getElementById('wkUnassignedSearch').value = '';
        ['wkun_journal', 'wkun_rec_date', 'wkun_tm', 'wkun_status', 'wkun_process', 'wkun_eq', 'wkun_ref', 'wkun_qc'].forEach(tid => {
            document.querySelectorAll('.wk-un-filter-chk[data-target="' + tid + '"]').forEach(c => c.checked = false);
            updateUnFilterText(tid);
        });
        wkLoadUnassignedJobs();
    };

    window.wkAssignToMe = function(id, field) {
        if (typeof isTLUser !== 'undefined' && isTLUser) return;
        const fd = new FormData();
        fd.append('action', 'assign_to_me');
        fd.append('id', id);
        fd.append('field', field);
        fetch(WK_API, { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                if (res.success) {
                    if (typeof showNotification === 'function') showNotification(res.message, 'success');
                    wkLoadUnassignedJobs();
                } else {
                    if (typeof showNotification === 'function') showNotification(res.error || 'Failed', 'danger');
                    else alert(res.error || 'Failed');
                }
            });
    };

    window.wkCompleteStage = function(id, field, providedVal = null) {
        const inputEl = document.getElementById(`wk_seq_${field}_${id}`);
        const seq = providedVal !== null ? String(providedVal).trim() : (inputEl ? inputEl.value.trim() : '');
        if (!seq) {
            if (typeof showNotification === 'function') showNotification('Please enter a value in the # box.', 'danger');
            else alert('Please enter a value in the # box.');
            if (inputEl) inputEl.focus();
            return;
        }
        const fd = new FormData();
        fd.append('action', 'complete');
        fd.append('id', id);
        fd.append('field', field);
        fd.append('seq_number', seq);
        fetch(WK_API, { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                if (res.success) {
                    if (typeof showNotification === 'function') showNotification(res.message, 'success');
                    wkLoadUnassignedJobs();
                } else {
                    if (typeof showNotification === 'function') showNotification(res.error || 'Failed', 'danger');
                    else alert(res.error || 'Failed');
                }
            });
    };

    window.wkSaveRow = function(id) {
        const remEl = document.getElementById(`wk_remarks_${id}`);
        const fd = new FormData();
        fd.append('action', 'save_row');
        fd.append('id', id);
        fd.append('remarks', remEl ? remEl.value : '');
        fetch(WK_API, { method: 'POST', body: fd })
            .then(r => r.json())
            .then(res => {
                if (res.success) {
                    if (typeof showNotification === 'function') showNotification(res.message, 'success');
                    wkLoadUnassignedJobs();
                } else {
                    if (typeof showNotification === 'function') showNotification(res.error || 'Failed', 'danger');
                    else alert(res.error || 'Failed');
                }
            });
    };

    document.addEventListener('DOMContentLoaded', wkLoadUnassignedJobs);
})();
</script>
