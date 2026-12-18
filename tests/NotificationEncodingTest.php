<?php

require_once __DIR__ . '/../models/NotificationModel.php';

$notifications = NotificationModel::normalizeForDisplay([
    [
        'title' => 'YÃªu cáº§u tÄƒng ca cáº§n Ä‘Æ°á»£c xá»­ lÃ½',
        'message' => 'Hoàng Anh Tú Ä‘Ã£ gá»­i yÃªu cáº§u tÄƒng ca ngÃ y 18/11/2026, tá»« 17:00 Ä‘áº¿n 19:00. '
            . 'Tráº¡ng thÃ¡i: chá»' . "\xC2\x9D"
            . ' duyá»‡t. Vui lÃ²ng kiá»ƒm tra vÃ  xá»­ lÃ½.',
    ],
]);

if ($notifications[0]['title'] !== 'Yêu cầu tăng ca cần được xử lý') {
    throw new RuntimeException('Legacy notification title was not repaired.');
}
if (
    $notifications[0]['message']
    !== 'Hoàng Anh Tú đã gửi yêu cầu tăng ca ngày 18/11/2026, từ 17:00 đến 19:00. '
        . 'Trạng thái: chờ duyệt. Vui lòng kiểm tra và xử lý.'
) {
    throw new RuntimeException('Legacy notification message was not repaired or employee name changed.');
}

echo "Notification encoding tests passed.\n";
