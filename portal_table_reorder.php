<?php
/**
 * Shared Drag-and-Drop Row Reorder Helper for Master Tables
 * Ensures display_order column exists, handles AJAX reorder persistence,
 * and renders row drag-and-drop + sequential S.No renumbering UI.
 */

if (!function_exists('tapasi_ensure_display_order_column')) {
    function tapasi_ensure_display_order_column(mysqli $mysqli, string $table): void
    {
        $allowedTables = [
            'language_master', 'currency_master', 'user_role_master',
            'team_master', 'designation_master', 'client_master',
            'job_master', 'process_master', 'tds_members', 'expense_master',
            'users', 'employee_master', 'employee_master1',
            'employee_login_logs', 'employee_performance',
            'tbl_systems_v2', 'tbl_complaints'
        ];
        if (!in_array($table, $allowedTables, true)) {
            return;
        }

        $res = @$mysqli->query("SHOW COLUMNS FROM `$table` LIKE 'display_order'");
        if ($res && $res->num_rows === 0) {
            @$mysqli->query("ALTER TABLE `$table` ADD COLUMN `display_order` INT NULL DEFAULT NULL");
        }
        if ($res instanceof mysqli_result) {
            $res->free();
        }
    }
}

if (!function_exists('tapasi_handle_reorder_post')) {
    function tapasi_handle_reorder_post(mysqli $mysqli, string $table, string $pkCol): void
    {
        $allowed = [
            'language_master' => 'language_id',
            'currency_master' => 'currency_id',
            'user_role_master' => 'role_id',
            'team_master' => 'team_id',
            'designation_master' => 'designation_id',
            'client_master' => 'client_id',
            'job_master' => 'job_id',
            'process_master' => 'process_id',
            'tds_members' => 'id',
            'expense_master' => 'expense_id',
            'users' => 'id',
            'employee_master' => 'employee_id',
            'employee_master1' => 'employee_id',
            'employee_login_logs' => 'id',
            'employee_performance' => 'performance_id',
            'tbl_systems_v2' => 'id',
            'tbl_complaints' => 'id',
        ];
        if (!isset($allowed[$table]) || $allowed[$table] !== $pkCol) {
            http_response_code(400);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => 'Invalid table']);
            exit;
        }

        tapasi_ensure_display_order_column($mysqli, $table);

        $rawOrder = $_POST['order'] ?? '';
        if (is_string($rawOrder)) {
            $decoded = json_decode($rawOrder, true);
            $orderIds = is_array($decoded) ? $decoded : explode(',', $rawOrder);
        } elseif (is_array($rawOrder)) {
            $orderIds = $rawOrder;
        } else {
            $orderIds = [];
        }

        $cleanIds = [];
        foreach ($orderIds as $id) {
            $intId = (int)$id;
            if ($intId > 0) {
                $cleanIds[] = $intId;
            }
        }
        $cleanIds = array_values(array_unique($cleanIds));

        if (empty($cleanIds)) {
            http_response_code(400);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => 'No valid IDs provided']);
            exit;
        }

        $mysqli->begin_transaction();
        try {
            $stmt = $mysqli->prepare("UPDATE `$table` SET `display_order` = ? WHERE `$pkCol` = ?");
            if (!$stmt) {
                throw new Exception($mysqli->error);
            }
            $pos = 1;
            foreach ($cleanIds as $id) {
                $stmt->bind_param('ii', $pos, $id);
                $stmt->execute();
                $pos++;
            }
            $stmt->close();
            $mysqli->commit();

            header('Content-Type: application/json');
            echo json_encode(['success' => true]);
        } catch (Throwable $e) {
            $mysqli->rollback();
            http_response_code(500);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => 'Failed to save order']);
        }
        exit;
    }
}

