# LumiCine HRM

LumiCine dùng MySQL làm nguồn dữ liệu cho hồ sơ nhân viên, phân ca, chấm công, tăng ca và báo cáo. Người dùng phải đăng nhập; giao diện và API sử dụng permission cùng phạm vi dữ liệu từ RBAC để quyết định chức năng được phép.

## Cấu trúc thư mục

```text
LumiCine/
├── assets/
│   ├── css/
│   │   ├── employee.css
│   │   ├── hrm.css
│   │   ├── auth.css
│   │   └── overtime.css
│   ├── js/
│   │   ├── employee.js
│   │   ├── attendance.js
│   │   └── overtime.js
│   └── uploads/
├── configs/
├── controllers/
├── database/
│   └── schema.sql
├── models/
├── routes/
├── scripts/
├── views/
│   ├── admin.php
│   ├── login.php
│   └── main.php
├── index.php
├── admin.php
└── package.json
```

## Trợ lý AI

Người có quyền `ai.chat.use` có thể trò chuyện với Gemini tại `index.php?action=ai-dashboard`. Người dùng cần đồng ý trước khi câu hỏi được gửi đi; nội dung hội thoại chỉ giữ trên trang hiện tại và nhật ký lưu mã băm câu hỏi, không lưu nguyên văn. Không nhập dữ liệu cá nhân hoặc nhạy cảm. Chatbot không truy cập hồ sơ HRM; phân tích tổng hợp vẫn yêu cầu quyền và consent riêng.

Đặt `GEMINI_API_KEY` trong môi trường chạy PHP để bật trả lời từ Gemini. Nếu chưa cấu hình, API trả trạng thái lỗi nhà cung cấp thay vì giả lập câu trả lời.

## Cấu hình database hiện có

Ứng dụng mặc định kết nối MySQL `data_employments` trên `localhost:3306` bằng user `root` không mật khẩu, phù hợp cấu hình Laragon hiện tại. Có thể cấu hình lại bằng các biến môi trường `LUMICINE_DB_NAME`, `LUMICINE_DB_HOST`, `LUMICINE_DB_PORT`, `LUMICINE_DB_USERNAME` và `LUMICINE_DB_PASSWORD`. PHP cần bật extension `PDO_MYSQL`.

Không import `database/schema.sql` vào database đang có dữ liệu. Trước khi chạy phiên bản này, sao lưu database rồi áp dụng migration bổ sung (không xóa hoặc sửa nội dung các bản ghi hiện có):

```powershell
Get-Content -Raw .\database\migrations\2026-11-21-add-workforce-storage.sql |
    & 'D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe' --host=localhost --port=3306 --user=root data_employments
Get-Content -Raw .\database\migrations\2026-11-21-add-payroll-settings.sql |
    & 'D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe' --host=localhost --port=3306 --user=root data_employments
Get-Content -Raw .\database\migrations\2026-11-23-add-password-change-required.sql |
    & 'D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe' --host=localhost --port=3306 --user=root data_employments
Get-Content -Raw .\database\migrations\2026-11-24-add-face-attendance.sql |
    & 'D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe' --host=localhost --port=3306 --user=root data_employments
Get-Content -Raw .\database\migrations\2026-11-24-create-auto-schedule-rules.sql |
    & 'D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe' --host=localhost --port=3306 --user=root data_employments
Get-Content -Raw .\database\migrations\2026-11-28-create-lumicine-notifications.sql |
    & 'D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe' --host=localhost --port=3306 --user=root data_employments
Get-Content -Raw .\database\migrations\2026-11-24-add-schedule-rule-management.sql |
    & 'D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe' --host=localhost --port=3306 --user=root data_employments
Get-Content -Raw .\database\migrations\2026-12-01-add-rbac-and-hrm-modules.sql |
    & 'D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe' --host=localhost --port=3306 --user=root data_employments
Get-Content -Raw .\database\migrations\2026-12-01-enforce-rbac.sql |
    & 'D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe' --host=localhost --port=3306 --user=root data_employments
Get-Content -Raw .\database\migrations\2026-12-02-align-rbac-workflows.sql |
    & 'D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe' --host=localhost --port=3306 --user=root data_employments
Get-Content -Raw .\database\migrations\2026-12-04-expand-notification-center.sql |
    & 'D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe' --host=localhost --port=3306 --user=root data_employments
Get-Content -Raw .\database\migrations\2026-12-08-repair-notification-url.sql |
    & 'D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe' --host=localhost --port=3306 --user=root data_employments
Get-Content -Raw .\database\migrations\2026-12-07-add-employee-account-profile-fields.sql |
    & 'D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe' --host=localhost --port=3306 --user=root data_employments
Get-Content -Raw .\database\migrations\2026-12-07-add-employee-phone-to-users.sql |
    & 'D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe' --host=localhost --port=3306 --user=root data_employments
Get-Content -Raw .\database\migrations\2026-12-07-merge-employee-profile-into-users.sql |
    & 'D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe' --host=localhost --port=3306 --user=root data_employments
Get-Content -Raw .\database\migrations\2026-12-09-enable-multiple-user-roles.sql |
    & 'D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe' --host=localhost --port=3306 --user=root data_employments
Get-Content -Raw .\database\migrations\2026-12-10-create-account-approval-activation.sql |
    & 'D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe' --host=localhost --port=3306 --user=root data_employments
```

