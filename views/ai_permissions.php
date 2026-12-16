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
    <title>Quản lý quyền AI | LumiCine</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/hrm.css?v=<?= (int) filemtime(__DIR__ . '/../assets/css/hrm.css') ?>" rel="stylesheet">
    <link href="assets/css/ai-chatbox.css?v=20261213" rel="stylesheet">
</head>
<body>
<div class="app-shell">
    <aside class="sidebar" aria-label="Điều hướng chính">
        <a class="brand" href="index.php?action=<?= $escape($managementLandingAction) ?>">
            <span class="brand-mark"><i class="bi bi-buildings-fill"></i></span>
            <span><strong>LumiCine</strong></span>
        </a>
        <p class="nav-caption">QUẢN TRỊ AI</p>
        <nav class="nav flex-column sidebar-nav">
            <a class="nav-link active" href="index.php?action=ai-permissions"><i class="bi bi-shield-lock"></i><span>Quyền AI</span></a>
            <a class="nav-link" href="index.php?action=admin-settings"><i class="bi bi-gear"></i><span>Hệ thống</span></a>
            <?php if ($canShowNotifications): ?><a class="nav-link" href="index.php?action=notifications"><i class="bi bi-bell"></i><span>Thông báo</span></a><?php endif; ?>
        </nav>
    </aside>
    <main class="main-content">
        <header class="topbar">
            <div class="topbar-title"><strong>Quản lý quyền AI</strong></div>
            <div class="topbar-actions">
                <span class="user-copy"><strong><?= $escape($currentUser['display_name']) ?></strong><small><?= $escape($roleLabel) ?></small></span>
            </div>
        </header>
        <div class="page-container p-4">
            <section class="page-intro mb-4">
                <div>
                    <div class="page-kicker"><span></span> AI GOVERNANCE</div>
                    <h1>Phân quyền truy cập AI</h1>
                    <p>Quyền AI chỉ là lớp giới hạn bổ sung. Kết quả luôn giao với RBAC và phạm vi dữ liệu HRM hiện có.</p>
                </div>
            </section>
            <div class="row g-3">
                <div class="col-lg-4">
                    <div class="card border-0 shadow-sm">
                        <div class="card-body">
                            <label class="form-label fw-semibold" for="ai-user-select">Người dùng</label>
                            <select class="form-select" id="ai-user-select">
                                <option value="">Chọn tài khoản</option>
                                <?php foreach ($aiUsers as $aiUser): ?>
                                    <option value="<?= (int) $aiUser['id'] ?>">
                                        <?= $escape($aiUser['display_name']) ?> — <?= $escape($aiUser['role_name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                </div>
                <div class="col-lg-8">
                    <div class="card border-0 shadow-sm">
                        <div class="card-body">
                            <h2 class="h6">Quyền AI</h2>
                            <div id="ai-permission-list" class="d-grid gap-2">
                                <?php foreach ($aiPermissionCatalog as $permission): ?>
                                    <label class="border rounded p-2 d-flex align-items-start gap-2">
                                        <input type="checkbox" class="form-check-input ai-permission-check mt-1"
                                               value="<?= $escape($permission['code']) ?>">
                                        <span>
                                            <strong><?= $escape($permission['name']) ?></strong>
                                            <small class="d-block text-muted"><?= $escape($permission['code']) ?> · <?= $escape($permission['description']) ?></small>
                                        </span>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                            <button type="button" class="btn btn-primary mt-3" id="save-ai-overrides" disabled>Lưu quyền</button>
                            <div class="alert alert-light border mt-3 mb-0" role="note">
                                <strong>Chặn mặc định:</strong> dữ liệu PII/PHI, sinh trắc học, GPS, lương chi tiết, API key, DB schema, mã nguồn và thông tin xác thực không được AI truy cập.
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>
</div>
<?php require PATH_VIEW . 'ai_chat_widget.php'; ?>
<script>
window.lumiCineAiConfig = {
    url: 'index.php?action=ai-api',
    csrfToken: <?= json_encode($csrfToken, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>
};
</script>
<script src="assets/js/ai-permissions.js?v=20261210" defer></script>
</body>
</html>
