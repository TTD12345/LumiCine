<?php
if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

$today = date('Y-m-d');
$escape = static fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
$currentUserName = $escape($currentUser['display_name']);
$currentUserInitials = $escape($currentUser['initials']);
$hasPermission = static fn (string $code): bool => in_array($code, $permissionCodes, true);
$notificationTarget = '?action=notifications';
$canShowNotifications = $hasPermission('notifications.self');
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#f7f7fb">
    <title>Chấm công của tôi | LumiCine</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/employee.css" rel="stylesheet">
    <link href="assets/css/ai-chatbox.css?v=20261213" rel="stylesheet">
</head>
<body>
<div class="employee-app">
    <aside class="employee-sidebar" id="employee-sidebar" aria-label="Điều hướng chính">
        <a class="employee-brand" href="?action=dashboard">
            <span class="brand-icon"><i class="bi bi-buildings-fill" aria-hidden="true"></i></span>
            <span class="brand-title">LumiCine</span>
        </a>
        <p class="nav-caption">TỔNG QUAN</p>
        <nav class="employee-nav">
            <?php if ($hasPermission('dashboard.view')): ?><a class="employee-nav-link" href="index.php?action=dashboard"><i class="bi bi-grid-1x2" aria-hidden="true"></i><span>Tổng quan</span></a><?php endif; ?>
            <a class="employee-nav-link active" href="index.php?action=attendance" aria-current="page"><i class="bi bi-fingerprint" aria-hidden="true"></i><span>Chấm công</span></a>
            <?php if ($hasPermission('timesheet.self.view')): ?><a class="employee-nav-link" href="index.php?action=timesheet"><i class="bi bi-calendar2-week" aria-hidden="true"></i><span>Bảng công</span></a><?php endif; ?>
            <?php if ($hasPermission('leave.self.view') || $hasPermission('leave.submit')): ?><a class="employee-nav-link" href="index.php?action=leave"><i class="bi bi-calendar2-minus" aria-hidden="true"></i><span>Xin nghỉ phép</span></a><?php endif; ?>
            <?php if ($hasPermission('overtime.self.view') || $hasPermission('overtime.submit')): ?><a class="employee-nav-link" href="index.php?action=overtime"><i class="bi bi-clock-history" aria-hidden="true"></i><span>Đăng ký tăng ca</span></a><?php endif; ?>
            <?php if ($hasPermission('leave.self.view') || $hasPermission('overtime.self.view')): ?><a class="employee-nav-link" href="index.php?action=requests"><i class="bi bi-inboxes" aria-hidden="true"></i><span>Đơn của tôi</span></a><?php endif; ?>
            <?php if ($hasPermission('notifications.self')): ?><a class="employee-nav-link" href="<?= $escape($notificationTarget) ?>"><i class="bi bi-bell" aria-hidden="true"></i><span>Thông báo</span></a><?php endif; ?>
            <?php if ($hasPermission('profile.self.view')): ?><a class="employee-nav-link" href="index.php?action=profile"><i class="bi bi-person-circle" aria-hidden="true"></i><span>Hồ sơ cá nhân</span></a><?php endif; ?>
            <p class="nav-caption nav-caption-spaced">LỊCH LÀM VIỆC</p>
            <?php if ($hasPermission('shifts.view')): ?><a class="employee-nav-link" href="index.php?action=schedule"><i class="bi bi-calendar-week" aria-hidden="true"></i><span>Lịch làm việc</span></a><?php endif; ?>
            <?php if ($hasPermission('shifts.view')): ?><a class="employee-nav-link" href="index.php?action=shift"><i class="bi bi-people" aria-hidden="true"></i><span>Ca làm việc</span></a><?php endif; ?>
        </nav>
        <div class="employee-sidebar-bottom">
            <?php if ($managementLandingAction !== null): ?>
                <a class="employee-admin-link" href="?action=<?= $escape($managementLandingAction) ?>"><i class="bi bi-shield-lock" aria-hidden="true"></i> Khu vực quản lý</a>
            <?php endif; ?>
            <form class="employee-logout-form" action="index.php?action=logout" method="post">
                <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                <button class="employee-logout-button" type="submit"><i class="bi bi-box-arrow-right" aria-hidden="true"></i> Đăng xuất</button>
            </form>
        </div>
    </aside>
    <div class="sidebar-scrim" id="sidebar-scrim"></div>

    <main class="employee-main">
        <header class="employee-topbar">
            <div class="topbar-leading">
                <button class="mobile-menu" type="button" id="mobile-menu-button" aria-label="Mở menu"><i class="bi bi-list" aria-hidden="true"></i></button>
                <div><strong>Chấm công</strong><div class="breadcrumbs"><a href="?action=dashboard">Trang chủ</a><i class="bi bi-chevron-right" aria-hidden="true"></i><span>Chấm công</span></div></div>
            </div>
            <div class="topbar-trailing">
                <?php if ($canShowNotifications): ?><button class="notification-button" type="button" id="notifications-button" data-notification-url="<?= $escape($notificationTarget) ?>" aria-label="Thông báo"><i class="bi bi-bell" aria-hidden="true"></i><span id="notification-indicator" hidden></span></button><?php endif; ?>
                <span class="topbar-divider"></span>
                <div class="topbar-account">
                    <button class="topbar-profile" type="button" id="account-menu-button" aria-haspopup="menu" aria-expanded="false" aria-label="Tùy chọn tài khoản">
                        <span class="profile-avatar"><?= $currentUserInitials ?></span>
                        <span class="topbar-profile-copy">
                            <strong id="top-account-name"><?= $currentUserName ?></strong>
                            <small><?= $escape($roleLabel) ?></small>
                        </span>
                        <i class="bi bi-chevron-down" aria-hidden="true"></i>
                    </button>
                    <div class="account-menu" id="account-menu" role="menu" hidden>
                        <form action="index.php?action=logout" method="post">
                            <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                            <button type="submit" role="menuitem"><i class="bi bi-box-arrow-right" aria-hidden="true"></i> Đăng xuất</button>
                        </form>
                    </div>
                </div>
            </div>
        </header>

        <div class="employee-content">
            <section class="page-heading" id="overview">
                <div>
                    <span class="page-kicker">KHÔNG GIAN NHÂN VIÊN</span>
                    <h1>Chấm công của tôi</h1>
                    <p>Ghi nhận giờ vào, giờ ra và xem lại các lần chấm công gần đây.</p>
                </div>
                <label class="attendance-date-picker">
                    <i class="bi bi-calendar3" aria-hidden="true"></i>
                    <span class="visually-hidden">Ngày chấm công</span>
                    <input id="attendance-date" type="date" value="<?= $escape($today) ?>" aria-label="Ngày chấm công">
                </label>
            </section>

            <section class="personal-attendance-card" id="attendance" aria-labelledby="attendance-title">
                <div class="attendance-card-top">
                    <div>
                        <span class="attendance-kicker"><span class="attendance-live-dot"></span> CHẤM CÔNG CỦA TÔI</span>
                        <h2 id="attendance-title">Xin chào, <span id="attendance-name"><?= $currentUserName ?></span></h2>
                        <p>Ghi nhận giờ vào, giờ ra và số phút muộn/về sớm theo ca được phân.</p>
                    </div>
                </div>
                <div class="attendance-card-body">
                    <div class="attendance-details">
                        <div class="attendance-employee">
                            <span class="attendance-employee-avatar"><?= $currentUserInitials ?></span>
                            <div><strong id="attendance-profile-name"><?= $currentUserName ?></strong><span><?= $escape($roleLabel) ?> · LumiCine</span></div>
                            <span class="attendance-status" id="attendance-status">Chưa bắt đầu</span>
                        </div>
                        <div class="attendance-shift-info">
                            <span><i class="bi bi-clock" aria-hidden="true"></i> <span id="attendance-shift-name">Ca làm việc</span></span>
                            <strong id="attendance-shift-time">Chưa phân ca</strong>
                            <span><i class="bi bi-geo-alt" aria-hidden="true"></i> <span id="attendance-shift-location">Chưa có địa điểm</span></span>
                        </div>
                        <div class="attendance-events">
                            <div class="attendance-event">
                                <span class="attendance-event-icon checkin-icon"><i class="bi bi-box-arrow-in-right" aria-hidden="true"></i></span>
                                <span><strong>Giờ vào đầu tiên</strong><small id="attendance-check-in">Chưa ghi nhận</small></span>
                                <span class="attendance-event-state" id="attendance-check-in-state">Chờ chấm công</span>
                            </div>
                            <div class="attendance-event">
                                <span class="attendance-event-icon checkout-icon"><i class="bi bi-box-arrow-right" aria-hidden="true"></i></span>
                                <span><strong>Giờ ra cuối cùng</strong><small id="attendance-check-out">Chưa ghi nhận</small></span>
                                <span class="attendance-event-state" id="attendance-check-out-state">Chờ chấm công</span>
                            </div>
                        </div>
                    </div>
                    <div class="attendance-clock">
                        <span class="attendance-clock-label">THỜI GIAN HIỆN TẠI</span>
                        <strong id="attendance-live-clock">--:--:--</strong>
                        <span id="attendance-live-date"></span>
                        <button class="attendance-punch-button" id="attendance-punch" type="button"><i class="bi bi-camera" aria-hidden="true"></i><span>Quét khuôn mặt</span></button>
                    </div>
                </div>
                <div class="attendance-card-foot"><i class="bi bi-info-circle" aria-hidden="true"></i> Dữ liệu chấm công được lưu tập trung trong database.</div>
            </section>

            <section class="employee-stats attendance-overview" aria-label="Tổng quan chấm công">
                <article class="stat-card">
                    <div class="stat-top"><span>Ngày có ghi nhận</span><i class="bi bi-calendar2-check"></i></div>
                    <strong id="attendance-days-count">0</strong><small>ngày</small>
                </article>
                <article class="stat-card">
                    <div class="stat-top"><span>Giờ làm đã hoàn thành</span><i class="bi bi-hourglass-split"></i></div>
                    <strong id="attendance-hours-total">0</strong><small>giờ</small>
                </article>
                <article class="stat-card">
                    <div class="stat-top"><span>Trạng thái hôm nay</span><i class="bi bi-person-check"></i></div>
                    <strong class="attendance-status-summary" id="attendance-status-summary">Chưa bắt đầu</strong>
                </article>
            </section>

            <section class="schedule-card attendance-history-card" id="attendance-history-section">
                <div class="schedule-heading">
                    <div><h2>Lịch sử chấm công</h2><p>Các lần ghi nhận gần đây của bạn.</p></div>
                    <span class="history-range-label">7 lần gần nhất</span>
                </div>
                <div class="employee-table-wrap">
                    <table class="employee-table attendance-history-table">
                        <thead><tr><th>Ngày</th><th>Giờ vào</th><th>Giờ ra</th><th>Tổng thời gian</th><th>Đi muộn</th><th>Về sớm</th><th>Trạng thái</th></tr></thead>
                        <tbody id="attendance-history"></tbody>
                    </table>
                    <div class="empty-state" id="attendance-history-empty" hidden><i class="bi bi-calendar2-x" aria-hidden="true"></i><strong>Chưa có lịch sử chấm công</strong><span>Các ngày đã chấm công sẽ được hiển thị tại đây.</span></div>
                </div>
                <footer class="schedule-footer"><span id="attendance-history-count">Đang tải dữ liệu...</span><span class="history-storage-note">Lịch sử được đồng bộ từ database.</span></footer>
            </section>
            <footer class="employee-footer"><span>© <?= date('Y') ?> LumiCine · Quản lý nhân sự</span><a href="?action=schedule">Quay lại lịch làm việc</a></footer>
        </div>
    </main>