Để triển khai quy trình Part-time demo trên database đã đổi tên bảng sang tiếng Việt,
chạy các migration sau theo thứ tự:

```powershell
Get-Content -Raw .\database\migrations\2026-12-19-add-part-time-and-personal-fields.sql |
    & 'D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe' --host=localhost --port=3306 --user=root data_employments
Get-Content -Raw .\database\migrations\2026-12-19-create-part-time-demo-employees.sql |
    & 'D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe' --host=localhost --port=3306 --user=root data_employments
Get-Content -Raw .\database\migrations\2026-12-19-add-part-time-contract-payroll-fields.sql |
    & 'D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe' --host=localhost --port=3306 --user=root data_employments
Get-Content -Raw .\database\migrations\2026-12-19-create-part-time-demo-workflow.sql |
    & 'D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe' --host=localhost --port=3306 --user=root data_employments
Get-Content -Raw .\database\migrations\2026-12-19-create-schedule-proposals.sql |
    & 'D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe' --host=localhost --port=3306 --user=root data_employments
```

Để bật cơ chế bảo vệ thay đổi vai trò Multi-Role RBAC, chạy migration:

```powershell
Get-Content -Raw .\database\migrations\2026-12-19-create-role-change-proposals.sql |
    & 'D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe' --host=localhost --port=3306 --user=root data_employments
```

HR lập đề xuất vai trò, Giám đốc phê duyệt thay đổi nhân viên/HR, Chủ tịch phê duyệt
thay đổi Giám đốc hoặc Chủ tịch khác. Hệ thống chặn tự phê duyệt, kiểm tra lại quyền
của người duyệt và không cho xóa vai trò quản trị cuối cùng.

Các bảng đề xuất do các phần triển khai gần đây tạo được đổi sang tên tiếng Việt bằng migration:

```powershell
Get-Content -Raw .\database\migrations\2026-12-19-rename-written-proposal-tables-vietnamese.sql |
    & 'D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe' --host=localhost --port=3306 --user=root data_employments
```

Migration chỉ đổi tên bảng, giữ nguyên dữ liệu, khóa ngoại và có thể chạy lại an toàn.

Các migration dữ liệu Part-time dùng `INSERT IGNORE` và không tạo tài khoản đăng nhập.
Sao lưu database trước khi chạy.

Nếu database đã chạy migration đổi tên bảng sang tiếng Việt (`2026-12-15-rename-tables-vietnamese.sql`)
nhưng chưa có bảng đề xuất tài khoản, hãy chạy migration tương thích sau:

```powershell
Get-Content -Raw .\database\migrations\2026-12-19-create-account-approval-activation-vietnamese.sql |
    & 'D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe' --host=localhost --port=3306 --user=root data_employments
```

Migration ngày 07/12/2026 bổ sung email công việc, giới tính, địa chỉ, CCCD và số điện thoại khẩn cấp vào `lumicine_users`. Hồ sơ chi tiết lấy thông tin tài khoản qua `lumicine_users.employee_id`; HR và giám đốc được cấp `employees.sensitive.view`, còn người dùng chỉ được xem dữ liệu nhạy cảm của tài khoản gắn với chính hồ sơ mình. HR/giám đốc có thể nhập và lưu dữ liệu ở tab **Cá nhân** trong hồ sơ chi tiết; thao tác yêu cầu quyền `employees.manage` cùng `employees.sensitive.view`. Các trường mới để `NULL` cho dữ liệu cũ; nhân viên cần được liên kết với tài khoản để lưu vào `lumicine_users`.

Migration `2026-12-07-add-employee-phone-to-users.sql` thêm `lumicine_users.phone` và sao chép số điện thoại hiện có từ `lumicine_employee_profiles.phone` cho các tài khoản đã liên kết.

Migration `2026-12-07-merge-employee-profile-into-users.sql` chuyển ngày sinh, email cá nhân, ngày vào làm và ảnh đại diện sang `lumicine_users`, rồi gỡ bảng `lumicine_employee_profiles` khi mọi hồ sơ đều đã được liên kết. Nếu còn hồ sơ chưa liên kết, migration giữ lại bảng cũ để tránh mất dữ liệu; cần liên kết hoặc xử lý các hồ sơ đó trước khi gỡ bảng thủ công. Sau khi gộp, thông tin profile và tài khoản được lưu chung trong `lumicine_users`.

