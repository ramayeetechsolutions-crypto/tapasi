<?php 
// employee_group_concat.php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require 'db.php';
require 'header.php';

// --- PHP Database Query (Modified) ---
// Note: We use '::' to separate employee details (Name::ID) and '|||' to separate records.
$sql = "
    SELECT 
        tl.employee_name AS team_leader,
        GROUP_CONCAT(
            CONCAT(e.employee_name, '::', e.employee_id) 
            SEPARATOR '|||'
        ) AS executives
    FROM employee_master e
    INNER JOIN employee_master tl ON e.reporting_manager = tl.employee_name
    WHERE e.user_role_id = 4
    GROUP BY e.reporting_manager
    ORDER BY tl.employee_name;
";

$result = $mysqli->query($sql);
$data = [];
$total_members = 0;
while($row = $result->fetch_assoc()){
    $data[] = $row;
    if (!empty($row['executives'])) {
        $total_members += count(array_filter(explode('|||', $row['executives'])));
    }
}
$total_leaders = count($data);
$avg_team_size = $total_leaders > 0 ? round($total_members / $total_leaders, 1) : 0;
$json_data = json_encode($data); 
$mysqli->close();
?>

<div class="main-content" style="padding-top: 0 !important; margin-top: 0 !important;">
    <div class="job-master-container container-fluid" style="padding-top: 0 !important; margin-top: 0 !important;">
        
        <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
        <link rel="stylesheet" href="https://cdn.datatables.net/1.13.6/css/jquery.dataTables.min.css">
        <link rel="stylesheet" href="https://cdn.datatables.net/v/bs5/dt-1.13.6/datatables.min.css">
        <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0-beta3/css/all.min.css">
        <!-- Global Tapasi Stylesheet -->
        <link rel="stylesheet" href="../custom_style.css?v=<?= file_exists(__DIR__ . '/../custom_style.css') ? filemtime(__DIR__ . '/../custom_style.css') : 1 ?>">
        
        <style>
            body {
                background-color: #f4f6f9;
            }
            .job-master-container {
                padding: 18px 24px 32px;
                background-color: transparent;
                border-radius: 0;
                box-shadow: none;
            }

            /* KPI Summary Cards (scoped prefix to avoid custom_style.css overrides) */
            .tv-kpi-grid {
                display: grid;
                grid-template-columns: repeat(3, minmax(0, 1fr));
                gap: 16px;
                margin-bottom: 18px;
            }
            .tv-kpi-card {
                background: #ffffff;
                border: 1px solid #e2e8f0;
                border-left: 4px solid var(--accent, #4361ee);
                border-radius: 12px;
                padding: 14px 18px;
                display: flex;
                align-items: center;
                gap: 14px;
                box-shadow: 0 2px 6px rgba(15, 23, 42, 0.04);
                transition: transform 0.18s ease, box-shadow 0.18s ease;
            }
            .tv-kpi-card:hover {
                transform: translateY(-2px);
                box-shadow: 0 8px 18px rgba(15, 23, 42, 0.08);
            }
            .tv-kpi-icon {
                width: 44px;
                height: 44px;
                border-radius: 10px;
                background: var(--icon-bg, #eef2ff);
                color: var(--accent, #4361ee);
                display: flex;
                align-items: center;
                justify-content: center;
                font-size: 1.15rem;
                flex-shrink: 0;
            }
            .tv-kpi-label {
                font-size: 0.73rem;
                font-weight: 700;
                text-transform: uppercase;
                letter-spacing: 0.04em;
                color: #64748b;
                margin-bottom: 2px;
            }
            .tv-kpi-value {
                font-size: 1.4rem;
                font-weight: 700;
                color: #1e293b;
                line-height: 1.15;
            }

            /* Main Table Card */
            .tv-card {
                background: #ffffff;
                border: 1px solid #e2e8f0;
                border-radius: 12px;
                box-shadow: 0 4px 14px rgba(15, 23, 42, 0.05);
                overflow: hidden;
            }
            .tv-card-header {
                background: #5c646c;
                color: #ffffff !important;
                padding: 12px 20px;
                display: flex;
                align-items: center;
                justify-content: space-between;
                flex-wrap: wrap;
                gap: 10px;
            }
            .tv-card-header h5,
            .tv-card-header > h5 > i {
                color: #ffffff !important;
            }
            .tv-card-body {
                padding: 18px 20px;
            }
            
            #teamTable thead th {
                background-color: #495057 !important;
                color: #ffffff !important;
                font-size: 0.76rem;
                font-weight: 600;
                text-transform: uppercase;
                letter-spacing: 0.04em;
                padding: 12px 14px;
                border-bottom: 2px solid #343a40;
            }
            
            #teamTable > tbody > tr.team-leader-row {
                background-color: #ffffff;
                font-weight: 600;
                transition: background-color 0.16s ease;
            }
            #teamTable > tbody > tr.team-leader-row:hover > td,
            .team-leader-row:hover > td {
                background-color: #f1f5f9 !important;
                cursor: pointer;
            }
            #teamTable > tbody > tr.team-leader-row.shown > td {
                background-color: #f8fafc !important;
            }

            /* Leader Avatar & Size Pill */
            .tv-leader-cell {
                display: flex;
                align-items: center;
                gap: 10px;
            }
            .tv-leader-badge {
                width: 34px;
                height: 34px;
                border-radius: 50%;
                background: #fef3c7;
                color: #b45309;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                font-size: 0.85rem;
                flex-shrink: 0;
            }
            .tv-size-pill {
                display: inline-flex;
                align-items: center;
                gap: 6px;
                padding: 4px 12px;
                border-radius: 999px;
                font-size: 0.78rem;
                font-weight: 700;
                background: #dcfce7;
                color: #166534;
                border: 1px solid #bbf7d0;
            }
            .tv-size-pill.empty {
                background: #f1f5f9;
                color: #64748b;
                border-color: #cbd5e1;
            }

            /* Expand/Collapse Button */
            td.dt-control {
                cursor: pointer;
                text-align: center;
                vertical-align: middle;
                width: 48px;
            }
            td.dt-control::before {
                display: none !important;
                content: none !important;
            }
            .tv-expand-btn {
                width: 28px;
                height: 28px;
                border-radius: 50%;
                background: #eef2ff;
                color: #4361ee;
                border: 1px solid #c7d2fe;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                font-size: 0.75rem;
                transition: transform 0.2s ease, background-color 0.2s ease, color 0.2s ease;
            }
            tr.shown .tv-expand-btn {
                transform: rotate(90deg);
                background: #4361ee;
                color: #ffffff;
                border-color: #4361ee;
            }

            /* Child Row Styling - prevent entire expanded row from turning blue/grey on hover */
            #teamTable > tbody > tr:not(.team-leader-row),
            #teamTable > tbody > tr:not(.team-leader-row) > td,
            #teamTable > tbody > tr:not(.team-leader-row):hover,
            #teamTable > tbody > tr:not(.team-leader-row):hover > td,
            #teamTable tbody tr.child,
            #teamTable tbody tr.child:hover,
            #teamTable tbody tr.child > td,
            #teamTable tbody tr.child:hover > td,
            #teamTable tbody tr.shown + tr > td,
            #teamTable tbody tr.shown + tr:hover > td {
                background-color: transparent !important;
                cursor: default !important;
                box-shadow: none !important;
            }

            /* Inner Table Styling for Detail View */
            .inner-table {
                border: 1px solid #e9ecef;
                border-radius: 6px;
                background-color: white;
                margin-bottom: 0;
                border-collapse: separate !important;
                border-spacing: 0 !important;
            }
            .inner-table thead,
            .inner-table thead tr,
            .inner-table thead th,
            .inner-table thead.table-light,
            .inner-table thead.table-light tr,
            .inner-table thead.table-light th,
            .inner-table th {
                background-color: #5e6b77 !important;
                background: #5e6b77 !important;
                color: #ffffff !important;
                font-weight: 700 !important;
                border-bottom: 2px solid #4a545e !important;
                border-right: 1px solid #4a545e !important;
                padding: 10px 14px !important;
                box-shadow: none !important;
                --bs-table-bg: #5e6b77 !important;
                --bs-table-accent-bg: transparent !important;
            }

            .inner-table thead:hover,
            .inner-table thead tr:hover,
            .inner-table thead th:hover,
            .inner-table thead:hover th,
            .inner-table thead tr:hover th,
            .inner-table thead tr:hover td,
            #teamTable tbody tr:hover .inner-table thead,
            #teamTable tbody tr:hover .inner-table thead th,
            #teamTable tbody tr.child:hover .inner-table thead,
            #teamTable tbody tr.child:hover .inner-table thead th,
            #teamTable tbody tr:not(.child):hover .inner-table thead th {
                background-color: #5e6b77 !important;
                background: #5e6b77 !important;
                color: #ffffff !important;
                box-shadow: none !important;
                --bs-table-bg: #5e6b77 !important;
                --bs-table-accent-bg: transparent !important;
                cursor: default !important;
            }
            .inner-table thead th:last-child,
            .inner-table thead.table-light th:last-child,
            .inner-table th:last-child {
                border-right: none !important;
            }
            .inner-table thead tr th:first-child,
            .inner-table thead.table-light tr th:first-child {
                border-top-left-radius: 6px;
            }
            .inner-table thead tr th:last-child,
            .inner-table thead.table-light tr th:last-child {
                border-top-right-radius: 6px;
            }
            .inner-table td,
            .inner-table tbody tr td {
                vertical-align: middle;
                border-bottom: 1px solid #f1f3f5;
                background-color: #ffffff !important;
                background: #ffffff !important;
                color: #212529 !important;
                transition: background-color 0.15s ease !important;
            }
            .inner-table tbody tr {
                transition: background-color 0.15s ease !important;
            }
            .inner-table tbody tr:hover td,
            .inner-table tbody tr:hover > td,
            table.inner-table tbody tr:hover td,
            table.inner-table tbody tr:hover > td,
            #teamTable .inner-table tbody tr:hover td,
            #teamTable .inner-table tbody tr:hover > td {
                background-color: #c4cbd3 !important;
                background: #c4cbd3 !important;
                color: #212529 !important;
                box-shadow: none !important;
                cursor: pointer !important;
            }

            /* Child Row & Responsive Member Grid */
            .executives-list {
                padding: 16px 22px;
                background: #f8fafc;
                border-left: 4px solid #4361ee;
                border-radius: 0 8px 8px 0;
                margin: 4px 8px;
            }
            .tv-members-header {
                display: flex;
                align-items: center;
                justify-content: space-between;
                margin-bottom: 12px;
                font-size: 0.85rem;
                font-weight: 700;
                color: #334155;
            }
            .tv-members-grid {
                display: grid;
                grid-template-columns: repeat(auto-fill, minmax(235px, 1fr));
                gap: 10px;
            }
            .tv-member-card {
                display: flex;
                align-items: center;
                gap: 10px;
                padding: 10px 12px;
                background: #ffffff;
                border: 1px solid #e2e8f0;
                border-radius: 10px;
                box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
                transition: transform 0.15s ease, box-shadow 0.15s ease, border-color 0.15s ease;
            }
            .tv-member-card:hover {
                transform: translateY(-2px);
                box-shadow: 0 6px 14px rgba(15, 23, 42, 0.08);
                border-color: #cbd5e1;
            }
            .tv-member-avatar {
                width: 34px;
                height: 34px;
                border-radius: 50%;
                background: #dcfce7;
                color: #15803d;
                font-size: 0.75rem;
                font-weight: 700;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                flex-shrink: 0;
            }
            .tv-member-meta {
                min-width: 0;
                flex: 1;
            }
            .tv-member-name {
                font-size: 0.85rem;
                font-weight: 600;
                color: #1e293b;
                white-space: nowrap;
                overflow: hidden;
                text-overflow: ellipsis;
            }
            .tv-emp-chip {
                display: inline-block;
                margin-top: 2px;
                font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
                font-size: 0.72rem;
                font-weight: 600;
                background: #f1f5f9;
                color: #475569;
                border: 1px solid #cbd5e1;
                padding: 1px 7px;
                border-radius: 5px;
            }
            .no-executives {
                color: #64748b;
                font-style: italic;
                padding: 10px;
            }
            @media (max-width: 768px) {
                .tv-kpi-grid {
                    grid-template-columns: 1fr;
                }
            }
        </style>
    
        <div class="page-title-container" style="background: linear-gradient(135deg, #6c757d 0%, #525960 100%) !important; color: #ffffff !important; padding: 14px 22px !important; border-radius: 12px !important; margin-bottom: 18px !important; display: flex !important; justify-content: space-between !important; align-items: center !important; box-shadow: 0 4px 12px rgba(0,0,0,0.08);">
            <div>
                <h2 class="mb-0 text-white" style="color: #ffffff !important; font-size: 1.25rem !important; font-weight: 600 !important; margin: 0 !important;"><i class="fas fa-sitemap me-2" style="color: #ffffff !important;"></i>Team Leader and Executives Hierarchy</h2>
                <small style="color: rgba(255,255,255,0.85) !important;">Click any team row to expand and view assigned team members</small>
            </div>
        </div>

        <!-- KPI Summary Strip -->
        <div class="tv-kpi-grid">
            <div class="tv-kpi-card" style="--accent: #f59e0b; --icon-bg: #fef3c7;">
                <div class="tv-kpi-icon"><i class="fas fa-crown"></i></div>
                <div>
                    <div class="tv-kpi-label">Team Leaders</div>
                    <div class="tv-kpi-value"><?= number_format($total_leaders) ?></div>
                </div>
            </div>
            <div class="tv-kpi-card" style="--accent: #10b981; --icon-bg: #dcfce7;">
                <div class="tv-kpi-icon"><i class="fas fa-users"></i></div>
                <div>
                    <div class="tv-kpi-label">Total Executives</div>
                    <div class="tv-kpi-value"><?= number_format($total_members) ?></div>
                </div>
            </div>
            <div class="tv-kpi-card" style="--accent: #4361ee; --icon-bg: #eef2ff;">
                <div class="tv-kpi-icon"><i class="fas fa-layer-group"></i></div>
                <div>
                    <div class="tv-kpi-label">Avg. Team Size</div>
                    <div class="tv-kpi-value"><?= $avg_team_size ?></div>
                </div>
            </div>
        </div>

        <div class="tv-card">
            <div class="tv-card-header">
                <h5 class="mb-0 fw-semibold d-flex align-items-center gap-2 text-white" style="font-size: 1rem; color: #ffffff !important;">
                    <i class="fas fa-network-wired" style="color: #ffffff !important;"></i> Team Hierarchy Directory
                </h5>
                <div class="d-flex gap-2">
                    <button type="button" id="expandAllTeamsBtn" class="btn btn-light btn-sm fw-semibold px-3">
                        <i class="fas fa-expand-alt me-1"></i> Expand All
                    </button>
                    <button type="button" id="collapseAllTeamsBtn" class="btn btn-outline-light btn-sm fw-semibold px-3">
                        <i class="fas fa-compress-alt me-1"></i> Collapse All
                    </button>
                </div>
            </div>
            <div class="tv-card-body">
                <table id="teamTable" class="table table-hover w-100">
                    <thead>
                        <tr>
                            <th class="text-center" style="width: 5%;"></th> 
                            <th style="width: 35%;" title="Click to sort by Team Leader">Team Leader</th>
                            <th style="width: 25%;" title="Click to sort by Team Size">Team Size</th>
                            <th style="width: 35%;" title="Team Details (Non-sortable)">Team Details</th>
                        </tr>
                    </thead>
                    <tbody>
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</div>