</div>
<dialog class="face-attendance-dialog" id="face-attendance-dialog" aria-labelledby="face-dialog-title">
    <div class="face-dialog-heading">
        <div>
            <span class="page-kicker" id="face-dialog-kicker">XÁC THỰC KHUÔN MẶT</span>
            <h2 id="face-dialog-title">Quét khuôn mặt</h2>
            <p id="face-dialog-description">Nhìn thẳng vào camera và giữ yên vài giây để đăng ký khuôn mặt.</p>
        </div>
        <button class="dialog-close" type="button" id="close-face-dialog" aria-label="Đóng"><i class="bi bi-x-lg" aria-hidden="true"></i></button>
    </div>
    <div class="face-camera-wrap" id="face-camera-wrap">
        <video id="face-video" autoplay muted playsinline></video>
        <canvas id="face-overlay"></canvas>
        <span class="face-guide" aria-hidden="true"></span>
        <span class="face-camera-status" id="face-camera-status" role="status" aria-live="polite">Đang khởi tạo camera...</span>
    </div>
    <div class="face-dialog-actions">
        <button class="secondary-button" type="button" id="cancel-face-dialog">Hủy</button>
    </div>
</dialog>
<div class="toast-region" id="toast-region" role="status" aria-live="polite"></div>
<?php require PATH_VIEW . 'ai_chat_widget.php'; ?>
<?php require PATH_VIEW . 'api-config.php'; ?>
<script src="https://cdn.jsdelivr.net/npm/@vladmandic/face-api/dist/face-api.js"></script>
<script src="assets/js/employee-attendance.js" defer></script>
<script src="assets/js/notification-badge.js?v=20261205" defer></script>
</body>
</html>