Các migration thêm `lumicine_users.employee_code`, `phan_ca.dia_diem`, bảng lịch nghỉ `lumicine_holidays` và cấu hình `lumicine_settings` (mặc định ngày bắt đầu kỳ lương là 10). Migration mật khẩu đánh dấu các tài khoản nhân viên hiện có cần đổi mật khẩu một lần; chạy lại migration không đặt lại trạng thái này. Nếu MySQL không nằm ở đường dẫn trên, dùng đường dẫn `mysql.exe` tương ứng với cài đặt của bạn.

Khi nâng cấp luồng tăng ca, chạy thêm migration riêng để cho phép đơn tăng ca lưu trước khi có phân ca:

```powershell
Get-Content -Raw .\database\migrations\2026-11-21-add-overtime-employee-link.sql |
    & 'D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe' --host=localhost --port=3306 --user=root data_employments
```

Tại **Quản lý nhân viên**, nhấn vào mã nhân viên trong danh sách để xem hồ sơ chi tiết. Tài khoản đăng nhập được liên kết với hồ sơ qua `lumicine_users.employee_code`; mã nhân viên có thể được liên kết cho tài khoản nhân viên hoặc tài khoản quản trị (HR, kế toán, chủ tịch) để tài khoản đó cũng chấm công theo hồ sơ của mình. Mỗi mã nhân viên chỉ được dùng cho một tài khoản; ứng dụng không tự ghép theo tên. Với tài khoản đã tồn tại, có thể cập nhật liên kết trực tiếp bằng SQL:

```sql
UPDATE lumicine_users
SET employee_code = 'MA_NHAN_VIEN'
WHERE username = 'TEN_TAI_KHOAN';
```

Tài khoản nhân viên chưa được liên kết sẽ không thể xem/chấm công cho hồ sơ của người khác; trang sẽ hướng dẫn quản trị viên bổ sung mapping.
Sau khi cập nhật `employee_code`, đăng xuất và đăng nhập lại để phiên làm việc nhận mapping mới.

## Trung tâm thông báo

Thông báo được lưu theo `lumicine_users.id` trong bảng `lumicine_notifications`; không dùng `nhan_vien.id` làm ID người nhận. Migration ngày 04/12/2026 bổ sung URL nghiệp vụ, tham chiếu bản ghi và index lọc cho bảng thông báo hiện có, đồng thời cấp `notifications.self` cho các role đã khai báo. Chạy migration này sau khi đã tạo bảng thông báo và hoàn tất các migration RBAC; migration có thể chạy lại an toàn. Migration `2026-12-08-repair-notification-url.sql` chỉ bổ sung riêng cột `url` khi thiếu, dùng để sửa database nếu cần khôi phục cột đó mà không chạy lại các phần còn lại.

Chuông tải tổng số thông báo chưa đọc từ API mỗi 12 giây và lấy tối đa 5 bản tin khi mở. Trang `index.php?action=notifications` hỗ trợ lọc loại/trạng thái, tìm kiếm, phân trang, đánh dấu đã đọc và xóa. Các thao tác ghi dùng CSRF hiện có và chỉ truy vấn bản ghi thuộc tài khoản đang đăng nhập. Phân ca thủ công/tự động và thay đổi trạng thái tăng ca tạo thông báo trong luồng transaction tương ứng; lỗi ghi thông báo được ghi server log, không biến thao tác nghiệp vụ thành thất bại.

Kiểm tra trên localhost sau khi chạy migration và đăng nhập bằng hai tài khoản đã liên kết quyền:

1. Phân ca thủ công hoặc xác nhận lịch tự động: chỉ tài khoản nhân viên được phân ca nhận một thông báo có ngày, giờ và liên kết lịch.
2. Tạo ca thất bại (ví dụ ca trùng hoặc nhân viên không hợp lệ): không có thông báo mới.
3. Gửi đơn tăng ca: người có quyền `overtime.receive` trong phạm vi nhân viên nhận thông báo chờ xử lý; chuyển bước sẽ thông báo người có quyền ở bước kế tiếp.
4. Gửi đơn nghỉ phép mới: trưởng phòng thuộc phạm vi phòng ban của nhân viên nhận thông báo để xác nhận; sau đó đơn chuyển đến bước phê duyệt cuối.
5. Duyệt/từ chối đến bước cuối: nhân viên gửi đơn nhận thông báo kết quả.
6. Nhấn chuông, mở một thông báo, đánh dấu tất cả đã đọc và xóa một thông báo: badge/danh sách cập nhật; thao tác tải lại hoặc polling không phát sinh bản tin mới.
7. Đăng nhập bằng tài khoản thứ hai: danh sách và badge chỉ phản ánh thông báo của tài khoản đó; thử gửi API ID thông báo thuộc tài khoản khác phải trả 404.

