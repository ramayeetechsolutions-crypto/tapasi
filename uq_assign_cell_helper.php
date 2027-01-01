<?php
/**
 * Shared UQ Assign Cell Helper
 * Renders the XML-style Blue "Assign" button -> Member Dropdown -> Two Checkboxes (In Progress = Orange, Completed = Green).
 */

if (!function_exists('renderUqAssignAssets')) {
    function renderUqAssignAssets() {
        static $rendered = false;
        if ($rendered) return;
        $rendered = true;
        ?>
        <style>
            html body table tbody tr td.uq-assign-cell,
            html body table.table tbody tr td.uq-assign-cell,
            html body table.table tbody tr td.uq-assign-cell.assignment-cell {
                vertical-align: middle !important;
                text-align: center !important;
                min-width: 165px;
                padding: 0 !important;
                height: 1px !important;
                box-shadow: none !important;
            }
            html body table.table tbody tr td.uq-assign-cell.uq-state-unassigned { background-color: #0d6efd !important; }
            html body table.table tbody tr td.uq-assign-cell.uq-state-assigned { background-color: #e7f1ff !important; }
            html body table.table tbody tr td.uq-assign-cell.uq-state-inprogress { background-color: #fd7e14 !important; }
            html body table.table tbody tr td.uq-assign-cell.uq-state-completed { background-color: #198754 !important; }
            html body table.table tbody tr td.uq-status-completed-cell,
            html body table.table tbody tr:hover td.uq-status-completed-cell {
                background-color: #198754 !important;
                --bs-table-bg: #198754 !important;
                --bs-table-accent-bg: #198754 !important;
                box-shadow: inset 0 0 0 9999px #198754 !important;
                color: #ffffff !important;
                vertical-align: middle !important;
                text-align: center !important;
            }
            html body table.table tbody tr td.uq-status-completed-cell * {
                color: #ffffff !important;
            }
            html body table.table tbody tr td.uq-status-completed-cell .uq-status-completed-label {
                color: #ffffff !important;
                font-size: 0.78rem !important;
                font-weight: 600 !important;
                white-space: nowrap !important;
                word-break: normal !important;
                overflow-wrap: normal !important;
                display: inline-block;
            }
            .uq-cell-fill {
                width: 100%;
                min-height: 38px;
                padding: 6px 8px;
                display: flex;
                flex-direction: column;
                align-items: center;
                justify-content: center;
                box-sizing: border-box;
                transition: background-color 0.2s ease, color 0.2s ease;
            }
            td.uq-assign-cell > .uq-cell-fill:only-child {
                height: 100% !important;
            }
            td.uq-assign-cell > .uq-cell-fill:not(:only-child) {
                height: auto !important;
            }
            .uq-cell-fill.uq-fill-unassigned {
                background-color: #0d6efd !important;
                color: #ffffff !important;
            }
            .uq-cell-fill.uq-fill-assigned {
                background-color: #e7f1ff !important;
                color: #000000 !important;
            }
            .uq-cell-fill.uq-fill-inprogress {
                background-color: #fd7e14 !important;
                color: #000000 !important;
            }
            .uq-cell-fill.uq-fill-completed {
                background-color: #198754 !important;
                color: #ffffff !important;
            }
            html body table tbody td.uq-assign-cell .uq-btn-assign,
            html body table tbody td.uq-assign-cell .uq-btn-assign span,
            .uq-btn-assign,
            .uq-btn-assign * {
                font-size: 0.78rem !important;
                height: 24px !important;
                line-height: 22px !important;
                padding: 0 14px !important;
                border-radius: 999px !important;
                background-color: #ffffff !important;
                color: #0d6efd !important;
                font-weight: 700 !important;
                border: none !important;
                box-shadow: 0 1px 3px rgba(0, 0, 0, 0.15) !important;
                cursor: pointer;
                display: inline-flex;
                align-items: center;
                justify-content: center;
            }
            html body table tbody td.uq-assign-cell .uq-btn-assign span,
            .uq-btn-assign span {
                padding: 0 !important;
                box-shadow: none !important;
                background: transparent !important;
                height: auto !important;
                line-height: normal !important;
            }
            html body table tbody td.uq-assign-cell .uq-completed-badge,
            .uq-completed-badge {
                color: #ffffff !important;
                font-size: 0.78rem !important;
                font-weight: 600 !important;
                display: inline-flex;
                flex-wrap: wrap;
                align-items: center;
                justify-content: center;
                gap: 4px;
                white-space: normal !important;
                word-break: break-word;
                overflow-wrap: anywhere;
                text-align: center;
                line-height: 1.25;
                max-width: 100%;
            }
            .uq-completed-badge.uq-clickable {
                cursor: pointer;
            }
            .uq-btn-assign:hover {
                background-color: #f0f6ff !important;
                color: #0a58ca !important;
            }
            html body table tbody td.uq-assign-cell .uq-assign-dropdown-wrap select,
            html body table tbody td.uq-assign-cell .uq-assign-dropdown-wrap select option,
            .uq-assign-dropdown-wrap select,
            .uq-assign-dropdown-wrap select option {
                font-size: 11px !important;
                background-color: #ffffff !important;
                color: #000000 !important;
            }
            .uq-assign-dropdown-wrap select {
                height: 26px !important;
                padding: 2px 6px !important;
                border-radius: 4px !important;
                border: 1px solid #ffffff !important;
                width: 100%;
                min-width: 140px;
            }
            .uq-tm-wrap {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 8px;
                width: 100%;
                flex-wrap: nowrap;
            }
            .uq-multi-member-list {
                display: flex;
                flex-direction: column;
                gap: 4px;
                width: 100%;
            }
            .uq-multi-member-row {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 6px;
                width: 100%;
                padding: 3px 6px;
                border-radius: 4px;
                background-color: #e7f1ff;
                color: #000000;
            }
            .uq-multi-member-row.uq-row-assigned {
                background-color: #e7f1ff !important;
                color: #000000 !important;
            }
            .uq-multi-member-row.uq-row-inprogress {
                background-color: #fd7e14 !important;
                color: #000000 !important;
            }
            .uq-multi-member-row.uq-row-completed {
                background-color: #198754 !important;
                color: #ffffff !important;
            }
            .uq-multi-member-row.uq-row-completed .uq-tm-name {
                color: #ffffff !important;
            }
            html body table tbody td.uq-assign-cell .uq-tm-name,
            .uq-tm-name {
                flex: 1 1 auto;
                min-width: 0;
                text-align: left;
                font-size: 0.78rem !important;
                font-weight: 600;
                line-height: 1.25;
                white-space: normal !important;
                word-break: break-word;
                overflow-wrap: anywhere;
            }
            .uq-tm-name.uq-clickable {
                cursor: pointer;
                text-decoration: underline dotted rgba(0,0,0,0.45);
                text-underline-offset: 2px;
            }
            td.uq-state-assigned .uq-tm-name,
            td.uq-state-inprogress .uq-tm-name,
            td.uq-state-completed .uq-tm-name,
            .uq-tm-name {
                color: #000000 !important;
            }
            .uq-chk-group {
                display: inline-flex;
                align-items: center;
                gap: 5px;
                flex: 0 0 auto;
                margin-left: auto;
            }
            .uq-chk-label {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                margin: 0;
                cursor: pointer;
                position: relative;
            }
            .uq-chk-box {
                width: 18px;
                height: 18px;
                cursor: pointer;
                accent-color: #ffffff;
                margin: 0;
                border-radius: 3px;
            }
            .uq-chk-ip {
                accent-color: #fd7e14;
            }
            .uq-chk-done {
                accent-color: #198754;
            }
            .uq-btn-pause {
                width: 20px;
                height: 20px;
                padding: 0 !important;
                border: 1px solid rgba(0, 0, 0, 0.25) !important;
                border-radius: 4px !important;
                background-color: #ffffff !important;
                color: #495057 !important;
                display: inline-flex !important;
                align-items: center !important;
                justify-content: center !important;
                font-size: 10px !important;
                line-height: 1 !important;
                cursor: pointer;
                transition: background-color 0.15s ease, color 0.15s ease, border-color 0.15s ease;
            }
            .uq-btn-pause.is-paused {
                background-color: #ffc107 !important;
                border-color: #d39e00 !important;
                color: #212529 !important;
            }
            .uq-multi-popover {
                display: none;
                position: fixed;
                z-index: 99999;
                background: #ffffff;
                border: 1px solid #cbd5e1;
                border-radius: 8px;
                box-shadow: 0 8px 24px rgba(15, 23, 42, 0.18);
                min-width: 230px;
                max-width: 270px;
                padding: 8px;
                text-align: left;
                color: #212529;
            }
            .uq-multi-list {
                max-height: 190px;
                overflow-y: auto;
                margin-bottom: 6px;
            }
            .uq-multi-item {
                display: flex;
                align-items: center;
                gap: 7px;
                padding: 4px 6px;
                border-radius: 4px;
                font-size: 0.78rem;
                cursor: pointer;
                margin-bottom: 2px;
                color: #212529;
            }
            .uq-multi-item:hover {
                background: #f1f5f9;
            }
            .uq-btn-pause:disabled {
                opacity: 0.45 !important;
                cursor: not-allowed !important;
            }
            html body table tbody td select.uq-remark-colored option,
            select.uq-remark-colored option {
                background-color: #ffffff !important;
                color: #000000 !important;
                font-weight: 500 !important;
            }
        </style>
        <script>
            function uqOpenAssignDropdown(btn) {
                const cell = btn.closest('td.uq-assign-cell');
                if (!cell) return;
                const wrap = cell.querySelector('.uq-assign-dropdown-wrap');
                if (!wrap) return;
                btn.style.display = 'none';
                wrap.style.display = 'block';
                const sel = wrap.querySelector('select');
                if (sel) sel.focus();
            }

            function uqReassignClick(btn) {
                const cell = btn.closest('td.uq-assign-cell');
                if (!cell) return;
                const tmWrap = cell.querySelector('.uq-tm-wrap');
                const compWrap = cell.querySelector('.uq-completed-badge');
                const ddWrap = cell.querySelector('.uq-assign-dropdown-wrap');
                if (tmWrap) tmWrap.style.display = 'none';
                if (compWrap) compWrap.style.display = 'none';
                if (ddWrap) {
                    ddWrap.style.display = 'block';
                    const sel = ddWrap.querySelector('select');
                    if (sel) sel.focus();
                }
            }

            function uqCloseAssignDropdown(sel) {
                const cell = sel.closest('td.uq-assign-cell');
                if (!cell) return;
                const ddWrap = cell.querySelector('.uq-assign-dropdown-wrap');
                const btn = cell.querySelector('.uq-btn-assign');
                const tmWrap = cell.querySelector('.uq-tm-wrap');
                const compWrap = cell.querySelector('.uq-completed-badge');
                const hasAssigned = (sel.getAttribute('data-assigned') || '').trim() !== '';
                const uqChk = cell.querySelector('.wk-uq-chk');
                if (!hasAssigned && uqChk && uqChk.checked) {
                    if (ddWrap) ddWrap.style.display = 'block';
                    sel.style.display = 'none';
                    if (btn) btn.style.display = 'none';
                    return;
                }
                if (ddWrap) ddWrap.style.display = 'none';
                if (hasAssigned && compWrap) {
                    compWrap.style.display = 'inline-flex';
                } else if (hasAssigned && tmWrap) {
                    tmWrap.style.display = 'flex';
                } else if (btn) {
                    btn.style.display = 'inline-flex';
                }
            }

            function uqGetBgForState(state) {
                if (state === 'Completed') return '#198754';
                if (state === 'In Progress') return '#fd7e14';
                if (state === 'Assigned') return '#e7f1ff';
                return '#0d6efd';
            }

            function uqApplyInlineCellBg(cell, bg) {
                if (!cell) return;
                const fill = cell.querySelector('.uq-cell-fill');
                if (fill) {
                    fill.style.setProperty('background-color', bg, 'important');
                }
                cell.style.setProperty('background-color', bg, 'important');
                cell.style.setProperty('--bs-table-bg', bg, 'important');
                cell.style.setProperty('--bs-table-accent-bg', bg, 'important');
                cell.style.setProperty('--bs-table-striped-bg', bg, 'important');
                cell.style.setProperty('--bs-table-hover-bg', bg, 'important');
                cell.style.setProperty('box-shadow', 'none', 'important');
            }

            function uqSetCellState(cell, state) {
                if (!cell) return;
                const fill = cell.querySelector('.uq-cell-fill');
                cell.classList.remove('uq-state-unassigned', 'uq-state-assigned', 'uq-state-inprogress', 'uq-state-completed');
                if (fill) {
                    fill.classList.remove('uq-fill-unassigned', 'uq-fill-assigned', 'uq-fill-inprogress', 'uq-fill-completed');
                }
                if (state === 'Completed') {
                    cell.classList.add('uq-state-completed');
                    if (fill) fill.classList.add('uq-fill-completed');
                    uqApplyInlineCellBg(cell, '#198754');
                } else if (state === 'In Progress') {
                    cell.classList.add('uq-state-inprogress');
                    if (fill) fill.classList.add('uq-fill-inprogress');
                    uqApplyInlineCellBg(cell, '#fd7e14');
                } else if (state === 'Assigned') {
                    cell.classList.add('uq-state-assigned');
                    if (fill) fill.classList.add('uq-fill-assigned');
                    uqApplyInlineCellBg(cell, '#e7f1ff');
                } else {
                    cell.classList.add('uq-state-unassigned');
                    if (fill) fill.classList.add('uq-fill-unassigned');
                    uqApplyInlineCellBg(cell, '#0d6efd');
                }
            }

            function uqInitAllCellBgs() {
                document.querySelectorAll('td.uq-assign-cell').forEach(function(cell) {
                    if (cell.classList.contains('uq-state-completed')) uqApplyInlineCellBg(cell, '#198754');
                    else if (cell.classList.contains('uq-state-inprogress')) uqApplyInlineCellBg(cell, '#fd7e14');
                    else if (cell.classList.contains('uq-state-assigned')) uqApplyInlineCellBg(cell, '#e7f1ff');
                    else uqApplyInlineCellBg(cell, '#0d6efd');
                });
            }
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', uqInitAllCellBgs);
            } else {
                uqInitAllCellBgs();
            }

            function uqEscHtml(str) {
                return String(str || '').replace(/[&<>"']/g, function(m) {
                    return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m];
                });
            }

            function uqOnMemberAssigned(cell, assignedUser, assignedName, isTlOrSubtl, status, ipOnchange, doneOnchange, canUpdateStatus = true, pauseOnclick = '') {
                if (!cell) return;
                const container = cell.querySelector('.uq-cell-fill') || cell;
                const ddWrap = container.querySelector('.uq-assign-dropdown-wrap');
                const btn = container.querySelector('.uq-btn-assign');
                if (btn) btn.style.display = 'none';
                if (ddWrap) {
                    ddWrap.style.display = 'none';
                    const sel = ddWrap.querySelector('select');
                    if (sel) {
                        sel.setAttribute('data-assigned', assignedUser);
                        sel.setAttribute('data-previous', assignedUser);
                        sel.value = assignedUser;
                    }
                }
                const st = status || 'Assigned';
                uqSetCellState(cell, st === 'Completed' ? 'Completed' : (st === 'In Progress' ? 'In Progress' : 'Assigned'));

                const existingComp = container.querySelector('.uq-completed-badge');
                if (st === 'Completed' && existingComp) {
                    existingComp.textContent = `${assignedName} ✓`;
                    existingComp.setAttribute('data-user', assignedUser);
                    existingComp.style.display = 'inline-flex';
                    const oldTmWrap = container.querySelector('.uq-tm-wrap');
                    if (oldTmWrap) oldTmWrap.remove();
                    return;
                }
                if (existingComp) existingComp.remove();

                const isDone = (st === 'Completed');
                const isIp = (st === 'In Progress' || isDone);

                let tmWrap = container.querySelector('.uq-tm-wrap');
                if (!tmWrap) {
                    tmWrap = document.createElement('div');
                    tmWrap.className = 'uq-tm-wrap';
                    container.insertBefore(tmWrap, ddWrap || null);
                }
                const disAttr = canUpdateStatus ? '' : 'disabled style="cursor:not-allowed;opacity:0.65;"';
                const ipTitle = canUpdateStatus ? 'In Progress (records Start Time)' : 'Only assigned member can update status';
                const doneTitle = canUpdateStatus ? 'Completed (records End Time)' : 'Only assigned member can update status';
                const pauseHtml = pauseOnclick
                    ? `<button type="button" class="uq-btn-pause" title="Start In Progress first to Pause" ${isIp && !isDone ? '' : 'disabled'} onclick="${uqEscHtml(pauseOnclick)}"><i class="fas fa-pause"></i></button>`
                    : '';
                tmWrap.style.display = 'flex';
                tmWrap.innerHTML =
                    `<span class="uq-tm-name ${isTlOrSubtl ? 'uq-clickable' : ''}" title="${uqEscHtml(assignedName)} (${uqEscHtml(assignedUser)})${isTlOrSubtl ? ' - Click to change or unassign' : ''}" ${isTlOrSubtl ? 'onclick="uqReassignClick(this)"' : ''}>${uqEscHtml(assignedName)}</span>` +
                    `<div class="uq-chk-group">` +
                        `<label class="uq-chk-label" title="${uqEscHtml(ipTitle)}">` +
                            `<input type="checkbox" class="uq-chk-box uq-chk-ip" ${isIp ? 'checked' : ''} ${disAttr} onchange="${uqEscHtml(ipOnchange)}">` +
                        `</label>` +
                        pauseHtml +
                        `<label class="uq-chk-label" title="${uqEscHtml(doneTitle)}">` +
                            `<input type="checkbox" class="uq-chk-box uq-chk-done" ${isDone ? 'checked' : ''} ${disAttr} onchange="${uqEscHtml(doneOnchange)}">` +
                        `</label>` +
                    `</div>`;
            }

            function uqResetCellToUnassigned(cell) {
                if (!cell) return;
                const container = cell.querySelector('.uq-cell-fill') || cell;
                uqSetCellState(cell, 'Need to Assign');
                const tmWrap = container.querySelector('.uq-tm-wrap');
                if (tmWrap) tmWrap.remove();
                const compWrap = container.querySelector('.uq-completed-badge');
                if (compWrap) compWrap.remove();
                const ddWrap = container.querySelector('.uq-assign-dropdown-wrap');
                if (ddWrap) {
                    ddWrap.style.display = 'none';
                    const sel = ddWrap.querySelector('select');
                    if (sel) {
                        sel.setAttribute('data-assigned', '');
                        sel.setAttribute('data-previous', '');
                        sel.value = '';
                    }
                }
                let btn = container.querySelector('.uq-btn-assign');
                if (!btn) {
                    btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'uq-btn-assign';
                    btn.style.cssText = 'background-color:#ffffff !important;color:#0d6efd !important;';
                    btn.innerHTML = '<span style="color:#0d6efd !important;font-weight:700;">Assign</span>';
                    btn.setAttribute('onclick', 'uqOpenAssignDropdown(this)');
                    container.insertBefore(btn, ddWrap || null);
                }
                btn.style.display = 'inline-flex';
            }

            function uqSetCompletedCleanView(cell, displayName, memberId, isTlOrSubtl) {
                if (!cell) return;
                const container = cell.querySelector('.uq-cell-fill') || cell;
                uqSetCellState(cell, 'Completed');
                const tmWrap = container.querySelector('.uq-tm-wrap');
                if (tmWrap) tmWrap.style.display = 'none';
                let compWrap = container.querySelector('.uq-completed-badge');
                if (!compWrap) {
                    compWrap = document.createElement('span');
                    container.insertBefore(compWrap, container.querySelector('.uq-assign-dropdown-wrap') || null);
                }
                compWrap.className = 'uq-completed-badge' + (isTlOrSubtl ? ' uq-clickable' : '');
                if (isTlOrSubtl) {
                    compWrap.setAttribute('onclick', 'uqReassignClick(this)');
                    compWrap.title = 'Completed - Click to change or unassign';
                }
                const label = `${displayName} ✓`;
                compWrap.textContent = label;
                compWrap.style.display = 'inline-flex';
            }

            function uqGetCellPrevState(cell) {
                if (!cell) return 'Assigned';
                if (cell.classList.contains('uq-state-completed')) return 'Completed';
                if (cell.classList.contains('uq-state-inprogress')) return 'In Progress';
                if (cell.classList.contains('uq-state-unassigned')) return 'Need to Assign';
                return 'Assigned';
            }

            function uqSyncCheckboxesFromState(cell, state) {
                if (!cell) return;
                const ipChk = cell.querySelector('.uq-chk-ip');
                const doneChk = cell.querySelector('.uq-chk-done');
                if (state === 'Completed') {
                    if (ipChk) ipChk.checked = true;
                    if (doneChk) doneChk.checked = true;
                    uqSetCellState(cell, 'Completed');
                } else if (state === 'In Progress') {
                    if (ipChk) ipChk.checked = true;
                    if (doneChk) doneChk.checked = false;
                    uqSetCellState(cell, 'In Progress');
                } else {
                    if (ipChk) ipChk.checked = false;
                    if (doneChk) doneChk.checked = false;
                    uqSetCellState(cell, 'Assigned');
                }
            }

            function uqApplyRemarkColor(sel) {
                if (!sel) return;
                sel.classList.add('uq-remark-colored');
                sel.querySelectorAll('option').forEach(function(opt) {
                    opt.style.setProperty('background-color', '#ffffff', 'important');
                    opt.style.setProperty('color', '#000000', 'important');
                });
                const val = (sel.value || '').trim().toLowerCase();
                let bg = '', fg = '', bd = '';
                if (val === 'hold') {
                    bg = '#0d6efd'; fg = '#ffffff'; bd = '#0a58ca';
                } else if (val === 'query' || val === 'reference pending' || val === 'reference pending/doubt') {
                    bg = '#ffc107'; fg = '#212529'; bd = '#e0a800';
                } else if (val === 'query received' || val === 'query recieved') {
                    bg = '#198754'; fg = '#ffffff'; bd = '#146c43';
                } else if (val === 'urgent') {
                    bg = '#dc3545'; fg = '#ffffff'; bd = '#b02a37';
                }
                if (bg) {
                    sel.style.setProperty('background-color', bg, 'important');
                    sel.style.setProperty('color', fg, 'important');
                    sel.style.setProperty('border-color', bd, 'important');
                    sel.style.setProperty('font-weight', '600', 'important');
                } else {
                    sel.style.removeProperty('background-color');
                    sel.style.removeProperty('color');
                    sel.style.removeProperty('border-color');
                    sel.style.removeProperty('font-weight');
                }
            }

            function uqInitRemarkColors() {
                document.querySelectorAll('table').forEach(function(tbl) {
                    const ths = tbl.querySelectorAll('thead tr th');
                    const remIdxs = [];
                    ths.forEach(function(th, idx) {
                        const txt = (th.textContent || '').trim().toUpperCase();
                        if (txt === 'REMARKS' || txt === 'REMARK') remIdxs.push(idx);
                    });
                    if (!remIdxs.length) return;
                    tbl.querySelectorAll('tbody tr').forEach(function(tr) {
                        remIdxs.forEach(function(idx) {
                            const td = tr.children[idx];
                            if (!td) return;
                            td.querySelectorAll('select').forEach(function(sel) {
                                uqApplyRemarkColor(sel);
                                if (!sel.dataset.uqRemarkBound) {
                                    sel.dataset.uqRemarkBound = '1';
                                    sel.addEventListener('change', function() { uqApplyRemarkColor(sel); });
                                }
                            });
                        });
                    });
                });
            }
            function uqLeftAlignTextColumns() {
                document.querySelectorAll('table.table').forEach(function(tbl) {
                    var ths = tbl.querySelectorAll('thead th');
                    var targetIdx = [];
                    ths.forEach(function(th, idx) {
                        var txt = (th.textContent || '').trim().toLowerCase();
                        if (txt === 'client' || txt === 'journal' || txt === 'journals' || txt === 'article' || txt === 'articles') {
                            targetIdx.push(idx);
                            th.style.setProperty('text-align', 'left', 'important');
                        }
                    });
                    if (!targetIdx.length) return;
                    tbl.querySelectorAll('tbody tr').forEach(function(tr) {
                        targetIdx.forEach(function(idx) {
                            var td = tr.children[idx];
                            if (td) td.style.setProperty('text-align', 'left', 'important');
                        });
                    });
                });
            }
            if (document.readyState === 'loading') {
                document.addEventListener('DOMContentLoaded', uqInitRemarkColors);
                document.addEventListener('DOMContentLoaded', uqLeftAlignTextColumns);
            } else {
                uqInitRemarkColors();
                uqLeftAlignTextColumns();
            }

            window.uqCloseAllMultiMenus = function() {
                document.querySelectorAll('.uq-multi-popover').forEach(function(m) {
                    m.style.display = 'none';
                    m.style.visibility = '';
                });
            };
            document.addEventListener('click', function() {
                if (typeof window.uqCloseAllMultiMenus === 'function') {
                    window.uqCloseAllMultiMenus();
                }
            });
            window.addEventListener('scroll', function(ev) {
                if (ev && ev.target && ev.target.closest && ev.target.closest('.uq-multi-popover')) return;
                if (typeof window.uqCloseAllMultiMenus === 'function') {
                    window.uqCloseAllMultiMenus();
                }
            }, true);
            window.uqOpenMultiAssignMenu = function(ev, triggerEl) {
                if (ev) ev.stopPropagation();
                var cell = triggerEl ? triggerEl.closest('td.uq-assign-cell') : null;
                if (!cell) return;
                var menu = cell._uqMultiPopover || cell.querySelector('.uq-multi-popover');
                if (!menu) return;
                var isOpen = (menu.style.display === 'block');
                window.uqCloseAllMultiMenus();
                if (!isOpen) {
                    if (menu.parentElement !== document.body) {
                        menu._originCell = cell;
                        cell._uqMultiPopover = menu;
                        document.body.appendChild(menu);
                    }
                    menu.style.visibility = 'hidden';
                    menu.style.display = 'block';
                    var menuW = menu.offsetWidth || 250;
                    var menuH = menu.offsetHeight || 180;
                    var rect = triggerEl.getBoundingClientRect();
                    var leftPos = Math.min(rect.left, window.innerWidth - menuW - 8);
                    var spaceBelow = window.innerHeight - rect.bottom - 8;
                    var spaceAbove = rect.top - 8;
                    var topPos;
                    if (spaceBelow >= menuH || spaceBelow >= spaceAbove) {
                        topPos = Math.min(rect.bottom + 4, window.innerHeight - menuH - 8);
                    } else {
                        topPos = Math.max(8, rect.top - menuH - 4);
                    }
                    menu.style.left = Math.max(8, leftPos) + 'px';
                    menu.style.top = Math.max(8, topPos) + 'px';
                    menu.style.visibility = 'visible';
                }
            };
            window.uqApplyMultiAssign = function(btnEl, rowId, stage, fnName) {
                var menu = btnEl ? btnEl.closest('.uq-multi-popover') : null;
                if (!menu) return;
                var chks = menu.querySelectorAll('input[type="checkbox"].uq-multi-chk:checked');
                var vals = [];
                var names = [];
                chks.forEach(function(c) {
                    vals.push(c.value);
                    names.push(c.getAttribute('data-name') || c.value);
                });
                var joined = vals.join(', ');
                if (!joined) {
                    if (typeof showNotification === 'function') {
                        showNotification('warning', 'Please select at least one team member.');
                    } else {
                        alert('Please select at least one team member.');
                    }
                    return;
                }
                menu.style.display = 'none';
                var cell = menu._originCell || null;
                if (fnName && typeof window[fnName] === 'function') {
                    window[fnName](rowId, stage, joined, names.join(', '), cell);
                }
            };
            window.uqClearMultiAssign = function(btnEl, rowId, stage, fnName) {
                var menu = btnEl ? btnEl.closest('.uq-multi-popover') : null;
                if (!menu) return;
                menu.querySelectorAll('input[type="checkbox"].uq-multi-chk').forEach(function(c) {
                    c.checked = false;
                });
                menu.style.display = 'none';
                var cell = menu._originCell || null;
                if (fnName && typeof window[fnName] === 'function') {
                    window[fnName](rowId, stage, '__UNASSIGN__', '', cell);
                }
            };
        </script>
        <?php
    }
}

if (!function_exists('uqResolveDisplayName')) {
    function uqResolveDisplayName($username, $tms) {
        $u = trim((string)$username);
        if ($u === '') return '';
        if (strpos($u, ',') !== false) {
            $parts = array_values(array_filter(array_map('trim', explode(',', $u)), fn($x) => $x !== ''));
            $resolved = [];
            foreach ($parts as $part) {
                $found = $part;
                foreach ($tms as $tm) {
                    if (strcasecmp(trim((string)($tm['employee_username'] ?? '')), $part) === 0) {
                        $found = trim((string)($tm['employee_name'] ?? $part));
                        break;
                    }
                }
                $resolved[] = $found;
            }
            return implode(', ', $resolved);
        }
        foreach ($tms as $tm) {
            if (strcasecmp(trim((string)($tm['employee_username'] ?? '')), $u) === 0) {
                return trim((string)($tm['employee_name'] ?? $u));
            }
        }
        return $u;
    }
}

if (!function_exists('renderUqAssignCellInner')) {
    /**
     * Renders the inner HTML of a <td class="uq-assign-cell ...">
     */
    function renderUqAssignCellInner(array $opts) {
        $assigned_user    = trim((string)($opts['assigned_user'] ?? ''));
        $assigned_name    = trim((string)($opts['assigned_name'] ?? ''));
        if ($assigned_user !== '' && $assigned_name === '') {
            $assigned_name = uqResolveDisplayName($assigned_user, $opts['tms'] ?? []);
        }
        $status           = trim((string)($opts['status'] ?? 'Need to Assign'));
        $is_tl_or_subtl   = !empty($opts['is_tl_or_subtl']);
        $current_username = trim((string)($opts['current_username'] ?? ''));
        $tms              = $opts['tms'] ?? [];
        $select_class     = trim((string)($opts['select_class'] ?? 'assign-select'));
        $assign_onchange  = (string)($opts['assign_onchange'] ?? '');
        $ip_onchange      = (string)($opts['ip_onchange'] ?? '');
        $done_onchange    = (string)($opts['done_onchange'] ?? '');
        $placeholder      = (string)($opts['placeholder'] ?? 'Select Member');

        $completed_clean  = !empty($opts['completed_clean']);
        $completed_date   = trim((string)($opts['completed_date'] ?? ''));
        $allow_self_assign = !empty($opts['allow_self_assign']);
        $show_all_members  = !empty($opts['show_all_members']);
        $show_pause_btn    = !empty($opts['show_pause_btn']);
        $is_paused         = !empty($opts['is_paused']);
        $pause_onclick     = (string)($opts['pause_onclick'] ?? '');
        $only_assigned_can_complete = !empty($opts['only_assigned_can_complete']);
        $multi_select     = !empty($opts['multi_select']);
        $multi_row_id     = (int)($opts['row_id'] ?? 0);
        $multi_stage      = (string)($opts['stage'] ?? '');
        $multi_assign_fn  = (string)($opts['multi_assign_fn'] ?? 'assignMultiTM');
        $member_items     = is_array($opts['member_items'] ?? null) ? $opts['member_items'] : [];
        $show_uq_checkbox = !empty($opts['show_uq_checkbox']);
        $is_uq_checked    = !empty($opts['is_uq_checked']);
        $uq_onchange      = (string)($opts['uq_onchange'] ?? '');

        $assigned_list = array_values(array_filter(array_map('trim', explode(',', $assigned_user)), fn($x) => $x !== ''));
        $is_cur_in_assigned = false;
        foreach ($assigned_list as $au) {
            if (strcasecmp($au, $current_username) === 0) {
                $is_cur_in_assigned = true;
                break;
            }
        }
        $can_update_status = $is_tl_or_subtl || $is_cur_in_assigned;

        $is_unassigned  = ($assigned_user === '');
        $is_completed   = ($status === 'Completed');
        $is_inprogress  = ($status === 'In Progress');

        $h = function ($v) {
            return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
        };

        $fill_cls = 'uq-fill-unassigned';
        $fill_bg  = '#0d6efd';
        if ($assigned_user !== '') {
            if ($is_completed) {
                $fill_cls = 'uq-fill-completed';
                $fill_bg  = '#198754';
            } elseif ($is_inprogress) {
                $fill_cls = 'uq-fill-inprogress';
                $fill_bg  = '#fd7e14';
            } else {
                $fill_cls = 'uq-fill-assigned';
                $fill_bg  = '#e7f1ff';
            }
        }

        ob_start();
        echo '<div class="uq-cell-fill ' . $fill_cls . '" style="background-color:' . $fill_bg . ' !important;">';
        if ($is_unassigned) {
            if ($multi_select) {
                if ($is_tl_or_subtl || $allow_self_assign) {
                    ?>
                    <button type="button" class="uq-btn-assign" style="background-color:#ffffff !important;color:#0d6efd !important;" onclick="uqOpenMultiAssignMenu(event, this)"><span style="color:#0d6efd !important;font-weight:700;">Assign</span></button>
                    <div class="uq-multi-popover" onclick="event.stopPropagation()">
                        <div class="uq-multi-list">
                            <?php foreach ($tms as $tm):
                                $u = trim((string)($tm['employee_username'] ?? ''));
                                $n = trim((string)($tm['employee_name'] ?? $u));
                                if ($u === '') continue;
                            ?>
                                <label class="uq-multi-item">
                                    <input type="checkbox" class="form-check-input m-0 uq-multi-chk" value="<?= $h($u) ?>" data-name="<?= $h($n) ?>">
                                    <span><?= $h($n) ?> <small class="text-muted">(<?= $h($u) ?>)</small></span>
                                </label>
                            <?php endforeach; ?>
                        </div>
                        <div class="d-flex justify-content-end gap-1 pt-1 border-top">
                            <button type="button" class="btn btn-primary btn-sm py-0 px-2" style="font-size:0.75rem;" onclick="uqApplyMultiAssign(this, <?= $multi_row_id ?>, '<?= $h($multi_stage) ?>', '<?= $h($multi_assign_fn) ?>')">Assign</button>
                        </div>
                    </div>
                    <?php
                } else {
                    ?>
                    <button type="button" class="uq-btn-assign" style="background-color:#ffffff !important;color:#0d6efd !important;" title="Only TL and SubTL can assign members" onclick="if(typeof showNotification==='function'){showNotification('danger','Only SubTL and Team Lead have access to assign members.');}else{alert('Only SubTL and Team Lead have access to assign members.');}"><span style="color:#0d6efd !important;font-weight:700;">Assign</span></button>
                    <?php
                }
            } elseif ($is_tl_or_subtl || $allow_self_assign) {
                $uq_only_mode = ($show_uq_checkbox && $is_uq_checked);
                ?>
                <button type="button" class="uq-btn-assign" style="background-color:#ffffff !important;color:#0d6efd !important;<?= $uq_only_mode ? 'display:none;' : '' ?>" onclick="uqOpenAssignDropdown(this)"><span style="color:#0d6efd !important;font-weight:700;">Assign</span></button>
                <div class="uq-assign-dropdown-wrap" style="<?= $uq_only_mode ? 'display:block;' : 'display:none;' ?>">
                    <?php if ($show_uq_checkbox): ?>
                        <label class="d-inline-flex align-items-center justify-content-center gap-1 <?= $uq_only_mode ? 'mb-0' : 'mb-1' ?> px-2 py-0 rounded border <?= $is_uq_checked ? 'bg-primary border-primary' : 'bg-light border-secondary-subtle' ?> wk-uq-label" style="cursor:pointer; font-size:10px; font-weight:700; width:100%; color:<?= $is_uq_checked ? '#ffffff' : '#0f172a' ?> !important;" onmousedown="event.preventDefault();">
                            <input type="checkbox" class="wk-uq-chk m-0" style="width:11px; height:11px; accent-color:#0d6efd;" <?= $is_uq_checked ? 'checked' : '' ?> onchange="<?= $h($uq_onchange) ?>">
                            <span style="color:<?= $is_uq_checked ? '#ffffff' : '#0f172a' ?> !important; font-weight:700;">UQ</span>
                        </label>
                    <?php endif; ?>
                    <select class="form-select form-select-sm <?= $h($select_class) ?>"
                            style="background-color:#ffffff !important;color:#000000 !important;<?= $uq_only_mode ? 'display:none;' : '' ?>"
                            data-assigned=""
                            data-previous=""
                            onchange="<?= $h($assign_onchange) ?>"
                            onblur="uqCloseAssignDropdown(this)">
                        <option value="" style="background-color:#ffffff !important;color:#000000 !important;"><?= $h($placeholder) ?></option>
                        <?php foreach ($tms as $tm):
                            $u = trim((string)($tm['employee_username'] ?? ''));
                            $n = trim((string)($tm['employee_name'] ?? $u));
                            if ($u === '') continue;
                            if (!$is_tl_or_subtl && !$show_all_members && $u !== $current_username) continue;
                        ?>
                            <option value="<?= $h($u) ?>" data-name="<?= $h($n) ?>" style="background-color:#ffffff !important;color:#000000 !important;"><?= $h($n) ?> (<?= $h($u) ?>)</option>
                        <?php endforeach; ?>
                        <?php if (!$is_tl_or_subtl && $current_username !== ''):
                            $found_cur = false;
                            foreach ($tms as $tm) {
                                if (trim((string)($tm['employee_username'] ?? '')) === $current_username) { $found_cur = true; break; }
                            }
                            if (!$found_cur): ?>
                                <option value="<?= $h($current_username) ?>" data-name="<?= $h($current_username) ?>" style="background-color:#ffffff !important;color:#000000 !important;"><?= $h($current_username) ?></option>
                        <?php endif; endif; ?>
                    </select>
                </div>
                <?php
            } else {
                // Members do not have access to assign other members
                ?>
                <button type="button" class="uq-btn-assign" style="background-color:#ffffff !important;color:#0d6efd !important;" title="Only TL and SubTL can assign members" onclick="if(typeof showNotification==='function'){showNotification('danger','Only SubTL and Team Lead have access to assign members.');}else{alert('Only SubTL and Team Lead have access to assign members.');}"><span style="color:#0d6efd !important;font-weight:700;">Assign</span></button>
                <?php
            }
        } elseif (count($member_items) > 1) {
            ?>
            <div class="uq-multi-member-list">
                <?php foreach ($member_items as $mitem):
                    $mu = trim((string)($mitem['username'] ?? ''));
                    $mn = trim((string)($mitem['name'] ?? $mu));
                    $mst = trim((string)($mitem['status'] ?? 'Need to Assign'));
                    $m_paused = !empty($mitem['is_paused']);
                    $m_ip = ($mst === 'In Progress');
                    $m_done = ($mst === 'Completed');
                    $m_row_cls = $m_done ? 'uq-row-completed' : ($m_ip ? 'uq-row-inprogress' : 'uq-row-assigned');
                    $m_ip_on = (string)($mitem['ip_onchange'] ?? $ip_onchange);
                    $m_done_on = (string)($mitem['done_onchange'] ?? $done_onchange);
                    $m_pause_on = (string)($mitem['pause_onclick'] ?? $pause_onclick);
                    $m_can_upd = $is_tl_or_subtl || (strcasecmp($mu, $current_username) === 0);
                ?>
                    <div class="uq-multi-member-row <?= $m_row_cls ?>" data-member="<?= $h($mu) ?>">
                        <?php if ($multi_select && ($is_tl_or_subtl || $allow_self_assign)): ?>
                            <span class="uq-tm-name uq-clickable" title="<?= $h($mn) ?> (<?= $h($mu) ?>) - Click to change or unassign" onclick="uqOpenMultiAssignMenu(event, this)"><?= $h($mn) ?></span>
                        <?php else: ?>
                            <span class="uq-tm-name" title="<?= $h($mn) ?> (<?= $h($mu) ?>)"><?= $h($mn) ?></span>
                        <?php endif; ?>
                        <div class="uq-chk-group">
                            <label class="uq-chk-label" title="<?= $m_can_upd ? 'In Progress (records Start Time)' : 'Only assigned member can update status' ?>">
                                <input type="checkbox" class="uq-chk-box uq-chk-ip"
                                       <?= ($m_ip || $m_done) ? 'checked' : '' ?>
                                       <?= $m_can_upd ? '' : 'disabled style="cursor:not-allowed;opacity:0.65;"' ?>
                                       onchange="<?= $h($m_ip_on) ?>">
                            </label>
                            <?php if ($show_pause_btn): ?>
                                <button type="button"
                                        class="uq-btn-pause <?= $m_paused ? 'is-paused' : '' ?>"
                                        data-paused="<?= $m_paused ? '1' : '0' ?>"
                                        title="<?= $m_paused ? 'Paused - Click to Resume' : ($m_ip ? 'Pause Timer' : 'Start In Progress first to Pause') ?>"
                                        <?= ($m_can_upd && $m_ip && !$m_done) ? '' : 'disabled' ?>
                                        onclick="<?= $h($m_pause_on) ?>">
                                    <i class="fas <?= $m_paused ? 'fa-play' : 'fa-pause' ?>"></i>
                                </button>
                            <?php endif; ?>
                            <label class="uq-chk-label" title="<?= $m_paused ? 'Paused - Resume first before marking Completed' : ($m_can_upd ? 'Completed (records End Time)' : 'Only assigned member can update status') ?>">
                                <input type="checkbox" class="uq-chk-box uq-chk-done"
                                       <?= $m_done ? 'checked' : '' ?>
                                       <?= ($m_can_upd && !$m_paused) ? '' : 'disabled style="cursor:not-allowed;opacity:0.55;"' ?>
                                       onchange="<?= $h($m_done_on) ?>">
                            </label>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
            <?php if ($multi_select && ($is_tl_or_subtl || $allow_self_assign)): ?>
                <div class="uq-multi-popover" onclick="event.stopPropagation()">
                    <div class="uq-multi-list">
                        <?php foreach ($tms as $tm):
                            $u = trim((string)($tm['employee_username'] ?? ''));
                            $n = trim((string)($tm['employee_name'] ?? $u));
                            if ($u === '') continue;
                            $is_chk = false;
                            foreach ($assigned_list as $au) {
                                if (strcasecmp($au, $u) === 0) { $is_chk = true; break; }
                            }
                        ?>
                            <label class="uq-multi-item">
                                <input type="checkbox" class="form-check-input m-0 uq-multi-chk" value="<?= $h($u) ?>" data-name="<?= $h($n) ?>" <?= $is_chk ? 'checked' : '' ?>>
                                <span><?= $h($n) ?> <small class="text-muted">(<?= $h($u) ?>)</small></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <div class="d-flex justify-content-between gap-1 pt-1 border-top">
                        <?php if ($is_tl_or_subtl): ?>
                            <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2" style="font-size:0.75rem;" onclick="uqClearMultiAssign(this, <?= $multi_row_id ?>, '<?= $h($multi_stage) ?>', '<?= $h($multi_assign_fn) ?>')">Unassign</button>
                        <?php else: ?><span></span><?php endif; ?>
                        <button type="button" class="btn btn-primary btn-sm py-0 px-2" style="font-size:0.75rem;" onclick="uqApplyMultiAssign(this, <?= $multi_row_id ?>, '<?= $h($multi_stage) ?>', '<?= $h($multi_assign_fn) ?>')">Update</button>
                    </div>
                </div>
            <?php endif;
        } elseif ($is_completed && $completed_clean) {
            $comp_label = $assigned_name . ' ✓';
            if ($multi_select && ($is_tl_or_subtl || $allow_self_assign)) {
                ?>
                <span class="uq-completed-badge uq-clickable" title="<?= $h($assigned_name) ?> (<?= $h($assigned_user) ?>) - Click to change or unassign" onclick="uqOpenMultiAssignMenu(event, this)"><?= $h($comp_label) ?></span>
                <div class="uq-multi-popover" onclick="event.stopPropagation()">
                    <div class="uq-multi-list">
                        <?php foreach ($tms as $tm):
                            $u = trim((string)($tm['employee_username'] ?? ''));
                            $n = trim((string)($tm['employee_name'] ?? $u));
                            if ($u === '') continue;
                            $is_chk = false;
                            foreach ($assigned_list as $au) {
                                if (strcasecmp($au, $u) === 0) { $is_chk = true; break; }
                            }
                        ?>
                            <label class="uq-multi-item">
                                <input type="checkbox" class="form-check-input m-0 uq-multi-chk" value="<?= $h($u) ?>" data-name="<?= $h($n) ?>" <?= $is_chk ? 'checked' : '' ?>>
                                <span><?= $h($n) ?> <small class="text-muted">(<?= $h($u) ?>)</small></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <div class="d-flex justify-content-between gap-1 pt-1 border-top">
                        <?php if ($is_tl_or_subtl): ?>
                            <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2" style="font-size:0.75rem;" onclick="uqClearMultiAssign(this, <?= $multi_row_id ?>, '<?= $h($multi_stage) ?>', '<?= $h($multi_assign_fn) ?>')">Unassign</button>
                        <?php else: ?><span></span><?php endif; ?>
                        <button type="button" class="btn btn-primary btn-sm py-0 px-2" style="font-size:0.75rem;" onclick="uqApplyMultiAssign(this, <?= $multi_row_id ?>, '<?= $h($multi_stage) ?>', '<?= $h($multi_assign_fn) ?>')">Update</button>
                    </div>
                </div>
                <?php
            } elseif ($is_tl_or_subtl) {
                ?>
                <span class="uq-completed-badge uq-clickable" title="<?= $h($assigned_name) ?> (<?= $h($assigned_user) ?>) - Click to change or unassign" onclick="uqReassignClick(this)"><?= $h($comp_label) ?></span>
                <?php
            } else {
                ?>
                <span class="uq-completed-badge" title="<?= $h($assigned_name) ?> (<?= $h($assigned_user) ?>)"><?= $h($comp_label) ?></span>
                <?php
            }
            if ($is_tl_or_subtl): ?>
                <div class="uq-assign-dropdown-wrap" style="display:none;">
                    <select class="form-select form-select-sm <?= $h($select_class) ?>"
                            style="background-color:#ffffff !important;color:#000000 !important;"
                            data-assigned="<?= $h($assigned_user) ?>"
                            data-previous="<?= $h($assigned_user) ?>"
                            onchange="<?= $h($assign_onchange) ?>"
                            onblur="uqCloseAssignDropdown(this)">
                        <option value="" style="background-color:#ffffff !important;color:#000000 !important;"><?= $h($placeholder) ?></option>
                        <?php foreach ($tms as $tm):
                            $u = trim((string)($tm['employee_username'] ?? ''));
                            $n = trim((string)($tm['employee_name'] ?? $u));
                            if ($u === '') continue;
                        ?>
                            <option value="<?= $h($u) ?>" data-name="<?= $h($n) ?>" style="background-color:#ffffff !important;color:#000000 !important;" <?= ($assigned_user === $u) ? 'selected' : '' ?>><?= $h($n) ?> (<?= $h($u) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif;
        } else {
            ?>
            <div class="uq-tm-wrap">
                <?php if ($multi_select && ($is_tl_or_subtl || $allow_self_assign)): ?>
                    <span class="uq-tm-name uq-clickable" title="<?= $h($assigned_name) ?> (<?= $h($assigned_user) ?>) - Click to change or unassign" onclick="uqOpenMultiAssignMenu(event, this)"><?= $h($assigned_name) ?></span>
                <?php elseif ($is_tl_or_subtl): ?>
                    <span class="uq-tm-name uq-clickable" title="<?= $h($assigned_name) ?> (<?= $h($assigned_user) ?>) - Click to change or unassign" onclick="uqReassignClick(this)"><?= $h($assigned_name) ?></span>
                <?php else: ?>
                    <span class="uq-tm-name" title="<?= $h($assigned_name) ?> (<?= $h($assigned_user) ?>)"><?= $h($assigned_name) ?></span>
                <?php endif; ?>
                <div class="uq-chk-group">
                    <label class="uq-chk-label" title="<?= $can_update_status ? 'In Progress (records Start Time)' : 'Only assigned member can update status' ?>">
                        <input type="checkbox" class="uq-chk-box uq-chk-ip"
                               <?= ($is_inprogress || $is_completed) ? 'checked' : '' ?>
                               <?= $can_update_status ? '' : 'disabled style="cursor:not-allowed;opacity:0.65;"' ?>
                               onchange="<?= $h($ip_onchange) ?>">
                    </label>
                    <?php if ($show_pause_btn): ?>
                        <button type="button"
                                class="uq-btn-pause <?= $is_paused ? 'is-paused' : '' ?>"
                                data-paused="<?= $is_paused ? '1' : '0' ?>"
                                title="<?= $is_paused ? 'Paused - Click to Resume' : ($is_inprogress ? 'Pause Timer' : 'Start In Progress first to Pause') ?>"
                                <?= ($can_update_status && $is_inprogress && !$is_completed) ? '' : 'disabled' ?>
                                onclick="<?= $h($pause_onclick) ?>">
                            <i class="fas <?= $is_paused ? 'fa-play' : 'fa-pause' ?>"></i>
                        </button>
                    <?php endif; ?>
                    <label class="uq-chk-label" title="<?= $is_paused ? 'Paused - Resume first before marking Completed' : ($can_update_status ? 'Completed (records End Time)' : 'Only assigned member can update status') ?>">
                        <input type="checkbox" class="uq-chk-box uq-chk-done"
                               <?= $is_completed ? 'checked' : '' ?>
                               <?= ($can_update_status && !$is_paused) ? '' : 'disabled style="cursor:not-allowed;opacity:0.55;"' ?>
                               onchange="<?= $h($done_onchange) ?>">
                    </label>
                </div>
            </div>
            <?php if ($multi_select && ($is_tl_or_subtl || $allow_self_assign)): ?>
                <div class="uq-multi-popover" onclick="event.stopPropagation()">
                    <div class="uq-multi-list">
                        <?php foreach ($tms as $tm):
                            $u = trim((string)($tm['employee_username'] ?? ''));
                            $n = trim((string)($tm['employee_name'] ?? $u));
                            if ($u === '') continue;
                            $is_chk = false;
                            foreach ($assigned_list as $au) {
                                if (strcasecmp($au, $u) === 0) { $is_chk = true; break; }
                            }
                        ?>
                            <label class="uq-multi-item">
                                <input type="checkbox" class="form-check-input m-0 uq-multi-chk" value="<?= $h($u) ?>" data-name="<?= $h($n) ?>" <?= $is_chk ? 'checked' : '' ?>>
                                <span><?= $h($n) ?> <small class="text-muted">(<?= $h($u) ?>)</small></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <div class="d-flex justify-content-between gap-1 pt-1 border-top">
                        <?php if ($is_tl_or_subtl): ?>
                            <button type="button" class="btn btn-outline-danger btn-sm py-0 px-2" style="font-size:0.75rem;" onclick="uqClearMultiAssign(this, <?= $multi_row_id ?>, '<?= $h($multi_stage) ?>', '<?= $h($multi_assign_fn) ?>')">Unassign</button>
                        <?php else: ?><span></span><?php endif; ?>
                        <button type="button" class="btn btn-primary btn-sm py-0 px-2" style="font-size:0.75rem;" onclick="uqApplyMultiAssign(this, <?= $multi_row_id ?>, '<?= $h($multi_stage) ?>', '<?= $h($multi_assign_fn) ?>')">Update</button>
                    </div>
                </div>
            <?php elseif ($is_tl_or_subtl): ?>
                <div class="uq-assign-dropdown-wrap" style="display:none;">
                    <select class="form-select form-select-sm <?= $h($select_class) ?>"
                            style="background-color:#ffffff !important;color:#000000 !important;"
                            data-assigned="<?= $h($assigned_user) ?>"
                            data-previous="<?= $h($assigned_user) ?>"
                            onchange="<?= $h($assign_onchange) ?>"
                            onblur="uqCloseAssignDropdown(this)">
                        <option value="" style="background-color:#ffffff !important;color:#000000 !important;"><?= $h($placeholder) ?></option>
                        <?php foreach ($tms as $tm):
                            $u = trim((string)($tm['employee_username'] ?? ''));
                            $n = trim((string)($tm['employee_name'] ?? $u));
                            if ($u === '') continue;
                        ?>
                            <option value="<?= $h($u) ?>" data-name="<?= $h($n) ?>" style="background-color:#ffffff !important;color:#000000 !important;" <?= ($assigned_user === $u) ? 'selected' : '' ?>><?= $h($n) ?> (<?= $h($u) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
            <?php endif;
        }
        echo '</div>';
        return ob_get_clean();
    }
}

if (!function_exists('uqStatusBadgeHtml')) {
    function uqStatusBadgeHtml($label, $is_done = false) {
        $l = trim((string)$label);
        $low = strtolower($l);
        if ($is_done || in_array($low, ['completed', 'done', 'le done', 'le-qc done', 'le & le-qc done'])) {
            $cls = 'bg-success';
            $style = '';
        } elseif (in_array($low, ['in progress', 'inprogress', 'wip'])) {
            $cls = '';
            $style = 'background-color: #fd7e14 !important; color: #ffffff !important;';
        } elseif ($low === 'pending') {
            $cls = '';
            $style = 'background-color: #ffc107 !important; color: #212529 !important;';
        } elseif (in_array($low, ['need to assign', 'assigned'])) {
            $cls = '';
            $style = 'background-color: #0d6efd !important; color: #ffffff !important;';
        } else {
            $cls = 'bg-secondary';
            $style = '';
        }
        $h_label = htmlspecialchars($l, ENT_QUOTES, 'UTF-8');
        return '<span class="badge ' . $cls . '" style="' . $style . '">' . $h_label . '</span>';
    }
}

if (!function_exists('uqRenderStageStatusTd')) {
    function uqRenderStageStatusTd($status_label, $is_done, $emp_id = '', $emp_name = '', $extra_td_class = '') {
        $h = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); };
        $emp_id = trim((string)$emp_id);
        $emp_name = trim((string)$emp_name);
        $display_name = ($emp_name !== '') ? $emp_name : $emp_id;
        $raw_label = trim((string)$status_label);
        $low = strtolower($raw_label);

        if ($is_done || in_array($low, ['completed', 'done', 'le done', 'le-qc done', 'le & le-qc done'])) {
            $bg = '#198754';
            $fg = '#ffffff';
            $text = ($display_name !== '') ? ($display_name . ' ✓') : 'Completed ✓';
            $cls = trim('uq-status-completed-cell ' . $extra_td_class);
        } elseif ($low === 'pending') {
            $bg = '#ffc107';
            $fg = '#212529';
            $text = ($display_name !== '') ? $display_name : 'Pending';
            $cls = trim($extra_td_class);
        } elseif (in_array($low, ['in progress', 'inprogress', 'wip'])) {
            $bg = '#fd7e14';
            $fg = '#ffffff';
            $text = ($display_name !== '') ? $display_name : 'In Progress';
            $cls = trim($extra_td_class);
        } elseif (in_array($low, ['need to assign', 'assigned'])) {
            $bg = '#0d6efd';
            $fg = '#ffffff';
            $text = ($display_name !== '') ? $display_name : ($raw_label !== '' ? $raw_label : 'Need to Assign');
            $cls = trim($extra_td_class);
        } else {
            $bg = '#6c757d';
            $fg = '#ffffff';
            $text = ($display_name !== '') ? $display_name : ($raw_label !== '' ? $raw_label : 'N/A');
            $cls = trim($extra_td_class);
        }

        $title = ($emp_name !== '' && $emp_id !== '') ? ($emp_name . ' (' . $emp_id . ') - ' . $raw_label) : ($raw_label !== '' ? $raw_label : $text);
        $cls_attr = $cls !== '' ? ' class="' . $h($cls) . '"' : '';
        $style = "background-color: {$bg} !important; --bs-table-bg: {$bg} !important; --bs-table-accent-bg: {$bg} !important; --bs-table-striped-bg: {$bg} !important; --bs-table-hover-bg: {$bg} !important; box-shadow: inset 0 0 0 9999px {$bg} !important; color: {$fg} !important; vertical-align: middle !important; text-align: center !important; white-space: nowrap !important;";
        return '<td' . $cls_attr . ' style="' . $style . '"><span class="uq-status-completed-label" style="color:' . $fg . ' !important; white-space:nowrap !important; word-break:normal !important; overflow-wrap:normal !important;" title="' . $h($title) . '">' . $h($text) . '</span></td>';
    }
}

if (!function_exists('getUqAssignCellStateClass')) {
    function getUqAssignCellStateClass($assigned_user, $status) {
        $assigned_user = trim((string)$assigned_user);
        $status = trim((string)$status);
        if ($assigned_user === '') return 'uq-state-unassigned';
        if ($status === 'Completed') return 'uq-state-completed';
        if ($status === 'In Progress') return 'uq-state-inprogress';
        return 'uq-state-assigned';
    }
}

if (!function_exists('getUqAssignCellInlineStyle')) {
    function getUqAssignCellInlineStyle($assigned_user, $status) {
        $assigned_user = trim((string)$assigned_user);
        $status = trim((string)$status);
        if ($assigned_user === '') {
            $bg = '#0d6efd';
            $fg = '#ffffff';
        } elseif ($status === 'Completed') {
            $bg = '#198754';
            $fg = '#ffffff';
        } elseif ($status === 'In Progress') {
            $bg = '#fd7e14';
            $fg = '#000000';
        } else {
            $bg = '#e7f1ff';
            $fg = '#000000';
        }
        return "background-color: {$bg} !important; --bs-table-bg: {$bg} !important; --bs-table-accent-bg: {$bg} !important; --bs-table-striped-bg: {$bg} !important; --bs-table-hover-bg: {$bg} !important; box-shadow: none !important; color: {$fg} !important;";
    }
}