<script src="https://code.jquery.com/jquery-3.7.0.min.js"></script>
<script src="https://cdn.datatables.net/v/bs5/dt-1.13.6/datatables.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

<script>
    var teamData = <?= $json_data ?>;

    function escapeHtml(str) {
        return String(str || '').replace(/[&<>"']/g, function(ch) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch];
        });
    }

    function getInitials(name) {
        var parts = String(name || '').trim().split(/\s+/).filter(Boolean);
        if (!parts.length) return '?';
        var first = parts[0].charAt(0);
        var second = parts.length > 1 ? parts[1].charAt(0) : '';
        return (first + second).toUpperCase();
    }

    /**
     * Renders the detailed grid of executives for a team.
     * Parses data formatted as "Name::ID|||Name::ID..."
     */
    function formatTeamDetails(d) {
        var executivesArray = d.executives ? d.executives.split('|||').filter(Boolean) : [];
        var teamSize = executivesArray.length;
        
        var listHtml = '<div class="executives-list">';
        
        if (teamSize > 0) {
            listHtml += '<div class="tv-members-header">' +
                '<span><i class="fas fa-users text-primary me-2"></i>Team Members (' + teamSize + ')</span>' +
            '</div>';
            listHtml += '<div class="tv-members-grid">';
            
            executivesArray.forEach(function(executive) {
                var execParts = executive.split('::'); 
                var execName = execParts[0] || 'Unknown Executive';
                var execDetail = execParts[1] || 'N/A'; 
                
                listHtml += '<div class="tv-member-card">' +
                    '<div class="tv-member-avatar">' + escapeHtml(getInitials(execName)) + '</div>' +
                    '<div class="tv-member-meta">' +
                        '<div class="tv-member-name" title="' + escapeHtml(execName) + '">' + escapeHtml(execName) + '</div>' +
                        '<span class="tv-emp-chip">Emp ID: ' + escapeHtml(execDetail) + '</span>' +
                    '</div>' +
                '</div>';
            });

            listHtml += '</div>';
        } else {
            listHtml += '<div class="no-executives">' +
                '<i class="fas fa-users me-2"></i>No executives reported to this team leader' +
            '</div>';
        }
        
        listHtml += '</div>';

        return listHtml;
    }

    $(document).ready(function(){
        var table = $('#teamTable').DataTable({
            data: teamData,
            createdRow: function(row) {
                $(row).addClass('team-leader-row');
            },
            columns: [
                {
                    className: 'dt-control text-center',
                    orderable: false,
                    data: null,
                    defaultContent: '<span class="tv-expand-btn" title="Expand / Collapse"><i class="fas fa-chevron-right"></i></span>',
                    width: '5%'
                },
                { 
                    data: 'team_leader',
                    width: '35%',
                    render: function(data, type) {
                        if (type === 'sort' || type === 'type') {
                            return data ? data.toLowerCase() : '';
                        }
                        return '<div class="tv-leader-cell"><span class="tv-leader-badge"><i class="fas fa-crown"></i></span><span class="fw-semibold text-dark">' + escapeHtml(data) + '</span></div>';
                    }
                },
                { 
                    data: 'executives',
                    width: '25%',
                    type: 'num',
                    render: function(data, type, row) {
                        var executivesArray = data ? data.split('|||').filter(Boolean) : [];
                        var teamSize = row.team_size !== undefined ? parseInt(row.team_size, 10) : executivesArray.length;
                        if (type === 'sort' || type === 'type') {
                            return teamSize;
                        }
                        var pillClass = teamSize > 0 ? 'tv-size-pill' : 'tv-size-pill empty';
                        return '<span class="' + pillClass + '"><i class="fas fa-user-friends"></i> ' + teamSize + ' member(s)</span>';
                    }
                },
                { 
                    data: 'executives',
                    width: '35%',
                    orderable: false,
                    render: function(data) {
                        var executivesArray = data ? data.split('|||').filter(Boolean) : [];
                        if (executivesArray.length > 0) {
                            return '<small class="text-muted"><i class="fas fa-mouse-pointer me-1"></i>Click row to view ' + executivesArray.length + ' member(s)</small>';
                        } else {
                            return '<small class="text-muted">No team members assigned</small>';
                        }
                    }
                }
            ],
            renderer: 'bootstrap',
            order: [[1, 'asc']],
            responsive: true,
            language: {
                emptyTable: "No team data available",
                zeroRecords: "No matching teams found"
            }
        });

        // Click anywhere on a team leader row to expand/collapse
        $('#teamTable tbody').on('click', 'tr.team-leader-row', function () {
            var tr = $(this);
            var row = table.row(tr);

            if (row.child.isShown()) {
                row.child.hide();
                tr.removeClass('shown');
            } else {
                row.child(formatTeamDetails(row.data()), 'child').show();
                tr.addClass('shown');
            }
        });

        $('#expandAllTeamsBtn').on('click', function() {
            table.rows({ page: 'current' }).every(function() {
                if (!this.child.isShown()) {
                    this.child(formatTeamDetails(this.data()), 'child').show();
                    $(this.node()).addClass('shown');
                }
            });
        });

        $('#collapseAllTeamsBtn').on('click', function() {
            table.rows({ page: 'current' }).every(function() {
                if (this.child.isShown()) {
                    this.child.hide();
                    $(this.node()).removeClass('shown');
                }
            });
        });

    });
</script>

<?php 
// require 'footer.php';
?>