## RBAC và kiểm tra API

`database/migrations/2026-12-01-enforce-rbac.sql` đặt permission matrix cơ sở. Sau đó chạy `database/migrations/2026-12-02-align-rbac-workflows.sql` để áp dụng ma trận nghiệp vụ mới và thêm trạng thái/audit cho các bước duyệt. Chạy tiếp `database/migrations/2026-12-02-separate-personal-and-management-areas.sql` để cấp các permission cá nhân hiện có cho mọi role trừ Chủ tịch, rồi chạy `database/migrations/2026-12-09-enable-multiple-user-roles.sql` sau khi các migration RBAC trước đó hoàn tất. Migration này bảo toàn role hiện tại và bổ sung unique cặp `(user_id, role_id)`. Cuối cùng chạy `database/migrations/2026-12-10-create-account-approval-activation.sql` để cấp quyền đề xuất/phê duyệt và tạo bảng đề xuất/lịch sử/kích hoạt; migration không xóa role hay phân công hiện có. Sao lưu database trước khi chạy.

Các role hiện có: `chairman`, `deputy_chairman`, `director`, `deputy_director`, `department_head`, `department_deputy`, `hr`, `accountant`, `employee`. `lumicine_user_roles` là nguồn các role được gán và permission của tài khoản được tổng hợp từ tất cả role đang hoạt động. `lumicine_users.role` tiếp tục lưu role chính để xác định phạm vi dữ liệu; role phụ không tự mở rộng phạm vi phòng ban/toàn công ty. Khi gán nhiều role, giao diện yêu cầu chọn role chính một cách tường minh. API kiểm tra permission và scope ở backend; các luồng duyệt vẫn kiểm tra quyền, phạm vi và chặn người duyệt xử lý đơn của chính mình.

Giao diện tách thành Trang Nhân viên cá nhân và các module quản lý. Các mục cá nhân chỉ truy cập dữ liệu gắn với hồ sơ của chính người dùng; quyền xem/quản lý phòng ban được áp dụng tại các route `/admin-*` tương ứng. Trang chủ đăng nhập được chọn theo permission thực tế và chỉ mở Trang Nhân viên khi tài khoản có hồ sơ nhân viên được liên kết. Chủ tịch không được cấp các permission self-service ở migration giao diện cá nhân và chỉ vào khu vực quản lý theo permission được cấp. Tài khoản hệ thống không gắn hồ sơ nhân viên vẫn dùng khu vực quản lý, không được tự tạo hoặc nhận dữ liệu cá nhân thay cho nhân viên.

Ma trận nghiệp vụ được thực thi bằng permission kết hợp phạm vi dữ liệu:

| Chức năng | HR | Kế toán | Trưởng phòng | Phó Giám đốc | Giám đốc | Chủ tịch |
|---|---|---|---|---|---|---|
| Quản lý nhân viên | Quản lý toàn công ty | Không | Quản lý phòng mình | Quản lý phòng/khối được giao | Quản lý toàn công ty | Chỉ xem |
| Quản lý phòng ban | Quản lý | Không | Chỉ xem | Chỉ xem | Quản lý | Chỉ xem |
| Phân ca | Toàn công ty | Không | Phòng mình | Phòng/khối được giao | Toàn công ty | Không |
| Chấm công | Xem/quản lý | Chỉ xem | Phòng mình | Phòng/khối được giao | Toàn công ty | Báo cáo |
| Nghỉ phép | Không nhận đơn mới ở bước đầu | Không | Xác nhận trong phòng mình | Phê duyệt nếu được cấp quyền | Phê duyệt cuối | Không |
| Tăng ca | Tiếp nhận | Tính tiền | Xác nhận | Phê duyệt nếu được cấp quyền | Phê duyệt | Không |
| Bảng lương | Dữ liệu nhân sự | Quản lý/tính | Không | Chỉ xem nếu được cấp quyền | Xem/phê duyệt | Báo cáo |
| Tuyển dụng | Quản lý | Không | Đề xuất | Xem xét trong phạm vi | Phê duyệt | Giám sát |
| Báo cáo | Nhân sự | Tài chính | Phòng mình | Khối được giao | Toàn công ty | Tổng hợp |