if (!function_exists('tapasi_render_drag_drop_table')) {
    function tapasi_render_drag_drop_table(string $tableSelector, string $endpointUrl): void
    {
        $selJson = json_encode($tableSelector);
        $urlJson = json_encode($endpointUrl);
        ?>
        <style>
            .reorder-row {
                transition: background-color 0.15s ease, opacity 0.15s ease;
            }
            .reorder-row .sno-cell {
                white-space: nowrap !important;
                user-select: none;
            }
            .drag-handle {
                display: inline-flex;
                align-items: center;
                justify-content: center;
                color: #94a3b8;
                cursor: grab;
                margin-right: 8px;
                padding: 2px 4px;
                border-radius: 4px;
                transition: color 0.15s ease, background-color 0.15s ease;
            }
            .reorder-row:hover .drag-handle {
                color: #475569;
                background-color: #f1f5f9;
            }
            .reorder-row.dragging {
                opacity: 0.45;
                background-color: #eff6ff !important;
            }
            .reorder-row.dragging .drag-handle {
                cursor: grabbing;
            }
            .reorder-row.drag-over-top td {
                box-shadow: inset 0 3px 0 0 #2563eb !important;
            }
            .reorder-row.drag-over-bottom td {
                box-shadow: inset 0 -3px 0 0 #2563eb !important;
            }
        </style>
        <script>
        (function () {
            var tableSelector = <?= $selJson ?>;
            var endpointUrl = <?= $urlJson ?>;

            document.addEventListener('DOMContentLoaded', function () {
                var table = document.querySelector(tableSelector);
                if (!table) return;
                var tbody = table.querySelector('tbody');
                if (!tbody) return;

                var draggedRow = null;
                var pointerDownOnInteractive = false;

                function getRows() {
                    return Array.prototype.slice.call(tbody.querySelectorAll('tr.reorder-row[data-id]'));
                }

                function clearDropIndicators() {
                    getRows().forEach(function (r) {
                        r.classList.remove('drag-over-top', 'drag-over-bottom');
                    });
                }

                function renumberSNo() {
                    getRows().forEach(function (row, idx) {
                        var numEl = row.querySelector('.sno-num');
                        if (numEl) {
                            numEl.textContent = String(idx + 1);
                        }
                    });
                }

                function persistOrder() {
                    var order = getRows().map(function (row) { return row.getAttribute('data-id'); });
                    if (!order.length) return;

                    var body = new URLSearchParams();
                    body.set('action', 'reorder');
                    body.set('order', JSON.stringify(order));

                    fetch(endpointUrl, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                        body: body.toString()
                    })
                    .then(function (resp) { return resp.json(); })
                    .then(function (data) {
                        if (data && data.success) {
                            var sortSelect = document.querySelector('form select[name="sort"]');
                            if (sortSelect && sortSelect.querySelector('option[value="display_order"]')) {
                                sortSelect.value = 'display_order';
                            }
                            if (window.history && typeof window.history.replaceState === 'function') {
                                var params = new URLSearchParams(window.location.search);
                                if (params.has('sort')) {
                                    params.set('sort', 'display_order');
                                    var qs = params.toString();
                                    window.history.replaceState(null, '', window.location.pathname + (qs ? '?' + qs : '') + window.location.hash);
                                }
                            }
                            if (typeof window.saShowToast === 'function') {
                                window.saShowToast('Row order saved', 'add');
                            }
                        } else if (typeof window.saShowToast === 'function') {
                            window.saShowToast((data && data.error) || 'Failed to save row order', 'error');
                        }
                    })
                    .catch(function () {
                        if (typeof window.saShowToast === 'function') {
                            window.saShowToast('Failed to save row order', 'error');
                        }
                    });
                }

                tbody.addEventListener('mousedown', function (e) {
                    var interactive = e.target.closest('button, a, input, select, textarea, label, form');
                    pointerDownOnInteractive = !!(interactive && !e.target.closest('.drag-handle'));
                });

                tbody.addEventListener('dragstart', function (e) {
                    if (pointerDownOnInteractive) {
                        e.preventDefault();
                        return;
                    }
                    var row = e.target.closest('tr.reorder-row[data-id]');
                    if (!row) return;
                    draggedRow = row;
                    row.classList.add('dragging');
                    if (e.dataTransfer) {
                        e.dataTransfer.effectAllowed = 'move';
                        e.dataTransfer.setData('text/plain', row.getAttribute('data-id') || '');
                    }
                });

                tbody.addEventListener('dragover', function (e) {
                    if (!draggedRow) return;
                    e.preventDefault();
                    var targetRow = e.target.closest('tr.reorder-row[data-id]');
                    if (!targetRow || targetRow === draggedRow) return;

                    clearDropIndicators();
                    var rect = targetRow.getBoundingClientRect();
                    var insertAfter = (e.clientY - rect.top) > (rect.height / 2);
                    targetRow.classList.add(insertAfter ? 'drag-over-bottom' : 'drag-over-top');
                });

                tbody.addEventListener('dragleave', function (e) {
                    var row = e.target.closest('tr.reorder-row[data-id]');
                    if (row && !row.contains(e.relatedTarget)) {
                        row.classList.remove('drag-over-top', 'drag-over-bottom');
                    }
                });

                tbody.addEventListener('drop', function (e) {
                    if (!draggedRow) return;
                    e.preventDefault();
                    var targetRow = e.target.closest('tr.reorder-row[data-id]');
                    clearDropIndicators();

                    if (!targetRow || targetRow === draggedRow) return;

                    var rect = targetRow.getBoundingClientRect();
                    var insertAfter = (e.clientY - rect.top) > (rect.height / 2);
                    if (insertAfter) {
                        tbody.insertBefore(draggedRow, targetRow.nextSibling);
                    } else {
                        tbody.insertBefore(draggedRow, targetRow);
                    }

                    renumberSNo();
                    persistOrder();
                });

                tbody.addEventListener('dragend', function () {
                    if (draggedRow) {
                        draggedRow.classList.remove('dragging');
                        draggedRow = null;
                    }
                    pointerDownOnInteractive = false;
                    clearDropIndicators();
                });
            });
        })();
        </script>
        <?php
    }
}
