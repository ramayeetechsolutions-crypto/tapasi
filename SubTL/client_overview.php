<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'db.php';
require 'header.php';

$clientTabs = [
    'data'     => ['label' => 'Client Data',        'icon' => 'fa-users',              'file' => 'client_data.php?embed=1'],
    'info'     => ['label' => 'Client Information', 'icon' => 'fa-book-open',          'file' => 'client_information.php?embed=1'],
    'status'   => ['label' => 'Client Status',      'icon' => 'fa-tasks',              'file' => 'client_status.php?embed=1'],
    'priority' => ['label' => 'Client Priority',    'icon' => 'fa-exclamation-circle', 'file' => 'client_priority.php?embed=1'],
];

$activeTab = strtolower(trim((string)($_GET['tab'] ?? 'data')));
if (!isset($clientTabs[$activeTab])) {
    $activeTab = 'data';
}
$activeFile = $clientTabs[$activeTab]['file'];
?>
<style>
.client-hub-wrap {
    padding: 12px 16px 0 16px;
}
.client-hub-tabs {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    padding: 6px 10px;
    display: flex;
    align-items: center;
    gap: 6px;
    flex-wrap: wrap;
    box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
}
.client-hub-tab {
    border: 1px solid transparent;
    background: transparent;
    color: #475569;
    font-size: 0.85rem;
    font-weight: 600;
    padding: 7px 14px;
    border-radius: 8px;
    cursor: pointer;
    transition: all 0.15s ease;
    display: inline-flex;
    align-items: center;
    gap: 6px;
}
.client-hub-tab:hover {
    background: #f1f5f9;
    color: #0f172a;
}
.client-hub-tab.active {
    background: #2563eb;
    color: #ffffff;
    box-shadow: 0 2px 6px rgba(37, 99, 235, 0.28);
}
#clientOverviewFrame {
    width: 100%;
    min-height: 82vh;
    border: none;
    display: block;
    background: transparent;
}
</style>

<div class="container-fluid client-hub-wrap">
    <div class="client-hub-tabs" role="tablist">
        <?php foreach ($clientTabs as $key => $tab): ?>
            <button type="button"
                    class="client-hub-tab <?= $activeTab === $key ? 'active' : '' ?>"
                    data-tab="<?= htmlspecialchars($key, ENT_QUOTES) ?>"
                    data-src="<?= htmlspecialchars($tab['file'], ENT_QUOTES) ?>"
                    onclick="switchClientOverviewTab(this)">
                <i class="fas <?= htmlspecialchars($tab['icon'], ENT_QUOTES) ?>"></i>
                <?= htmlspecialchars($tab['label'], ENT_QUOTES) ?>
            </button>
        <?php endforeach; ?>
    </div>
</div>

<iframe id="clientOverviewFrame" src="<?= htmlspecialchars($activeFile, ENT_QUOTES) ?>"></iframe>

<script>
function adjustClientOverviewFrameHeight() {
    const frame = document.getElementById('clientOverviewFrame');
    if (!frame || !frame.contentWindow || !frame.contentDocument) return;
    try {
        const doc = frame.contentDocument;
        if (!doc.getElementById('clientOverviewHideHeader')) {
            const st = doc.createElement('style');
            st.id = 'clientOverviewHideHeader';
            st.textContent = 'header, .main-header { display: none !important; } body { padding-top: 0 !important; margin-top: 0 !important; }';
            (doc.head || doc.documentElement).appendChild(st);
        }
        const h = Math.max(
            doc.body ? doc.body.scrollHeight : 0,
            doc.documentElement ? doc.documentElement.scrollHeight : 0,
            650
        );
        frame.style.height = (h + 24) + 'px';
    } catch (e) {}
}

function switchClientOverviewTab(btn) {
    const tab = btn.getAttribute('data-tab');
    const src = btn.getAttribute('data-src');
    document.querySelectorAll('.client-hub-tab').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
    const frame = document.getElementById('clientOverviewFrame');
    if (frame) {
        frame.src = src;
    }
    if (window.history && window.history.replaceState) {
        const url = new URL(window.location.href);
        url.searchParams.set('tab', tab);
        window.history.replaceState({}, '', url.toString());
    }
}

document.addEventListener('DOMContentLoaded', function() {
    const frame = document.getElementById('clientOverviewFrame');
    if (frame) {
        frame.addEventListener('load', function() {
            adjustClientOverviewFrameHeight();
            setTimeout(adjustClientOverviewFrameHeight, 300);
            setTimeout(adjustClientOverviewFrameHeight, 900);
            try {
                const doc = frame.contentDocument;
                if (doc && typeof ResizeObserver !== 'undefined') {
                    const ro = new ResizeObserver(adjustClientOverviewFrameHeight);
                    if (doc.body) ro.observe(doc.body);
                }
            } catch (e) {}
        });
    }
});
</script>
<?php if (file_exists(__DIR__ . '/footer.php')) require 'footer.php'; ?>