Trưởng phòng mặc định theo phòng mình; phó phòng mặc định chỉ xem và cần được cấp riêng `shift.assign` để phân ca. Phó giám đốc có quyền quản lý nhân viên và phân ca nhưng luôn bị giới hạn vào phạm vi phòng/khối được giao; xem chấm công bị giới hạn cùng phạm vi, còn quyền phê duyệt nghỉ/tăng ca hoặc xem lương cần permission cấp riêng. HR và giám đốc có phạm vi công ty. Chủ tịch chỉ xem báo cáo/giám sát, không có quyền xem dữ liệu chấm công gốc hoặc duyệt nghỉ/tăng ca. Kế toán quản lý/tính bảng lương nhưng không khóa bảng lương hoặc sửa dữ liệu chấm công gốc. Một quyền `deny` theo người dùng luôn ghi đè quyền được cấp bởi role.

Đơn nghỉ phép mới bắt đầu trực tiếp ở bước trưởng phòng xác nhận (`department_confirmation`), rồi chuyển đến bước phê duyệt cuối. Các đơn đã gửi trước khi thay đổi và còn ở bước `hr_intake` không bị tự động đổi trạng thái.

Quản lý phạm vi dùng API `management-scopes`; cấp hoặc từ chối quyền bổ sung dùng `user-permissions` (cần `scopes.manage` hoặc `permissions.manage` tương ứng). Không cấp quyền sửa `lumicine_user_roles`/`lumicine_user_permissions` cho tài khoản ngoài quản trị được ủy quyền.

Đơn nghỉ phép và tăng ca đi theo bước `HR tiếp nhận → Trưởng phòng xác nhận → Giám đốc phê duyệt`; Phó Giám đốc chỉ được phê duyệt khi có grant riêng và phạm vi tương ứng. Mỗi bước được kiểm tra ở API, ghi vào `lumicine_workflow_events` trong transaction, và người gửi không thể tự xử lý đơn. Tuyển dụng đi theo `Trưởng phòng đề xuất → Phó Giám đốc xem xét theo phạm vi → Giám đốc phê duyệt`; HR quản lý vị trí đã mở và hồ sơ ứng viên, Chủ tịch chỉ xem danh sách giám sát. Không cho phép client tự đặt trạng thái đề xuất hoặc chuyển thẳng sang `open`.

Chạy các kiểm tra tự động:

```powershell
php tests\RbacApiPermissionTest.php
php tests\WorkScheduleTest.php
php tests\SchedulePlanningEngineTest.php
```

`RbacApiPermissionTest.php` kiểm tra HTTP 403 khi thiếu quyền và khi user bị deny; để kiểm tra các dữ liệu/phạm vi thực tế, dùng database đã migrate và các tài khoản/nhân viên thuộc những phòng ban khác nhau.

Kiểm thử RBAC tự động:

```powershell
php tests\RbacPermissionMatrixTest.php
php tests\RbacApiPermissionTest.php
php tests\RbacMultiRoleTest.php
php tests\AccountApprovalWorkflowTest.php
php tests\WorkScheduleTest.php
php tests\SchedulePlanningEngineTest.php
```

Các test này xác nhận ma trận của chín role, kết quả HTTP `200`/`403`, quyền grant/deny, giới hạn resource theo employee/department scope và dữ liệu trả về. `RbacMultiRoleTest.php` kiểm tra hợp đồng migration, tổng hợp role/quyền và giao diện chọn nhiều role. Test API dùng test double nên không thay thế integration test với MySQL đã chạy migrations.

`tests/RbacSalaryLockMySqlIntegrationTest.php` chạy API, `AuthorizationModel` và `HrmModulesModel` thật trên MySQL test cô lập được chọn bằng biến môi trường. Test áp dụng migration nhiều role và kiểm tra unique cặp, bỏ unique riêng, backfill/giữ role hiện có, tổng hợp quyền nhưng không nới scope, cùng với chặn tự khóa, chặn chỉnh sửa/xóa/mở khóa trái phép, transaction đã commit, `SELECT ... FOR UPDATE` và các request khóa đồng thời. Runner yêu cầu `LUMICINE_TEST_MYSQL_CONFIRM=YES` và xác minh database test khác database ứng dụng; `LUMICINE_TEST_MYSQL_RESET=YES` chỉ được dùng để tạo lại database test đã xác nhận.

Chạy salary-lock integration trên MySQL test cô lập:

```powershell
$env:LUMICINE_TEST_MYSQL_CONFIRM="YES"
$env:LUMICINE_TEST_MYSQL_HOST="127.0.0.1"
$env:LUMICINE_TEST_MYSQL_PORT="3306"
$env:LUMICINE_TEST_MYSQL_DATABASE="lumicine_rbac_salary_test"
$env:LUMICINE_TEST_MYSQL_USERNAME="root"
$env:LUMICINE_TEST_MYSQL_PASSWORD=""
php tests\RbacSalaryLockMySqlIntegrationTest.php
```

