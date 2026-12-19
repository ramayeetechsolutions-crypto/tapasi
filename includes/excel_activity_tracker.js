(function () {
    if (window.__tapasiExcelTrackerLoaded) return;
    window.__tapasiExcelTrackerLoaded = true;

    function sendExcelLog(actionType, fileName) {
        try {
            var pageName = (window.location.pathname.split('/').pop() || 'index.php');
            var payload = JSON.stringify({
                action_type: actionType,
                page_name: pageName,
                file_name: fileName || ''
            });
            if (navigator.sendBeacon) {
                var blob = new Blob([payload], { type: 'application/json' });
                navigator.sendBeacon('../includes/log_excel_beacon.php', blob);
            } else {
                fetch('../includes/log_excel_beacon.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: payload,
                    keepalive: true
                }).catch(function () {});
            }
        } catch (e) {}
    }

    document.addEventListener('click', function (e) {
        var el = e.target && e.target.closest ? e.target.closest('a, button') : null;
        if (!el) return;

        var href = (el.getAttribute('href') || '').toLowerCase();
        var onclick = (el.getAttribute('onclick') || '').toLowerCase();
        var text = (el.textContent || '').toLowerCase().replace(/\s+/g, ' ').trim();

        // Skip sample downloads & pages already logged server-side by master_excel_helper
        if (href.indexOf('sample_excel') !== -1 || href.indexOf('export_excel=1') !== -1) {
            return;
        }

        var isExport = (
            href.indexOf('export') !== -1 ||
            href.indexOf('download=excel') !== -1 ||
            href.indexOf('download_excel') !== -1 ||
            href.indexOf('download_client_excel') !== -1 ||
            onclick.indexOf('export') !== -1 ||
            onclick.indexOf('excel') !== -1 ||
            ((text.indexOf('export') !== -1 || text.indexOf('download') !== -1) && (text.indexOf('excel') !== -1 || text.indexOf('csv') !== -1))
        );

        if (isExport) {
            sendExcelLog('Export', '');
        }
    }, true);

    document.addEventListener('submit', function (e) {
        var form = e.target;
        if (!form || form.tagName !== 'FORM') return;

        // Skip forms already logged server-side by master_excel_helper
        var act = form.querySelector('input[name="action"][value="import_excel"]');
        if (act) return;

        var fileInput = form.querySelector('input[type="file"]');
        if (!fileInput) return;

        var acc = (fileInput.getAttribute('accept') || '').toLowerCase();
        var fname = (fileInput.files && fileInput.files[0]) ? fileInput.files[0].name : '';
        var isExcelFile = acc.indexOf('xls') !== -1 || acc.indexOf('csv') !== -1 || /\.(xlsx|xls|csv)$/i.test(fname);

        if (isExcelFile) {
            sendExcelLog('Import', fname);
        }
    }, true);
})();
