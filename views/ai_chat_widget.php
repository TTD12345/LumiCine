<?php
if (empty($hasAiChat)) {
    return;
}

$aiChatEscape = static fn ($value): string => htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
?>
<div class="ai-chat-widget"
     id="ai-chat-widget"
     data-api-url="<?= $aiChatEscape('index.php?action=ai-api') ?>"
     data-csrf-token="<?= $aiChatEscape($csrfToken ?? '') ?>">
    <section class="ai-chat-panel" id="ai-chat-panel" role="dialog" aria-modal="false"
             aria-labelledby="ai-chat-title" hidden>
        <header class="ai-chat-header">
            <span class="ai-chat-avatar" aria-hidden="true"><i class="bi bi-stars"></i></span>
            <div class="ai-chat-heading">
                <strong id="ai-chat-title">Trợ lý AI nhân sự</strong>
                <span><i></i> Hỗ trợ trong phạm vi quyền của bạn</span>
            </div>
            <button class="ai-chat-icon-button" type="button" id="ai-chat-clear" aria-label="Xóa cuộc trò chuyện">
                <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>
            </button>
            <button class="ai-chat-icon-button" type="button" id="ai-chat-close" aria-label="Đóng trợ lý">
                <i class="bi bi-x-lg" aria-hidden="true"></i>
            </button>
        </header>

        <div class="ai-chat-privacy" id="ai-chat-privacy">
            <div>
                <strong>Quyền riêng tư</strong>
                <p>Câu hỏi chung có thể được gửi tới Gemini. Dữ liệu HRM được kiểm tra ở backend và không gửi cùng bản ghi cá nhân cho Gemini.</p>
            </div>
            <button type="button" id="ai-chat-consent" class="ai-chat-consent-button">Đang kiểm tra…</button>
        </div>
        <div class="ai-chat-status" id="ai-chat-status" role="status" aria-live="polite" hidden></div>

        <div class="ai-chat-messages" id="ai-chat-messages" aria-live="polite" aria-relevant="additions text">
            <article class="ai-chat-message ai-chat-message-assistant">
                <p>Xin chào! Mình có thể giúp tra cứu ca làm, chấm công, bảng công và đơn nghỉ phép/tăng ca theo quyền tài khoản.</p>
                <small>Thông tin tra cứu lấy từ dữ liệu hệ thống; chưa có kho tài liệu nội bộ được kết nối.</small>
            </article>
        </div>

        <div class="ai-chat-suggestions" aria-label="Câu hỏi gợi ý">
            <button type="button" data-ai-question="Hôm nay tôi làm ca nào?">Ca hôm nay</button>
            <button type="button" data-ai-question="Tôi đã chấm công hôm nay chưa?">Chấm công hôm nay</button>
            <button type="button" data-ai-question="Tôi có bao nhiêu phút đi muộn?">Phút đi muộn</button>
            <button type="button" data-ai-question="Tôi còn bao nhiêu ngày phép?">Ngày phép còn lại</button>
            <button type="button" data-ai-question="Hướng dẫn tôi đăng ký tăng ca.">Đăng ký tăng ca</button>
            <button type="button" data-ai-question="Làm thế nào để xem lịch sử chấm công?">Lịch sử chấm công</button>
        </div>

        <form class="ai-chat-form" id="ai-chat-form">
            <label class="visually-hidden" for="ai-chat-input">Nhập câu hỏi cho trợ lý AI</label>
            <textarea id="ai-chat-input" rows="1" maxlength="2000"
                      placeholder="Nhập câu hỏi…" autocomplete="off"></textarea>
            <button type="submit" id="ai-chat-send" aria-label="Gửi câu hỏi" disabled>
                <i class="bi bi-send-fill" aria-hidden="true"></i>
            </button>
        </form>
        <p class="ai-chat-footnote">Không gửi mật khẩu, mã định danh hoặc thông tin nhạy cảm.</p>
    </section>

    <button class="ai-chat-launcher" id="ai-chat-launcher" type="button"
            aria-label="Mở Trợ lý AI nhân sự" aria-expanded="false" aria-controls="ai-chat-panel">
        <i class="bi bi-stars ai-chat-launcher-open" aria-hidden="true"></i>
        <i class="bi bi-x-lg ai-chat-launcher-close" aria-hidden="true"></i>
        <span>Trợ lý AI</span>
    </button>
</div>
<script src="assets/js/ai-chatbox.js?v=20261213" defer></script>