Database test bắt buộc có tên chứa `_test`/`test_` và phải khác `LUMICINE_DB_NAME` hoặc database ứng dụng mặc định. Test không dùng `LUMICINE_DB_*` của ứng dụng; quá trình con của test được ánh xạ sang database test đã xác nhận.

API lương và báo cáo được tách quyền:

- `GET index.php?action=api&resource=salary-export` yêu cầu đồng thời `salary.view` và `salary.export`; query giới hạn theo employee/department scope.
- `GET index.php?action=api&resource=payroll-report` yêu cầu đồng thời `reports.view` và `reports.payroll.view`; báo cáo chỉ tổng hợp phiếu `locked`/`paid` và scope được áp ngay trong SQL.
- `report`, `report-dashboard` và `report-export` chỉ chứa dữ liệu nhân sự/chấm công/tăng ca, yêu cầu `reports.view` và không trả tổng lương.
- `GET index.php?action=api&resource=positions` yêu cầu `positions.view` và giới hạn danh mục chức vụ theo scope. Khi thêm/sửa nhân viên, thay đổi chức vụ còn yêu cầu `positions.manage`.
- `GET recruitment` yêu cầu `recruitment.view`; gửi đề xuất, xem xét và phê duyệt dùng lần lượt `recruitment.propose`, `recruitment.review`, `recruitment.approve` cùng scope phòng ban. HR dùng `recruitment.manage` để quản lý ứng viên/đóng vị trí; dữ liệu ứng viên không cấp cho quyền chỉ xem tuyển dụng. API không nhận trạng thái tùy ý từ client.
- Các API còn lại hỗ trợ `GET` và `POST`; `PUT`, `PATCH`, `DELETE` trả `405` thay vì thực hiện nghiệp vụ không được triển khai.

Các bảng nghiệp vụ hiện có được dùng trực tiếp:

- Nhân viên và phòng ban: `nhan_vien`, `phong_ban`.
- Ca làm và phân ca: `ca_lam_viec`, `phan_ca`.
- Giờ vào/ra và tổng hợp: `cham_cong`, `tong_hop_cong`.
- Đơn tăng ca: `tang_ca`.
- Ngày nghỉ/làm bù do quản trị viên bổ sung: `lumicine_holidays`.

Lịch sử chấm công, đơn tăng ca và phân ca hiện có được giữ nguyên. Hệ thống không đọc hoặc ghi vào bảng `lumicine_attendance` trong `schema.sql`; chấm công dùng bảng hiện hữu `cham_cong`. Các bảng hợp đồng, đơn nghỉ phép, tuyển dụng, bảng lương và quyền RBAC được tạo bởi migrations tương ứng; báo cáo chỉ có dữ liệu sau khi migrations đã chạy và nghiệp vụ đã phát sinh bản ghi. Báo cáo quỹ lương không lấy dữ liệu nháp.

## Tạo tài khoản đăng nhập

Tạo password hash trên máy chủ cục bộ bằng PHP CLI (thay chuỗi mẫu bằng mật khẩu do bạn chọn), sau đó chèn tài khoản vào MySQL. Không lưu mật khẩu rõ vào database hoặc mã nguồn:

```powershell
php -r "echo password_hash('THAY_BANG_MAT_KHAU_MOI', PASSWORD_DEFAULT), PHP_EOL;"
```

Chép hash vừa tạo vào `password_hash` trong câu lệnh sau và chọn đúng vai trò:

```sql
INSERT INTO lumicine_users (username, display_name, password_hash, role)
VALUES ('lananh', 'Lan Anh', '<HASH_VUA_TAO>', 'hr');
```

Vai trò hợp lệ: `employee`, `accountant`, `hr`, `chairman`, `deputy_chairman`, `director`, `deputy_director`, `department_head`, `department_deputy`. Quyền vào từng khu vực dựa trên permission, không dựa riêng vào tên role; phạm vi quản lý của phó giám đốc/phó phòng cần được gán phù hợp. Để khóa tài khoản, đặt `is_active = 0`.

## Chạy bằng PHP tích hợp

Mở PowerShell trong thư mục dự án `LumiCine` và chạy:

```powershell
php -S 127.0.0.1:8000
```

Sau đó mở `http://127.0.0.1:8000/` để vào trang nhân viên hoặc `http://127.0.0.1:8000/admin.php` để vào trang quản trị. Cả hai yêu cầu đăng nhập; đường dẫn cũ `?action=admin` vẫn được bảo vệ quyền như trang quản trị. Nếu dùng `npm run dev`, `scripts/dev.ps1` sẽ tự nạp `php_pdo_mysql.dll` từ thư mục extension của PHP nếu driver chưa được bật.

## Dữ liệu nghiệp vụ

