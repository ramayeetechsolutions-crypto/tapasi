<?php
/**
 * Shared Celebration Wish Banner
 * Displays today's Birthday / Wedding Anniversary wishes sent by Super Admin
 * on the logged-in employee's dashboard for the entire day (wish_date = CURDATE()).
 */
if (!function_exists('tapasi_render_celebration_wish_banner')) {
    function tapasi_render_celebration_wish_banner($mysqli): void
    {
        if (!($mysqli instanceof mysqli)) {
            return;
        }

        // Ensure employee_wishes table exists
        @$mysqli->query("CREATE TABLE IF NOT EXISTS `employee_wishes` (
            `wish_id` INT AUTO_INCREMENT PRIMARY KEY,
            `employee_id` INT NOT NULL,
            `occasion_type` VARCHAR(20) NOT NULL DEFAULT 'birthday',
            `template_id` INT NULL DEFAULT NULL,
            `wish_message` TEXT NOT NULL,
            `image_path` VARCHAR(255) NULL DEFAULT NULL,
            `text_color` VARCHAR(20) DEFAULT '#FFFFFF',
            `wish_date` DATE NOT NULL,
            `wished_by` VARCHAR(100) DEFAULT 'Super Admin',
            `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX `idx_emp_date` (`employee_id`, `wish_date`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

        // Resolve logged-in employee_id and employee_name
        $emp_id = 0;
        $emp_name = trim((string)($_SESSION['ename'] ?? $_SESSION['employee_name'] ?? ''));
        $sess_uid = (int)($_SESSION['uid'] ?? $_SESSION['employee_id'] ?? 0);
        $sess_user = trim((string)($_SESSION['username'] ?? $_SESSION['employee_username'] ?? ''));

        if ($sess_user !== '') {
            $st = @$mysqli->prepare("SELECT employee_id, employee_name FROM employee_master WHERE employee_username = ? LIMIT 1");
            if ($st) {
                $st->bind_param('s', $sess_user);
                $st->execute();
                $row = $st->get_result()->fetch_assoc();
                $st->close();
                if ($row) {
                    $emp_id = (int)$row['employee_id'];
                    $emp_name = trim((string)$row['employee_name']);
                }
            }
        }
        if ($emp_id <= 0 && $sess_uid > 0) {
            $st = @$mysqli->prepare("SELECT employee_id, employee_name FROM employee_master WHERE employee_id = ? LIMIT 1");
            if ($st) {
                $st->bind_param('i', $sess_uid);
                $st->execute();
                $row = $st->get_result()->fetch_assoc();
                $st->close();
                if ($row) {
                    $emp_id = (int)$row['employee_id'];
                    $emp_name = trim((string)$row['employee_name']);
                }
            }
        }

        if ($emp_id <= 0) {
            return;
        }

        $today = date('Y-m-d');
        $wishes = [];
        $w_stmt = @$mysqli->prepare("SELECT wish_id, occasion_type, wish_message, image_path, text_color, wished_by FROM employee_wishes WHERE employee_id = ? AND wish_date = ? ORDER BY wish_id DESC");
        if ($w_stmt) {
            $w_stmt->bind_param('is', $emp_id, $today);
            $w_stmt->execute();
            $w_res = $w_stmt->get_result();
            while ($wr = $w_res->fetch_assoc()) {
                $wishes[] = $wr;
            }
            $w_stmt->close();
        }

        if (empty($wishes)) {
            return;
        }
        ?>
        <style>
            .celebration-wish-card {
                border-radius: 14px;
                overflow: hidden;
                border: 1px solid rgba(99, 102, 241, 0.25);
                box-shadow: 0 6px 24px rgba(15, 23, 42, 0.10);
                margin-bottom: 20px;
                background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 45%, #fde68a 100%);
            }
            .celebration-wish-card.occasion-wedding {
                background: linear-gradient(135deg, #fdf2f8 0%, #fce7f3 50%, #fbcfe8 100%);
                border-color: rgba(219, 39, 119, 0.25);
            }
            .celebration-wish-inner {
                display: flex;
                align-items: center;
                gap: 20px;
                padding: 18px 24px;
                flex-wrap: wrap;
            }
            .celebration-wish-thumb {
                width: 140px;
                height: 92px;
                border-radius: 10px;
                object-fit: cover;
                box-shadow: 0 4px 12px rgba(0,0,0,0.15);
                flex-shrink: 0;
                background: #ffffff;
            }
            .celebration-wish-badge {
                display: inline-flex;
                align-items: center;
                gap: 6px;
                font-size: 0.78rem;
                font-weight: 700;
                padding: 4px 12px;
                border-radius: 999px;
                background: #f59e0b;
                color: #ffffff;
                margin-bottom: 6px;
            }
            .occasion-wedding .celebration-wish-badge {
                background: #db2777;
            }
            .celebration-wish-title {
                font-size: 1.2rem;
                font-weight: 700;
                color: #0f172a;
                margin: 0 0 4px 0;
            }
            .celebration-wish-msg {
                font-size: 0.96rem;
                color: #334155;
                margin: 0 0 6px 0;
                white-space: pre-wrap;
            }
            .celebration-wish-from {
                font-size: 0.8rem;
                font-weight: 600;
                color: #64748b;
            }
        </style>
        <?php foreach ($wishes as $w):
            $occ = strtolower(trim((string)($w['occasion_type'] ?? 'birthday')));
            $isWedding = ($occ === 'wedding');
            $badgeLabel = $isWedding ? 'Happy Wedding Anniversary!' : 'Happy Birthday!';
            $badgeIcon  = $isWedding ? 'fas fa-heart' : 'fas fa-birthday-cake';
            $heading    = $isWedding
                ? 'Happy Wedding Anniversary, ' . htmlspecialchars($emp_name ?: 'Team Member') . '!'
                : 'Happy Birthday, ' . htmlspecialchars($emp_name ?: 'Team Member') . '!';
            $msgText    = str_replace('{employee_name}', $emp_name ?: 'Team Member', (string)$w['wish_message']);
            $imgPath    = trim((string)($w['image_path'] ?? ''));
            if ($imgPath !== '' && strpos($imgPath, '../') !== 0 && strpos($imgPath, 'http') !== 0) {
                $imgPath = '../' . ltrim($imgPath, '/');
            }
        ?>
        <div class="celebration-wish-card <?= $isWedding ? 'occasion-wedding' : 'occasion-birthday' ?>">
            <div class="celebration-wish-inner">
                <?php if ($imgPath !== ''): ?>
                    <img src="<?= htmlspecialchars($imgPath) ?>" alt="<?= htmlspecialchars($badgeLabel) ?>" class="celebration-wish-thumb">
                <?php endif; ?>
                <div class="flex-grow-1">
                    <span class="celebration-wish-badge">
                        <i class="<?= $badgeIcon ?>"></i> <?= $badgeLabel ?>
                    </span>
                    <h4 class="celebration-wish-title"><?= $heading ?></h4>
                    <p class="celebration-wish-msg"><?= nl2br(htmlspecialchars($msgText)) ?></p>
                    <div class="celebration-wish-from">
                        <i class="fas fa-star text-warning me-1"></i> With warm wishes from <?= htmlspecialchars((string)($w['wished_by'] ?: 'Super Admin')) ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach;
    }
}
