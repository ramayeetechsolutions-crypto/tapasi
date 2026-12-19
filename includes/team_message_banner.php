<?php
/**
 * Shared Team / Company Message Banner
 * Displays today's Active messages from message_master targeted to the logged-in employee's team
 * or 'all' (All Company) as a compact, non-dismissible card at the top-right of the dashboard.
 */
if (!function_exists('tapasi_render_team_message_banner')) {
    function tapasi_render_team_message_banner($mysqli): void
    {
        if (!($mysqli instanceof mysqli)) {
            return;
        }

        date_default_timezone_set('Asia/Kolkata');
        $today = date('Y-m-d');

        @$mysqli->query("CREATE TABLE IF NOT EXISTS `message_views` (
            `id` INT AUTO_INCREMENT PRIMARY KEY,
            `message_id` INT NOT NULL,
            `employee_id` INT NOT NULL,
            `viewed_at` DATETIME NOT NULL,
            UNIQUE KEY `uniq_msg_emp` (`message_id`, `employee_id`),
            INDEX `idx_msg` (`message_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // Resolve logged-in employee's employee_id and team_id
        $emp_id = 0;
        $team_id = 0;
        $sess_uid = (int)($_SESSION['uid'] ?? $_SESSION['employee_id'] ?? 0);
        $sess_user = trim((string)($_SESSION['username'] ?? $_SESSION['employee_username'] ?? ''));

        if ($sess_user !== '') {
            $st = @$mysqli->prepare("SELECT employee_id, team_id FROM employee_master WHERE employee_username = ? LIMIT 1");
            if ($st) {
                $st->bind_param('s', $sess_user);
                $st->execute();
                $row = $st->get_result()->fetch_assoc();
                $st->close();
                if ($row) {
                    $emp_id = (int)$row['employee_id'];
                    if (!empty($row['team_id'])) {
                        $team_id = (int)$row['team_id'];
                    }
                }
            }
        }
        if ($emp_id <= 0 && $sess_uid > 0) {
            $st = @$mysqli->prepare("SELECT employee_id, team_id FROM employee_master WHERE employee_id = ? LIMIT 1");
            if ($st) {
                $st->bind_param('i', $sess_uid);
                $st->execute();
                $row = $st->get_result()->fetch_assoc();
                $st->close();
                if ($row) {
                    $emp_id = (int)$row['employee_id'];
                    if (!empty($row['team_id'])) {
                        $team_id = (int)$row['team_id'];
                    }
                }
            }
        }
        if ($team_id <= 0 && !empty($_SESSION['employee_details']['team_id'])) {
            $team_id = (int)$_SESSION['employee_details']['team_id'];
        }

        $messages = [];
        if ($team_id > 0) {
            $team_str = (string)$team_id;
            $stmt = @$mysqli->prepare("
                SELECT message_id, team_id, team_name, message_text, message_date
                FROM message_master
                WHERE status = 'Active'
                  AND DATE(message_date) = ?
                  AND (team_id = 'all' OR team_id = ?)
                ORDER BY message_date DESC, message_id DESC
            ");
            if ($stmt) {
                $stmt->bind_param('ss', $today, $team_str);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($r = $res->fetch_assoc()) {
                    $messages[] = $r;
                }
                $stmt->close();
            }
        } else {
            $stmt = @$mysqli->prepare("
                SELECT message_id, team_id, team_name, message_text, message_date
                FROM message_master
                WHERE status = 'Active'
                  AND DATE(message_date) = ?
                  AND team_id = 'all'
                ORDER BY message_date DESC, message_id DESC
            ");
            if ($stmt) {
                $stmt->bind_param('s', $today);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($r = $res->fetch_assoc()) {
                    $messages[] = $r;
                }
                $stmt->close();
            }
        }

        if (empty($messages)) {
            return;
        }

        // Record view for each displayed message (once per employee per message)
        if ($emp_id > 0) {
            $nowIst = date('Y-m-d H:i:s');
            $v_stmt = @$mysqli->prepare("INSERT IGNORE INTO message_views (message_id, employee_id, viewed_at) VALUES (?, ?, ?)");
            if ($v_stmt) {
                foreach ($messages as $msgItem) {
                    $mid = (int)$msgItem['message_id'];
                    if ($mid > 0) {
                        $v_stmt->bind_param('iis', $mid, $emp_id, $nowIst);
                        @$v_stmt->execute();
                    }
                }
                $v_stmt->close();
            }
        }
        ?>
        <style>
            .team-msg-top-wrap {
                display: flex;
                justify-content: flex-end;
                margin-bottom: 14px;
            }
            .team-msg-top-card {
                width: 380px;
                max-width: 100%;
                border-radius: 14px;
                border: 1px solid rgba(59, 130, 246, 0.25);
                border-top: 3px solid #2563eb;
                background: linear-gradient(145deg, #ffffff 0%, #f0f7ff 100%);
                box-shadow: 0 6px 20px rgba(30, 58, 138, 0.10);
                padding: 12px 14px;
            }
            .team-msg-top-head {
                display: flex;
                align-items: center;
                justify-content: space-between;
                margin-bottom: 8px;
                gap: 8px;
            }
            .team-msg-top-title {
                font-size: 0.84rem;
                font-weight: 700;
                color: #1e3a8a;
                display: flex;
                align-items: center;
                gap: 7px;
                margin: 0;
            }
            .team-msg-top-icon {
                width: 24px;
                height: 24px;
                border-radius: 7px;
                background: rgba(37, 99, 235, 0.12);
                color: #2563eb;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                font-size: 0.75rem;
            }
            .team-msg-top-count {
                font-size: 0.7rem;
                font-weight: 700;
                padding: 2px 8px;
                border-radius: 999px;
                background: #dbeafe;
                color: #1d4ed8;
            }
            .team-msg-top-list {
                max-height: 185px;
                overflow-y: auto;
                display: flex;
                flex-direction: column;
                gap: 7px;
            }
            .team-msg-top-item {
                background: #ffffff;
                border: 1px solid rgba(148, 163, 184, 0.25);
                border-radius: 9px;
                padding: 9px 11px;
                box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
            }
            .team-msg-top-meta {
                display: flex;
                align-items: center;
                justify-content: space-between;
                gap: 6px;
                margin-bottom: 4px;
            }
            .team-msg-badge {
                display: inline-block;
                font-size: 0.68rem;
                font-weight: 700;
                padding: 2px 8px;
                border-radius: 999px;
                background: #2563eb;
                color: #ffffff;
                letter-spacing: 0.01em;
            }
            .team-msg-badge.all-company {
                background: #4f46e5;
            }
            .team-msg-date {
                font-size: 0.72rem;
                color: #64748b;
                white-space: nowrap;
            }
            .team-msg-text {
                font-size: 0.84rem;
                color: #1e293b;
                white-space: pre-wrap;
                margin: 0;
                line-height: 1.4;
            }
        </style>
        <div class="team-msg-top-wrap">
            <div class="team-msg-top-card">
                <div class="team-msg-top-head">
                    <h6 class="team-msg-top-title">
                        <span class="team-msg-top-icon"><i class="fas fa-bullhorn"></i></span>
                        Team Announcements
                    </h6>
                    <span class="team-msg-top-count"><?= count($messages) ?></span>
                </div>
                <div class="team-msg-top-list">
                    <?php foreach ($messages as $m):
                        $isAll = (($m['team_id'] ?? '') === 'all');
                        $tName = trim((string)($m['team_name'] ?? ($isAll ? 'All Company' : 'Team')));
                        $mTime = !empty($m['message_date']) && $m['message_date'] !== '0000-00-00 00:00:00'
                            ? date('h:i A', strtotime($m['message_date']))
                            : '';
                    ?>
                        <div class="team-msg-top-item">
                            <div class="team-msg-top-meta">
                                <span class="team-msg-badge <?= $isAll ? 'all-company' : '' ?>">
                                    <?= htmlspecialchars($tName) ?>
                                </span>
                                <?php if ($mTime !== ''): ?>
                                    <span class="team-msg-date"><i class="far fa-clock me-1"></i><?= htmlspecialchars($mTime) ?></span>
                                <?php endif; ?>
                            </div>
                            <p class="team-msg-text"><?= nl2br(htmlspecialchars((string)$m['message_text'])) ?></p>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php
    }
}