Trang nhân viên và quản trị đọc/ghi dữ liệu qua PHP/MySQL; trình duyệt không còn lưu dữ liệu nghiệp vụ trong `localStorage`.

- Quản trị viên phân ca cho nhân viên trong `phan_ca`; ca được lưu theo ngày và liên kết với `ca_lam_viec`. Có thể sửa/hủy ca khi chưa phát sinh chấm công hoặc tăng ca.
- Tự động phân ca dùng quy tắc theo ca và phòng ban trong `lumicine_schedule_requirements`; danh sách chức vụ cho phép được lưu riêng. Hệ thống chỉ tạo bản xem trước, giữ nguyên các ca đã có và chỉ lấp đến số lượng tối thiểu. Quản trị viên có thể đổi hoặc bỏ nhân viên trong bản xem trước; máy chủ kiểm tra lại lịch, nghỉ phép đã duyệt, chức vụ, phòng ban, giờ làm và sức chứa trong transaction trước khi xác nhận lưu.
- **Danh mục quy tắc phân ca** hiển thị 12 mã QT, tìm kiếm/lọc/phân trang và trạng thái cấu hình. Các quy tắc bắt buộc không thể tắt; cấu hình ca/phòng ban được ngừng áp dụng theo trạng thái để giữ lại lịch sử. Có thể bật/tắt và sắp thứ tự các tiêu chí ưu tiên được hỗ trợ.
- Giới hạn tối đa giờ/ngày, giờ/tuần, nghỉ giữa ca và số ca đêm liên tiếp được thiết lập trong **Tự động phân ca**. Migration khởi tạo các giới hạn giờ/ca đêm ở trạng thái chưa áp dụng; chỉ các giới hạn quản trị viên cấu hình mới được dùng. QT012 ưu tiên người có ít ca đêm liên tiếp và, khi bật, chặn vượt số ca đêm tối đa. Nghỉ phép lấy từ `lumicine_leave_requests` với trạng thái đã duyệt. Database hiện chưa có chức năng lưu nguyện vọng ca/ngày không thể làm, nên QT011 được hiển thị là chưa khả dụng và không tác động đến kết quả.
- **Quản lý phân ca** hỗ trợ xem lịch theo ngày, tuần hoặc tháng; lọc theo phòng ban, nhân viên và ca (kể cả loại ca đã ngừng hoạt động); lịch cá nhân hiển thị mã nhân viên, thứ trong tuần, tổng số ca và tổng giờ dự kiến sau khi trừ thời gian nghỉ giữa ca đã cấu hình.
- Khi quản lý phân ca, cập nhật/hủy ca hoặc duyệt/từ chối đơn nghỉ phép và tăng ca, nhân viên có tài khoản liên kết sẽ nhận thông báo trong `lumicine_notifications`. Chuông số trên các trang nhân viên cập nhật định kỳ; mở trang Thông báo sẽ đánh dấu các thông báo đã đọc.
- Khi lưu hoặc sửa ca, máy chủ khóa hồ sơ nhân viên trong transaction và kiểm tra lịch `DA_PHAN` của ngày liền trước, ngày được chọn và ngày liền sau; ca qua đêm, lịch bị sửa và thời gian nghỉ tối thiểu đã cấu hình đều được xử lý. Lịch tự động tiếp tục kiểm tra lịch hiện hữu và các lịch vừa thêm trong cùng transaction; lịch `HUY` không được tính là ca đang có hiệu lực.
- Tại **Quản lý nhân viên**, quản trị viên có thể thêm/sửa hồ sơ nhân viên, phân phòng ban, ngừng hoạt động hoặc kích hoạt lại hồ sơ, đồng thời thêm/sửa/xóa phòng ban. Ngừng hoạt động là khóa mềm để giữ lịch sử phân ca và chấm công; phòng ban đang được gán cho nhân viên không thể xóa. Khi đổi mã nhân viên đã liên kết với tài khoản, mapping được cập nhật cùng giao dịch.
- Tại **Quản lý tài khoản**, HR lập bản nháp hoặc gửi đề xuất tạo/sửa tên đăng nhập, liên kết nhân viên và gán nhiều role; `user_roles` và liên kết tài khoản chỉ được cập nhật khi Giám đốc phê duyệt. Endpoint liên kết trực tiếp chỉ cho phép xem, không cho ghi ngoài quy trình đề xuất. Đề xuất lưu trạng thái, người tạo, người xử lý, thời điểm và ảnh chụp nội dung qua các bước. Tài khoản mới chỉ được tạo ở trạng thái chưa kích hoạt sau khi duyệt.
- Khi duyệt tài khoản mới, chỉ Giám đốc nhận liên kết kích hoạt dùng một lần, hết hạn sau 48 giờ; database chỉ lưu SHA-256 của token. Giám đốc có thể cấp lại liên kết nếu hết hạn. Nhân viên tự đặt mật khẩu qua liên kết; máy chủ lưu `password_hash` rồi mới kích hoạt đăng nhập. Biểu mẫu quản lý tài khoản không nhận mật khẩu; sửa tên đăng nhập/role không thay đổi mật khẩu hiện tại.
- Nhân viên có thể đổi mật khẩu trong **Hồ sơ cá nhân** bằng cách xác nhận mật khẩu hiện tại. Các tài khoản hiện hữu tiếp tục dùng cơ chế đổi mật khẩu và nhắc đổi hiện tại; luồng kích hoạt chỉ áp dụng cho tài khoản mới tạo qua đề xuất được duyệt.
- Nhân viên chỉ xem lịch của mã nhân viên được liên kết với tài khoản.
- Chấm công chỉ được ghi nhận trong ngày hiện tại khi nhân viên có phân ca. Thời gian lấy từ máy chủ; dữ liệu vào/ra được ghi vào `cham_cong`.
- Chấm công khuôn mặt yêu cầu đăng ký ba descriptor (nhìn thẳng và xoay hai bên) trước lần chấm công đầu tiên; xác thực quét tự động và so khớp với các góc đã đăng ký. Descriptor được lưu trong `lumicine_face_profiles`; ứng dụng không lưu ảnh khuôn mặt riêng. Trình duyệt cần truy cập camera qua `localhost` hoặc HTTPS, và mô hình nhận diện được tải từ CDN.
- Đơn tăng ca được liên kết với bản ghi `cham_cong`, lưu trong `tang_ca`; quản trị viên duyệt hoặc từ chối trực tiếp trên database.
- Ngày bắt đầu kỳ lương có thể thay đổi trong **Cài đặt**; bảng tổng hợp công và lịch chi tiết áp dụng từ ngày này đến trước ngày bắt đầu kỳ tiếp theo. Nếu tháng thiếu ngày đã chọn, hệ thống dùng ngày cuối tháng.
- Nhân viên gửi đơn tăng ca trước, đơn được lưu trong `tang_ca` với hồ sơ nhân viên và chưa cần phân ca. Khi quản trị viên duyệt, hệ thống tự tạo ca tăng ca, phân ca và bản ghi `cham_cong`; đơn bị từ chối thì không tạo phân ca.
- Thời gian tăng ca chỉ được đăng ký ngoài giờ hành chính 08:00–17:00. Đơn có bất kỳ phần nào trùng khoảng 08:00–17:00 sẽ bị từ chối ở máy chủ.
- Báo cáo đọc dữ liệu phân ca, chấm công và tăng ca đã duyệt theo tháng.
- Ngày nghỉ/làm bù tùy chỉnh lưu trong `lumicine_holidays` và được dùng chung giữa các tài khoản quản trị. Lịch Nager.Date vẫn là nguồn tham khảo bên ngoài.
- Xuất báo cáo Excel tương thích định dạng `.xls`, có màu phân biệt các nhóm dữ liệu, và in báo cáo.

