<?php
if (!defined('APP_BOOTSTRAPPED')) {
    http_response_code(404);
    exit;
}

$escape = static fn ($value) => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="referrer" content="no-referrer">
    <meta name="theme-color" content="#f6f7fb">
    <title>Kích hoạt tài khoản | LumiCine</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600;700&family=Manrope:wght@600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/auth.css" rel="stylesheet">
    <script src="assets/js/account-activation.js" defer></script>
</head>
<body class="auth-page">
    <main class="auth-card">
        <div class="auth-brand">
            <span class="auth-brand-icon"><i class="bi bi-buildings-fill" aria-hidden="true"></i></span>
            <span><strong>LumiCine</strong></span>
        </div>
        <div class="auth-heading">
            <span class="auth-kicker">TÀI KHOẢN NHÂN VIÊN</span>
            <h1>Kích hoạt tài khoản</h1>
            <p>Tạo mật khẩu để hoàn tất kích hoạt và đăng nhập. Liên kết chỉ dùng được một lần và có thời hạn.</p>
        </div>
        <?php if ($activationComplete): ?>
            <p class="auth-success" role="status">Tài khoản đã được kích hoạt. Bạn có thể đăng nhập bằng mật khẩu vừa tạo.</p>
            <div class="auth-actions"><a href="index.php?action=login">Đến trang đăng nhập</a></div>
        <?php else: ?>
            <?php if ($activationError !== ''): ?>
                <p class="auth-error" role="alert"><?= $escape($activationError) ?></p>
            <?php endif; ?>
            <p class="auth-error" id="activation-link-error" role="alert" hidden>Liên kết kích hoạt không hợp lệ hoặc đã hết hạn. Hãy yêu cầu Giám đốc cấp liên kết mới.</p>
            <form class="auth-form" action="index.php?action=activate-account" method="post">
                <input type="hidden" name="csrf_token" value="<?= $escape($csrfToken) ?>">
                <input type="hidden" id="activation-token" name="token" value="<?= $escape($activationToken) ?>">
                <label>
                    Mật khẩu mới
                    <input type="password" name="password" autocomplete="new-password" minlength="8" maxlength="72" required autofocus>
                </label>
                <label>
                    Nhập lại mật khẩu
                    <input type="password" name="confirmation" autocomplete="new-password" minlength="8" maxlength="72" required>
                </label>
                <button id="activate-account-submit" type="submit"><i class="bi bi-shield-check" aria-hidden="true"></i> Kích hoạt tài khoản</button>
            </form>
            <p class="auth-note">Nếu liên kết đã hết hạn hoặc được sử dụng, hãy liên hệ Giám đốc để cấp liên kết mới.</p>
        <?php endif; ?>
    </main>
</body>
</html>
