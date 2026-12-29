<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once 'db.php';
require 'header.php';

$meetingTabs = [
    'ce' => ['label' => 'CE Meeting', 'icon' => 'fa-file-signature', 'file' => 'ce_meeting.php?embed=1'],
    'le' => ['label' => 'LE Meeting', 'icon' => 'fa-chart-line',     'file' => 'le_meeting.php?embed=1'],
    'ts' => ['label' => 'TS Meeting', 'icon' => 'fa-file-invoice',   'file' => 'ts_meeting.php?embed=1'],
    'qc' => ['label' => 'QC Meeting', 'icon' => 'fa-check-double',   'file' => 'qc_meeting.php?embed=1'],
    'ap' => ['label' => 'AP Meeting', 'icon' => 'fa-layer-group',    'file' => 'ap_meeting.php?embed=1'],
];

$activeDept = strtolower(trim((string)($_GET['dept'] ?? 'ce')));
if (!isset($meetingTabs[$activeDept])) {
    $activeDept = 'ce';
}
$activeFile = $meetingTabs[$activeDept]['file'];
?>
<style>
.meeting-hub-wrap {
    padding: 12px 16px 0 16px;
}
.meeting-hub-tabs {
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
.meeting-hub-tab {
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
.meeting-hub-tab:hover {
    background: #f1f5f9;
    color: #0f172a;
}
.meeting-hub-tab.active {
    background: #2563eb;
    color: #ffffff;
    box-shadow: 0 2px 6px rgba(37, 99, 235, 0.28);
}
#meetingFrame {
    width: 100%;
    min-height: 82vh;
    border: none;
    display: block;
    background: transparent;
}
</style>

<div class="container-fluid meeting-hub-wrap">
    <div class="meeting-hub-tabs" role="tablist">
        <?php foreach ($meetingTabs as $key => $tab): ?>
            <button type="button"
                    class="meeting-hub-tab <?= $activeDept === $key ? 'active' : '' ?>"
                    data-dept="<?= htmlspecialchars($key, ENT_QUOTES) ?>"
                    data-src="<?= htmlspecialchars($tab['file'], ENT_QUOTES) ?>"
                    onclick="switchMeetingDept(this)">
                <i class="fas <?= htmlspecialchars($tab['icon'], ENT_QUOTES) ?>"></i>
                <?= htmlspecialchars($tab['label'], ENT_QUOTES) ?>
            </button>
        <?php endforeach; ?>
    </div>
</div>

<iframe id="meetingFrame" src="<?= htmlspecialchars($activeFile, ENT_QUOTES) ?>"></iframe>

<script>
function adjustMeetingFrameHeight() {
    const frame = document.getElementById('meetingFrame');
    if (!frame || !frame.contentWindow || !frame.contentDocument) return;
    try {
        const doc = frame.contentDocument;
        if (!doc.getElementById('meetingEmbedHideHeader')) {
            const st = doc.createElement('style');
            st.id = 'meetingEmbedHideHeader';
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

function switchMeetingDept(btn) {
    const dept = btn.getAttribute('data-dept');
    const src = btn.getAttribute('data-src');
    document.querySelectorAll('.meeting-hub-tab').forEach(b => b.classList.remove('active'));
    btn.classList.add('active');
    const frame = document.getElementById('meetingFrame');
    if (frame) {
        frame.src = src;
    }
    if (window.history && window.history.replaceState) {
        const url = new URL(window.location.href);
        url.searchParams.set('dept', dept);
        window.history.replaceState({}, '', url.toString());
    }
}

document.addEventListener('DOMContentLoaded', function() {
    const frame = document.getElementById('meetingFrame');
    if (frame) {
        frame.addEventListener('load', function() {
            adjustMeetingFrameHeight();
            setTimeout(adjustMeetingFrameHeight, 300);
            setTimeout(adjustMeetingFrameHeight, 900);
            try {
                const doc = frame.contentDocument;
                if (doc && typeof ResizeObserver !== 'undefined') {
                    const ro = new ResizeObserver(adjustMeetingFrameHeight);
                    if (doc.body) ro.observe(doc.body);
                }
            } catch (e) {}
        });
    }
});
</script>
<?php if (file_exists(__DIR__ . '/footer.php')) require 'footer.php'; ?>