Phân quyền thao tác database được xác thực ở máy chủ; các thao tác ghi dùng CSRF token. Trước khi sử dụng thật, hãy kiểm tra mapping tài khoản và sao lưu database định kỳ.

## Không gian nhân viên

Trang Employee có tổng quan cá nhân, chấm công, bảng công theo tháng, đơn nghỉ phép/tăng ca, danh sách đơn, thông báo và hồ sơ. Bảng công và thông báo chỉ lấy dữ liệu theo hồ sơ đã liên kết với tài khoản; tăng ca chỉ cộng khi đơn có trạng thái đã duyệt. Ngày đã phân ca nhưng thiếu giờ vào được ghi nhận là thiếu chấm công hoặc nghỉ không phép theo dữ liệu nghỉ phép đã duyệt; hệ thống không tự áp dụng quy tắc trừ công.

Ứng dụng tự tạo bảng hồ sơ cá nhân khi kết nối database lần đầu. Nếu tài khoản database không có quyền `CREATE TABLE`, hãy áp dụng migration sau trước khi mở trang tổng quan hoặc hồ sơ:

```powershell
Get-Content -Raw .\database\migrations\2026-11-23-create-employee-profiles.sql |
    & 'D:\laragon\bin\mysql\mysql-8.0.30-winx64\bin\mysql.exe' --host=localhost --port=3306 --user=root data_employments
```

Nhân viên chỉ tự cập nhật số điện thoại và email. Ngày sinh, ngày vào làm và ảnh đại diện có thể để trống cho đến khi được bổ sung từ quy trình quản lý hồ sơ; các thay đổi chấm công và duyệt đơn vẫn thuộc quyền quản trị/ quản lý.
