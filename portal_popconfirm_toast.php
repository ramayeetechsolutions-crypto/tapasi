<?php
$saRawNoticeMsg = trim((string)($_GET['msg'] ?? $_GET['message'] ?? $_SESSION['message'] ?? $_SESSION['flash_msg'] ?? ''));
if ($saRawNoticeMsg !== '' && preg_match('/\b(added|created|inserted|saved|imported|generated|submitted|sent|uploaded|deleted|removed)\b/i', $saRawNoticeMsg)):
?>
<style id="saPreHideAlertStyle">
    .alert.alert-dismissible,
    .alert[role="alert"],
    .alert.alert-success,
    .alert.alert-warning,
    .alert.alert-danger {
        display: none !important;
    }
</style>
<?php endif; ?>

<!-- Portal Global Delete Popconfirm Modal & Add/Delete Toast Styles -->
<style>
    .sa-popconfirm-backdrop {
        position: fixed;
        inset: 0;
        background: rgba(15, 23, 42, 0.52);
        backdrop-filter: blur(2px);
        display: none;
        align-items: center;
        justify-content: center;
        padding: 16px;
        z-index: 1085;
        opacity: 0;
        transition: opacity 0.18s ease;
    }
    .sa-popconfirm-backdrop.show {
        display: flex;
        opacity: 1;
    }
    .sa-popconfirm-dialog {
        width: 100%;
        max-width: 410px;
        background: #ffffff;
        border-radius: 14px;
        box-shadow: 0 20px 45px rgba(15, 23, 42, 0.24);
        border: 1px solid #e2e8f0;
        overflow: hidden;
        transform: scale(0.95);
        transition: transform 0.18s ease;
    }
    .sa-popconfirm-backdrop.show .sa-popconfirm-dialog {
        transform: scale(1);
    }
    .sa-popconfirm-body {
        padding: 24px 24px 16px;
        text-align: center;
    }
    .sa-popconfirm-icon {
        width: 54px;
        height: 54px;
        margin: 0 auto 14px;
        border-radius: 50%;
        background: #fef2f2;
        border: 1px solid #fecaca;
        color: #dc2626;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 22px;
    }
    .sa-popconfirm-title {
        font-size: 1.05rem;
        font-weight: 700;
        color: #0f172a;
        margin: 0 0 8px;
    }
    .sa-popconfirm-message {
        font-size: 0.88rem;
        color: #475569;
        margin: 0;
        line-height: 1.5;
        word-break: break-word;
    }
    .sa-popconfirm-footer {
        padding: 14px 24px 20px;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 10px;
    }
    #saDeleteCancelBtn {
        background-color: #f8fafc !important;
        border: 1px solid #cbd5e1 !important;
        color: #334155 !important;
        font-size: 0.86rem !important;
        font-weight: 600 !important;
        padding: 7px 18px !important;
        border-radius: 8px !important;
        cursor: pointer !important;
    }
    #saDeleteCancelBtn:hover {
        background-color: #e2e8f0 !important;
        color: #0f172a !important;
    }
    #saDeleteConfirmBtn {
        background-color: #dc2626 !important;
        border: 1px solid #dc2626 !important;
        color: #ffffff !important;
        font-size: 0.86rem !important;
        font-weight: 600 !important;
        padding: 7px 18px !important;
        border-radius: 8px !important;
        cursor: pointer !important;
        box-shadow: 0 2px 8px rgba(220, 38, 38, 0.28) !important;
    }
    #saDeleteConfirmBtn:hover {
        background-color: #b91c1c !important;
        border-color: #b91c1c !important;
        color: #ffffff !important;
    }
    #saDeleteConfirmBtn i {
        color: #ffffff !important;
        margin-right: 6px !important;
    }

    .sa-toast-container {
        position: fixed;
        top: 84px;
        right: 20px;
        z-index: 1090;
        display: flex;
        flex-direction: column;
        gap: 10px;
        max-width: 360px;
        pointer-events: none;
    }
    .sa-toast {
        pointer-events: auto;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-left: 4px solid #10b981;
        border-radius: 10px;
        padding: 12px 14px;
        box-shadow: 0 10px 28px rgba(15, 23, 42, 0.16);
        display: flex;
        align-items: flex-start;
        gap: 10px;
        font-size: 0.85rem;
        color: #1e293b;
        opacity: 0;
        transform: translateX(24px);
        transition: opacity 0.22s ease, transform 0.22s ease;
    }
    .sa-toast.show {
        opacity: 1;
        transform: translateX(0);
    }
    .sa-toast--add { border-left-color: #10b981; }
    .sa-toast--delete { border-left-color: #ef4444; }
    .sa-toast--error { border-left-color: #dc2626; }
    .sa-toast-icon {
        width: 28px;
        height: 28px;
        border-radius: 50%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 13px;
        flex-shrink: 0;
    }
    .sa-toast--add .sa-toast-icon { background: #ecfdf5; color: #059669; }
    .sa-toast--delete .sa-toast-icon { background: #fef2f2; color: #dc2626; }
    .sa-toast--error .sa-toast-icon { background: #fef2f2; color: #dc2626; }
    .sa-toast-content {
        flex: 1 1 auto;
        min-width: 0;
    }
    .sa-toast-title {
        font-weight: 700;
        font-size: 0.82rem;
        margin-bottom: 2px;
        color: #0f172a;
    }
    .sa-toast-msg {
        font-size: 0.8rem;
        color: #475569;
        line-height: 1.35;
        word-break: break-word;
    }
    .sa-toast-close {
        background: transparent;
        border: none;
        color: #94a3b8;
        font-size: 16px;
        line-height: 1;
        padding: 0 2px;
        cursor: pointer;
        flex-shrink: 0;
    }
    .sa-toast-close:hover {
        color: #334155;
    }
</style>

<!-- Delete Popconfirm Modal -->
<div id="saDeletePopconfirmModal" class="sa-popconfirm-backdrop" role="dialog" aria-modal="true" aria-labelledby="saDeletePopconfirmTitle" aria-hidden="true">
    <div class="sa-popconfirm-dialog">
        <div class="sa-popconfirm-body">
            <div class="sa-popconfirm-icon">
                <i class="fas fa-trash-alt"></i>
            </div>
            <h5 id="saDeletePopconfirmTitle" class="sa-popconfirm-title">Confirm Delete</h5>
            <p id="saDeletePopconfirmMessage" class="sa-popconfirm-message">Are you sure you want to delete this record? This action cannot be undone.</p>
        </div>
        <div class="sa-popconfirm-footer">
            <button type="button" id="saDeleteCancelBtn" class="btn">Cancel</button>
            <button type="button" id="saDeleteConfirmBtn" class="btn"><i class="fas fa-trash-alt"></i>Yes, Delete</button>
        </div>
    </div>
</div>

<!-- Add/Delete Toast Container -->
<div id="saToastContainer" class="sa-toast-container" aria-live="polite" aria-atomic="true"></div>

<script>
(function () {
    var pendingConfirmCallback = null;
    var lastFocusedElement = null;

    function extractConfirmMessage(code, fallback) {
        if (!code) return fallback;
        var m = code.match(/confirm\s*\(\s*(['"])([\s\S]*?)\1\s*\)/i);
        if (m && m[2]) {
            return m[2].replace(/\\(['"\\])/g, '$1').trim() || fallback;
        }
        return fallback;
    }

    function hasTrashIcon(el) {
        return !!(el && el.querySelector && el.querySelector('.fa-trash, .fa-trash-alt, .fa-trash-can, .bi-trash, .bi-trash-fill, .bi-trash3'));
    }

    function isDeleteElement(el) {
        if (!el) return false;
        var onclickAttr = el.getAttribute ? (el.getAttribute('onclick') || '') : '';
        var titleAttr = el.getAttribute ? (el.getAttribute('title') || '') : '';
        var nameAttr = el.getAttribute ? (el.getAttribute('name') || '') : '';
        var hrefAttr = el.getAttribute ? (el.getAttribute('href') || '') : '';
        if (el.dataset && el.dataset.saDeleteMsg) return true;
        if (el.classList && (el.classList.contains('btn-delete') || el.classList.contains('delete-btn') || el.classList.contains('btn-delete-square'))) return true;
        if (/delete/i.test(nameAttr) || /delete/i.test(titleAttr) || /delete/i.test(hrefAttr)) return true;
        if (/confirm\s*\(/i.test(onclickAttr) && /delete|remove/i.test(onclickAttr)) return true;
        return hasTrashIcon(el);
    }

    function isDeleteForm(form, submitter) {
        if (!form) return false;
        // Skip forms already inside an existing page-level delete confirmation modal
        if (form.closest && form.closest('#deleteModal, .modal[id*="delete" i]')) return false;
        if (form.dataset && form.dataset.saDeleteMsg) return true;
        var onsubmitAttr = form.getAttribute ? (form.getAttribute('onsubmit') || '') : '';
        if (/confirm\s*\(/i.test(onsubmitAttr) && /delete|remove/i.test(onsubmitAttr)) return true;
        if (form.querySelector('input[name="action"][value*="delete" i], button[name*="delete" i]')) return true;
        if (submitter && isDeleteElement(submitter)) return true;
        return !!(form.querySelector('.btn-delete, .delete-btn, .btn-delete-square, button[title*="Delete" i]') || hasTrashIcon(form));
    }

    function closeModal() {
        var modal = document.getElementById('saDeletePopconfirmModal');
        if (!modal) return;
        modal.classList.remove('show');
        modal.setAttribute('aria-hidden', 'true');
        pendingConfirmCallback = null;
        if (lastFocusedElement && typeof lastFocusedElement.focus === 'function') {
            lastFocusedElement.focus();
            lastFocusedElement = null;
        }
    }

    window.saConfirmDelete = function (message, onConfirm) {
        var modal = document.getElementById('saDeletePopconfirmModal');
        var msgEl = document.getElementById('saDeletePopconfirmMessage');
        var confirmBtn = document.getElementById('saDeleteConfirmBtn');
        if (!modal || !msgEl || !confirmBtn) {
            if (window.confirm(message || 'Are you sure you want to delete this record?')) {
                onConfirm();
            }
            return;
        }
        lastFocusedElement = document.activeElement;
        msgEl.textContent = message || 'Are you sure you want to delete this record? This action cannot be undone.';
        pendingConfirmCallback = onConfirm;
        modal.classList.add('show');
        modal.setAttribute('aria-hidden', 'false');
        setTimeout(function () { confirmBtn.focus(); }, 20);
    };

    window.saShowToast = function (message, variant) {
        var container = document.getElementById('saToastContainer');
        if (!container || !message) return;

        var kind = variant || 'add';
        var title = kind === 'delete' ? 'Deleted' : (kind === 'error' ? 'Action Failed' : 'Success');
        var iconClass = kind === 'delete' ? 'fas fa-trash-alt' : (kind === 'error' ? 'fas fa-exclamation-circle' : 'fas fa-check');

        var toast = document.createElement('div');
        toast.className = 'sa-toast sa-toast--' + kind;

        var iconWrap = document.createElement('span');
        iconWrap.className = 'sa-toast-icon';
        var icon = document.createElement('i');
        icon.className = iconClass;
        iconWrap.appendChild(icon);

        var content = document.createElement('div');
        content.className = 'sa-toast-content';
        var titleEl = document.createElement('div');
        titleEl.className = 'sa-toast-title';
        titleEl.textContent = title;
        var msgEl = document.createElement('div');
        msgEl.className = 'sa-toast-msg';
        msgEl.textContent = message;
        content.appendChild(titleEl);
        content.appendChild(msgEl);

        var closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'sa-toast-close';
        closeBtn.setAttribute('aria-label', 'Close');
        closeBtn.innerHTML = '&times;';

        toast.appendChild(iconWrap);
        toast.appendChild(content);
        toast.appendChild(closeBtn);
        container.appendChild(toast);

        requestAnimationFrame(function () { toast.classList.add('show'); });

        var dismiss = function () {
            toast.classList.remove('show');
            setTimeout(function () {
                if (toast.parentNode) toast.parentNode.removeChild(toast);
            }, 220);
        };
        closeBtn.addEventListener('click', dismiss);
        setTimeout(dismiss, 4200);
    };

    document.addEventListener('DOMContentLoaded', function () {
        var modal = document.getElementById('saDeletePopconfirmModal');
        var cancelBtn = document.getElementById('saDeleteCancelBtn');
        var confirmBtn = document.getElementById('saDeleteConfirmBtn');
        var defaultMsg = 'Are you sure you want to delete this record? This action cannot be undone.';

        if (cancelBtn) cancelBtn.addEventListener('click', closeModal);
        if (modal) {
            modal.addEventListener('click', function (e) {
                if (e.target === modal) closeModal();
            });
        }
        if (confirmBtn) {
            confirmBtn.addEventListener('click', function () {
                var cb = pendingConfirmCallback;
                closeModal();
                if (typeof cb === 'function') cb();
            });
        }
        document.addEventListener('keydown', function (e) {
            if (e.key === 'Escape' && modal && modal.classList.contains('show')) {
                closeModal();
            }
        });

        // Strip native inline confirm() from delete forms and buttons/links so modal handles them
        document.querySelectorAll('form[onsubmit]').forEach(function (form) {
            var onsubmit = form.getAttribute('onsubmit') || '';
            if (/confirm\s*\(/i.test(onsubmit) && isDeleteForm(form)) {
                form.dataset.saDeleteMsg = extractConfirmMessage(onsubmit, defaultMsg);
                form.removeAttribute('onsubmit');
                form.onsubmit = null;
            }
        });

        document.querySelectorAll('button[onclick], a[onclick], input[type="submit"][onclick]').forEach(function (el) {
            var onclick = el.getAttribute('onclick') || '';
            if (/confirm\s*\(/i.test(onclick) && isDeleteElement(el)) {
                el.dataset.saDeleteMsg = extractConfirmMessage(onclick, defaultMsg);
                el.removeAttribute('onclick');
                el.onclick = null;
            }
        });

        // Capture click on delete links and track pending submitter on delete forms
        document.addEventListener('click', function (e) {
            var trigger = e.target.closest('button, a, input[type="submit"]');
            if (!trigger) return;
            if (trigger.closest('#saDeletePopconfirmModal')) return;

            if (trigger.tagName === 'A') {
                var href = trigger.getAttribute('href') || '';
                if (href && href !== '#' && !href.startsWith('javascript:') && isDeleteElement(trigger)) {
                    e.preventDefault();
                    e.stopPropagation();
                    var linkMsg = trigger.dataset.saDeleteMsg || defaultMsg;
                    window.saConfirmDelete(linkMsg, function () {
                        window.location.href = trigger.href;
                    });
                }
                return;
            }

            var form = trigger.form || trigger.closest('form');
            if (form && isDeleteForm(form, trigger)) {
                form._saPendingSubmitter = trigger;
                if (!form.dataset.saDeleteMsg && trigger.dataset.saDeleteMsg) {
                    form.dataset.saDeleteMsg = trigger.dataset.saDeleteMsg;
                }
            }
        }, true);

        // Intercept delete form submissions and show Popconfirm modal
        document.addEventListener('submit', function (e) {
            var form = e.target;
            if (!form || form.tagName !== 'FORM') return;
            if (form.dataset.saDeleteConfirmed === '1') {
                delete form.dataset.saDeleteConfirmed;
                return;
            }
            var submitter = e.submitter || form._saPendingSubmitter || null;
            if (!isDeleteForm(form, submitter)) return;

            e.preventDefault();
            e.stopPropagation();

            var msg = form.dataset.saDeleteMsg || (submitter && submitter.dataset && submitter.dataset.saDeleteMsg) || defaultMsg;
            window.saConfirmDelete(msg, function () {
                form.dataset.saDeleteConfirmed = '1';
                if (submitter && typeof form.requestSubmit === 'function') {
                    form.requestSubmit(submitter);
                } else if (submitter && submitter.name) {
                    var hid = document.createElement('input');
                    hid.type = 'hidden';
                    hid.name = submitter.name;
                    hid.value = submitter.value || '1';
                    form.appendChild(hid);
                    form.submit();
                } else {
                    form.submit();
                }
            });
        }, true);

        // Show toast when data is added or deleted and remove inline banner
        var params = new URLSearchParams(window.location.search);
        var urlMsg = (params.get('msg') || params.get('message') || '').trim();
        var urlType = (params.get('type') || '').trim().toLowerCase();
        var candidateMsg = '';
        var candidateAlertType = urlType;
        var matchedAlertEl = null;

        var alerts = document.querySelectorAll('.alert');
        for (var i = 0; i < alerts.length; i++) {
            var a = alerts[i];
            var rawText = (a.textContent || '').replace(/\s+/g, ' ').trim();
            if (!rawText) continue;
            var isFeedbackAlert = a.classList.contains('alert-success') ||
                a.classList.contains('alert-warning') ||
                a.classList.contains('alert-danger') ||
                a.classList.contains('alert-dismissible') ||
                !!urlMsg;
            if (!isFeedbackAlert) continue;

            if (/\b(added|created|inserted|saved|imported|generated|submitted|sent|uploaded|deleted|removed)\b/i.test(rawText)) {
                candidateMsg = rawText;
                matchedAlertEl = a;
                if (a.classList.contains('alert-danger')) candidateAlertType = 'danger';
                else if (a.classList.contains('alert-warning')) candidateAlertType = 'warning';
                else if (a.classList.contains('alert-success')) candidateAlertType = 'success';
                break;
            }
        }

        if (!candidateMsg && urlMsg && /\b(added|created|inserted|saved|imported|generated|submitted|sent|uploaded|deleted|removed)\b/i.test(urlMsg)) {
            candidateMsg = urlMsg.replace(/<[^>]*>/g, ' ').replace(/\s+/g, ' ').trim();
        }

        if (matchedAlertEl && matchedAlertEl.parentNode) {
            matchedAlertEl.parentNode.removeChild(matchedAlertEl);
        }
        var preHideStyle = document.getElementById('saPreHideAlertStyle');
        if (preHideStyle && preHideStyle.parentNode) {
            preHideStyle.parentNode.removeChild(preHideStyle);
        }

        if (candidateMsg) {
            var isError = candidateAlertType === 'danger' ||
                /^(error|failed|unable|cannot|invalid|no .+ added)/i.test(candidateMsg) ||
                /\b(already exists|failed to)\b/i.test(candidateMsg);
            var isDelete = /\b(deleted|removed)\b/i.test(candidateMsg);
            var variant = isError ? 'error' : (isDelete ? 'delete' : 'add');
            window.saShowToast(candidateMsg, variant);

            if (urlMsg && window.history && typeof window.history.replaceState === 'function') {
                params.delete('msg');
                params.delete('message');
                params.delete('type');
                var cleanQs = params.toString();
                var cleanUrl = window.location.pathname + (cleanQs ? '?' + cleanQs : '') + window.location.hash;
                window.history.replaceState(null, '', cleanUrl);
            }
        }
    });
})();
</script>
