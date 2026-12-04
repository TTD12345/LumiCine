<?php
if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

$escape = static fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$isEmployee = ($currentUser['role'] ?? '') === 'employee';
$homeUrl = $isEmployee ? 'index.php?action=dashboard' : 'index.php?action=admin-overview';
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f7f7fb">
    <title>Thông báo | LumiCine</title>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/employee.css?v=<?= (int) filemtime(__DIR__ . '/../assets/css/employee.css') ?>" rel="stylesheet">
    <link href="assets/css/notifications.css?v=<?= (int) filemtime(__DIR__ . '/../assets/css/notifications.css') ?>" rel="stylesheet">
</head>
<body class="notifications-page">
<main class="employee-main">
    <header class="employee-topbar">
        <div class="topbar-leading">
            <div>
                <strong>Thông báo</strong>
                <div class="breadcrumbs"><a href="<?= $escape($homeUrl) ?>">Trang chủ</a><i class="bi bi-chevron-right" aria-hidden="true"></i><span>Thông báo</span></div>
            </div>
        </div>
        <div class="topbar-trailing">
            <button class="notification-button" type="button" id="notifications-button" data-notification-url="?action=notifications" aria-label="Thông báo" aria-expanded="false">
                <i class="bi bi-bell" aria-hidden="true"></i><span id="notification-indicator" hidden></span>
            </button>
            <span class="topbar-divider"></span>
            <div class="topbar-account">
                <span class="profile-avatar"><?= $escape($currentUser['initials'] ?? '') ?></span>
                <span class="topbar-profile-copy"><strong><?= $escape($currentUser['display_name'] ?? '') ?></strong><small><?= $escape($roleLabel) ?></small></span>
            </div>
        </div>
    </header>
    <div class="employee-content">
        <section class="page-heading">
            <div>
                <span class="page-kicker">TRUNG TÂM CẬP NHẬT</span>
                <h1>Thông báo</h1>
                <p>Theo dõi các cập nhật dành riêng cho tài khoản của bạn.</p>
            </div>
            <button class="secondary-button" type="button" id="mark-all-read">
                <i class="bi bi-check2-all" aria-hidden="true"></i> Đánh dấu tất cả đã đọc
            </button>
        </section>
        <section class="schedule-card notification-center" aria-label="Danh sách thông báo">
            <div class="notification-filters">
                <label>Loại thông báo
                    <select id="notification-type">
                        <option value="all">Tất cả</option>
                        <option value="schedule">Phân ca</option>
                        <option value="overtime">Tăng ca</option>
                        <option value="leave">Nghỉ phép</option>
                        <option value="attendance">Chấm công</option>
                        <option value="system">Hệ thống</option>
                    </select>
                </label>
                <label>Trạng thái
                    <select id="notification-status">
                        <option value="all">Tất cả</option>
                        <option value="unread">Chưa đọc</option>
                        <option value="read">Đã đọc</option>
                    </select>
                </label>
                <label class="notification-search">Tìm kiếm
                    <span><i class="bi bi-search" aria-hidden="true"></i><input id="notification-search" type="search" maxlength="100" placeholder="Tiêu đề hoặc nội dung"></span>
                </label>
            </div>
            <div id="notification-list" class="notification-list" aria-live="polite">
                <p class="notification-state">Đang tải thông báo...</p>
            </div>
            <footer class="notification-pagination">
                <span id="notification-total" aria-live="polite"></span>
                <div id="notification-pages" aria-label="Phân trang thông báo"></div>
            </footer>
        </section>
    </div>
</main>
<dialog class="notification-confirm" id="notification-confirm">
    <form method="dialog">
        <h2>Xóa thông báo?</h2>
        <p>Thông báo này sẽ bị xóa khỏi danh sách của bạn.</p>
        <div><button class="secondary-button" value="cancel">Giữ lại</button><button class="danger-button" id="confirm-delete" value="confirm">Xóa thông báo</button></div>
    </form>
</dialog>
<div class="toast-region" id="toast-region" role="status" aria-live="polite"></div>
<?php require PATH_VIEW . 'api-config.php'; ?>
<script src="assets/js/notification-badge.js?v=20261205" defer></script>
<script src="assets/js/notifications.js?v=20261204" defer></script>
</body>
</html>
