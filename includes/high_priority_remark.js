(function() {
    function syncHighPriorityRemarks() {
        document.querySelectorAll('select').forEach(function(sel) {
            var hasHp = false;
            for (var i = 0; i < sel.options.length; i++) {
                if (sel.options[i].value === 'High priority') {
                    hasHp = true;
                    break;
                }
            }
            if (!hasHp) return;

            for (var j = 0; j < sel.options.length; j++) {
                var opt = sel.options[j];
                if (opt.value === 'High priority') {
                    opt.style.backgroundColor = '#dc3545';
                    opt.style.color = '#ffffff';
                    opt.style.fontWeight = '700';
                } else {
                    opt.style.backgroundColor = '#ffffff';
                    opt.style.color = '#212529';
                    opt.style.fontWeight = '400';
                }
            }

            if (sel.value === 'High priority') {
                sel.style.setProperty('background-color', '#dc3545', 'important');
                sel.style.setProperty('color', '#ffffff', 'important');
                sel.style.setProperty('border-color', '#b02a37', 'important');
                sel.style.setProperty('font-weight', '700', 'important');
            } else {
                sel.style.removeProperty('background-color');
                sel.style.removeProperty('color');
                sel.style.removeProperty('border-color');
                sel.style.removeProperty('font-weight');
            }
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', syncHighPriorityRemarks);
    } else {
        syncHighPriorityRemarks();
    }

    document.addEventListener('change', function(e) {
        if (e.target && e.target.tagName === 'SELECT') {
            syncHighPriorityRemarks();
        }
    });

    document.addEventListener('DOMContentLoaded', function() {
        if (!document.body || typeof MutationObserver === 'undefined') return;
        var timer = null;
        var obs = new MutationObserver(function() {
            clearTimeout(timer);
            timer = setTimeout(syncHighPriorityRemarks, 50);
        });
        obs.observe(document.body, { childList: true, subtree: true });
    });
})();
