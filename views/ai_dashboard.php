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
    <title>Trợ lý AI | LumiCine</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/hrm.css?v=<?= (int) filemtime(__DIR__ . '/../assets/css/hrm.css') ?>" rel="stylesheet">
</head>
<body>
<div class="app-shell">
    <aside class="sidebar" aria-label="Điều hướng chính">
        <a class="brand" href="index.php?action=<?= $escape($managementLandingAction) ?>">
            <span class="brand-mark"><i class="bi bi-buildings-fill"></i></span>
            <span><strong>LumiCine</strong></span>
        </a>
        <p class="nav-caption">TRỢ LÝ AI</p>
        <nav class="nav flex-column sidebar-nav">
            <a class="nav-link active" href="index.php?action=ai-dashboard"><i class="bi bi-stars"></i><span>Trợ lý AI</span></a>
            <?php if ($canViewAnalytics): ?><a class="nav-link" href="index.php?action=admin-reports"><i class="bi bi-bar-chart-line"></i><span>Báo cáo HRM</span></a><?php endif; ?>
        </nav>
    </aside>
    <main class="main-content">
        <header class="topbar">
            <div class="topbar-title"><strong>Trợ lý AI LumiCine</strong></div>
            <div class="topbar-actions">
                <span class="user-copy"><strong><?= $escape($currentUser['display_name']) ?></strong><small><?= $escape($roleLabel) ?></small></span>
            </div>
        </header>
        <div class="page-container p-4">
            <section class="page-intro mb-4">
                <div>
                    <div class="page-kicker"><span></span> GEMINI · TRỢ LÝ NHÂN SỰ</div>
                    <h1>Xin chào, tôi có thể giúp gì?</h1>
                    <p>Hỏi về chính sách và quy trình nhân sự. Trợ lý không truy cập hồ sơ cá nhân hoặc dữ liệu lương.</p>
                </div>
            </section>
            <div class="card border-0 shadow-sm mb-3" id="ai-chat-consent-card">
                <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3">
                    <div>
                        <h2 class="h6 mb-1">Quyền riêng tư khi trò chuyện</h2>
                        <p class="text-muted small mb-0">Câu hỏi sẽ được gửi đến Gemini để tạo câu trả lời. Không nhập tên, email, số điện thoại, mã định danh, mật khẩu hoặc dữ liệu nhạy cảm.</p>
                    </div>
                    <button class="btn btn-outline-primary" type="button" id="toggle-ai-chat-consent">Đang kiểm tra...</button>
                </div>
            </div>
            <section class="card border-0 shadow-sm mb-4" aria-label="Chatbot AI">
                <div class="card-header bg-white d-flex justify-content-between align-items-center">
                    <h2 class="h6 mb-0"><i class="bi bi-stars text-primary"></i> Trợ lý AI</h2>
                    <button class="btn btn-sm btn-outline-secondary" type="button" id="clear-ai-chat">Xóa cuộc trò chuyện</button>
                </div>
                <div class="card-body">
                    <div class="alert alert-light border mb-3" id="ai-gemini-status">Đang kiểm tra trạng thái Gemini...</div>
                    <div id="ai-chat-messages" class="d-grid gap-3 mb-3" aria-live="polite">
                        <p class="text-muted mb-0">Ví dụ: “Tôi cần làm gì khi muốn xin nghỉ phép?”</p>
                    </div>
                    <form id="ai-chat-form">
                        <label class="visually-hidden" for="ai-chat-input">Câu hỏi cho trợ lý AI</label>
                        <div class="input-group">
                            <textarea class="form-control" id="ai-chat-input" rows="2" maxlength="2000"
                                      placeholder="Nhập câu hỏi về chính sách hoặc quy trình..." required></textarea>
                            <button class="btn btn-primary px-4" type="submit" id="send-ai-chat" disabled>
                                <i class="bi bi-send"></i> Gửi
                            </button>
                        </div>
                        <small class="text-muted">Tối đa 2.000 ký tự. Không gửi thông tin cá nhân hay dữ liệu mật.</small>
                    </form>
                </div>
            </section>
            <?php if ($canViewAnalytics): ?>
            <div class="card border-0 shadow-sm mb-3" id="ai-consent-card">
                <div class="card-body d-flex flex-wrap align-items-center justify-content-between gap-3">
                    <div>
                        <h2 class="h6 mb-1">Đồng ý xử lý dữ liệu thống kê</h2>
                        <p class="text-muted small mb-0">Chỉ dữ liệu tổng hợp và đã loại PII được gửi đến Gemini.</p>
                    </div>
                    <button class="btn btn-outline-primary" type="button" id="toggle-ai-consent">Đang kiểm tra...</button>
                </div>
            </div>
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-body d-flex flex-wrap gap-2 align-items-end">
                    <div>
                        <label class="form-label" for="ai-month">Tháng</label>
                        <select class="form-select" id="ai-month">
                            <?php for ($month = 1; $month <= 12; $month++): ?>
                                <option value="<?= $month ?>" <?= $month === (int) date('n') ? 'selected' : '' ?>>Tháng <?= $month ?></option>
                            <?php endfor; ?>
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="ai-year">Năm</label>
                        <input class="form-control" id="ai-year" type="number" min="2020" max="2100" value="<?= (int) date('Y') ?>">
                    </div>
                    <div>
                        <label class="form-label" for="ai-department">Phòng ban</label>
                        <select class="form-select" id="ai-department">
                            <option value="">Tất cả trong phạm vi</option>
                        </select>
                    </div>
                    <button class="btn btn-primary" type="button" id="load-ai-analytics"><i class="bi bi-arrow-clockwise"></i> Tạo phân tích</button>
                </div>
            </div>
            <div class="row g-3 mb-3" id="ai-kpi-grid"></div>
            <div class="row g-3">
                <div class="col-lg-6"><div class="card border-0 shadow-sm"><div class="card-body"><h2 class="h6">Nhân viên theo phòng ban</h2><canvas id="aiDepartmentChart"></canvas></div></div></div>
                <div class="col-lg-6"><div class="card border-0 shadow-sm"><div class="card-body"><h2 class="h6">Chấm công</h2><canvas id="aiAttendanceChart"></canvas></div></div></div>
            </div>
            <div class="card border-0 shadow-sm mt-3">
                <div class="card-body">
                    <h2 class="h6">Nhận xét Gemini</h2>
                    <div id="ai-analysis" class="text-muted">Chưa có dữ liệu phân tích.</div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </main>
</div>
<script>
window.lumiCineAiConfig = {
    url: 'index.php?action=ai-api',
    csrfToken: <?= json_encode($csrfToken, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>
};
</script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js" defer></script>
<script src="assets/js/ai-dashboard.js?v=20261211" defer></script>
</body>
</html>
