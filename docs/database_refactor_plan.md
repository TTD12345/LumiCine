# Database Refactoring Plan — HR, Attendance, Leave, Overtime

> **Trạng thái:** migration đã áp dụng thành công trên Laragon `data_employments`. Database được sao lưu trước khi đổi schema. DDL thực tế được đối chiếu; số dòng các bảng nghiệp vụ trước/sau không đổi. Các truy vấn PHP, smoke tests và HTTP trang chủ đã được kiểm tra sau migration.

## Tóm tắt đề xuất

| Khu vực | Tình trạng / vấn đề | Hướng chuẩn hóa |
|---|---|---|
| Human Resources | Tên bảng/cột legacy tiếng Việt (`nhan_vien`, `phong_ban`, `ma_phong_ban`, `ho_ten`); trước refactor chưa có quan hệ quản lý trực tiếp. | Đổi sang `employees`, `departments` cùng cột snake_case tiếng Anh; thêm `manager_employee_id` tự tham chiếu và mở rộng phạm vi truy cập cho direct reports. |
| Attendance | `cham_cong` là nguồn truy vấn PHP; schema trong repo cũng định nghĩa `lumicine_attendance`. | Đổi `cham_cong` thành `attendance_records`; bảng `lumicine_attendance` không có trong database Laragon nên không cần archive. Full-time: thứ Hai–Sáu 09:00–17:00, không cần assignment; Intern: cần assignment. |
| Leave | `lumicine_leave_requests` dùng cột tiếng Việt. Duyệt nhiều giai đoạn đã có; `nguoi_duyet_id` chỉ giữ người xử lý cuối, còn event lưu actor theo tài khoản. | `lumicine_leave_requests` (tên đã là tiếng Anh/snake_case) hoặc thống nhất `leave_requests`; cột tiếng Anh; giữ `workflow_stage` và audit events. Không xóa đơn đã xử lý. |
| Overtime | `tang_ca` cho phép tìm nhân viên qua `nhan_vien_id` hoặc gián tiếp qua `cham_cong_id`; `cham_cong_id` đã nullable để hỗ trợ bản ghi mới. Bảng `lumicine_overtime_rules` có định nghĩa nhưng không thấy truy vấn PHP trực tiếp. | `overtime_requests`; `employee_id` là liên kết nhân viên bắt buộc sau khi backfill; `attendance_record_id` tùy chọn chỉ để chỉ ra bản ghi chấm công liên quan. Giữ workflow/audit và đơn đã xử lý. |
| Bảng dùng chung | `lumicine_users.employee_id` và `employee_code` cùng ánh xạ hồ sơ; `lumicine_users.role` và RBAC `lumicine_roles` cùng được dùng, đồng thời có `lumicine_user_roles`. `lumicine_management_scopes` hỗ trợ scope phòng ban/cá nhân nhưng không thay thế rõ ràng quan hệ quản lý trực tiếp. | Giữ `users`/RBAC dùng chung; xác định một nguồn chuẩn cho employee link và role assignment. Không xóa cột/bảng tương thích trước khi rà soát consumer và dữ liệu. |

## Tên bảng mục tiêu

| Hiện tại | Đề xuất |
|---|---|
| `nhan_vien` | `employees` |
| `phong_ban` | `departments` |
| `ca_lam_viec` | `shifts` |
| `phan_ca` | `shift_assignments` |
| `cham_cong` | `attendance_records` |
| `dieu_chinh_cham_cong` | `attendance_adjustments` |
| `tong_hop_cong` | `timesheet_summaries` |
| `tang_ca` | `overtime_requests` |
| `lumicine_leave_requests` | Giữ nguyên hoặc thống nhất thành `leave_requests` |
| `lumicine_attendance` | Không tồn tại trong database đích; không có dữ liệu cần đổi tên/di chuyển |
| `lumicine_employee_profiles` | Có thể giữ nguyên; đã là tiếng Anh/snake_case và quan hệ 1:1 |
| `lumicine_overtime_rules`, `lumicine_workflow_events` | Tên hiện tại đã là tiếng Anh/snake_case; chuẩn hóa cột/quan hệ khi cần |

Tên cột mục tiêu dùng `id` cho PK; FK theo `<entity>_id`; tên nghiệp vụ như `employee_code`, `full_name`, `department_id`, `manager_employee_id`, `work_date`, `check_in_at`, `check_out_at`, `start_at`, `end_at`, `status`, `reviewer_employee_id`, `created_at`. Giữ một quy ước kiểu/signedness thống nhất giữa mỗi PK và toàn bộ FK tham chiếu; inventory các bảng HRM ngoài phạm vi đang tham chiếu `nhan_vien.id` trước khi triển khai.

## Quan hệ đề xuất (ERD)

```mermaid
erDiagram
    departments ||--o{ employees : contains
    employees o|--o{ employees : manages
    employees ||--o| users : account
    employees ||--o| employee_profiles : profile
    employees ||--o{ shift_assignments : assigned
    shifts ||--o{ shift_assignments : defines
    employees ||--o{ attendance_records : records
    shift_assignments o|--o{ attendance_records : optional_assignment
    attendance_records ||--o{ attendance_adjustments : adjusted_by
    employees ||--o{ leave_requests : requests
    employees o|--o{ leave_requests : final_reviewer
    employees ||--o{ overtime_requests : requests
    attendance_records o|--o{ overtime_requests : related_attendance
    employees o|--o{ overtime_requests : final_reviewer
    users ||--o{ management_scopes : scoped_user
    departments o|--o{ management_scopes : department_scope
    employees o|--o{ management_scopes : employee_scope
    users ||--o{ workflow_events : actor
    leave_requests }o..o{ workflow_events : workflow_type_and_id
    overtime_requests }o..o{ workflow_events : workflow_type_and_id
```

`workflow_events` hiện liên kết tài nguyên bằng cặp polymorphic `workflow_type`/`workflow_id`, nên không có FK trực tiếp đến từng loại đơn. Giữ lịch sử event; nếu cần FK kiểm chứng được ở database, cân nhắc bảng event riêng cho leave/overtime hoặc mô hình workflow có khóa cha chung.

## Quy tắc PK, FK, index và bảo toàn lịch sử

| Đối tượng | Quy tắc đề xuất |
|---|---|
| PK / FK | Dùng `id` làm PK; FK đặt tên `<referenced_entity>_id`; cùng kiểu và signedness chính xác ở hai đầu. Kiểm kê và xử lý orphan/duplicate trước khi thêm constraint. |
| Tên constraint/index | FK `fk_<table>_<column>`; index `idx_<table>_<columns>`; unique `uq_<table>_<columns>`. Không dùng tên `fk_*` cho index như migration hiện có trên `tang_ca`. |
| Employees / departments | Unique `employees.employee_code`; index `department_id`, `manager_employee_id`; FK quản lý tự tham chiếu; không hard-delete hồ sơ có dữ liệu lịch sử. |
| Shift assignments | Index theo `(employee_id, work_date)` và `(shift_id, work_date)`; xác định unique key theo quy tắc được phép nhiều ca/ngày trước khi thêm ràng buộc. Intern phải có assignment để chấm công. |
| Attendance | Index `(employee_id, work_date)` và unique `(shift_assignment_id)`; phân ca cho phép nhiều ca/ngày. Bản ghi Full-time không có assignment tiếp tục được xác thực trong ứng dụng để không cản Intern có nhiều ca. Giữ attendance adjustments và không cascade-delete bản ghi chấm công. |
| Leave / overtime | Index theo nhân viên, thời gian và trạng thái phục vụ lọc đơn; FK nhân viên/reviewer dùng chính sách giữ lịch sử (`RESTRICT`/soft-delete). Reviewer cuối là tùy chọn; từng bước duyệt được lưu thành event với actor user. |
| Dữ liệu đã xử lý | Soft-delete/đánh dấu inactive cho nhân viên và tài khoản; không xóa đơn đã approve/reject hoặc event lịch sử. Đơn pending có hành vi hủy hiện tại riêng, cần giữ đúng chính sách nghiệp vụ khi đổi schema. |

## Rủi ro trùng lặp / dư thừa cần đối soát dữ liệu

1. **Hai kho chấm công:** `schema.sql` có định nghĩa `lumicine_attendance(user_id, attendance_date)`, còn database đích không có bảng này; PHP sử dụng `cham_cong(nhan_vien_id, phan_ca_id, ngay_lam, ...)`. Không có dữ liệu lịch sử account-keyed cần di chuyển ở database đã cập nhật.
2. **Employee mapping lặp:** `lumicine_users.employee_id` là liên kết trực tiếp; `employee_code` vẫn được dùng như mapping tương thích tới `employees.employee_code`. Backfill/đối chiếu xong mới cân nhắc bỏ đường code cũ.
3. **Nhân viên tăng ca lặp:** `tang_ca.nhan_vien_id` và đường gián tiếp `cham_cong_id -> nhan_vien_id` cùng xác định nhân viên. Cần backfill, phát hiện trường hợp hai đường cho kết quả khác nhau, sau đó dùng `employee_id` làm FK canonical; giữ attendance FK tùy chọn làm ngữ cảnh.
4. **Tổng hợp công:** `tong_hop_cong` là snapshot tổng hợp theo tháng, không phải bảng ngày có `work_date/status`. Đã đổi các cột snapshot sang tiếng Anh; tính ngày công trong payroll đọc attendance chi tiết để lọc chính xác theo kỳ ngày.
5. **Vai trò và quyền:** truy vấn phân quyền nối `lumicine_users.role` với `lumicine_roles.code`; `lumicine_user_roles` cũng tồn tại. Chọn một mô hình gán role chuẩn để tránh hai nguồn sự thật; không thay đổi role dùng chung riêng trong refactor này.
6. **Schema lịch sử chưa có trong repo:** không tìm thấy `CREATE TABLE` của các bảng legacy nêu trên trong `database/`; cấu trúc/unique key thực tế và các cột có dữ liệu trùng chưa thể xác nhận từ code.

## Nghiệp vụ và luồng duyệt cần giữ

- `WorkSchedule::fixedSchedule()` hiện trả thứ Hai–thứ Sáu, **09:00–17:00** cho FULLTIME; cuối tuần không có lịch mặc định. Tuy nhiên `resolveWorkSchedule()` truy vấn assignment trước, nên assignment hiện có có thể ghi đè lịch mặc định. Chuẩn hóa để FT luôn theo lịch cố định, không cần tạo phân ca.
- INTERN hiện không có lịch mặc định và bị từ chối chấm công khi thiếu assignment; tiếp tục áp dụng quy tắc này.
- Kiểm tra tăng ca hiện thông báo/kiểm tra giờ hành chính **08:00–17:00**, không đồng nhất với lịch FT **09:00–17:00**. Đồng bộ kiểm tra theo lịch nhân viên; Intern đối chiếu với ca được phân. Quy tắc nằm ngoài giờ cần được người dùng nghiệp vụ xác nhận.
- Duyệt đơn đã có stages (`hr_intake`, `department_confirmation`, `executive_approval`, `completed`), quyền `leave.*`/`overtime.*`, và `lumicine_workflow_events` ghi actor user. Giữ luồng này; không dựa riêng vào `reviewer_employee_id` để dựng lại toàn bộ lịch sử.
- Scope hiện quản lý theo company/department/employee; chưa thấy cột quản lý trực tiếp trong schema/migrations hoặc truy vấn HR đã rà soát. Bổ sung `employees.manager_employee_id` nếu “quản lý trực tiếp” là quan hệ phân cấp cần truy vấn; dùng `management_scopes` cho quyền truy cập, không coi nó thay thế dữ liệu quản lý nhân sự.

## Phạm vi PHP đã rà soát

Các truy vấn/consumer cơ sở dữ liệu được tìm thấy trong:

| File | Phụ thuộc chính |
|---|---|
| `models/WorkforceModel.php` | Nhân viên/phòng ban, ca và phân ca, chấm công, leave, overtime, workflow events |
| `models/SchedulePlanner.php` | Nhân viên, phòng ban, shifts/assignments, leave và overtime để lập lịch |
| `models/AuthorizationModel.php` | Users/RBAC/scopes; xác định employee ownership của assignment, leave, overtime |
| `models/UserModel.php` | Users ↔ employees và mapping bằng `employee_id`/`employee_code` |
| `models/NotificationModel.php` | Employees/users/roles để chọn người nhận thông báo |
| `models/HrmModulesModel.php` | `employees`, `departments`, `attendance_records`, `overtime_requests`; lương và báo cáo |

Đã kiểm tra thêm các tham chiếu liên quan trong `controllers/ApiController.php`, `views/employee_unlinked.php`, `tests/RbacApiPermissionTest.php` và `tests/RbacSalaryLockMySqlIntegrationTest.php`. Test integration tự dựng schema legacy cho `nhan_vien`/`phong_ban`, nên cần cập nhật cùng bước chuyển tên. Không tìm thấy truy vấn PHP trực tiếp đến `lumicine_attendance`, `lumicine_overtime_rules` hoặc `dieu_chinh_cham_cong` trong lượt tìm theo tên bảng; điều này không xác nhận các bảng không có dữ liệu hoặc không được dùng ngoài PHP.

## Quyết định đã duyệt và kết quả triển khai

- Giữ `cham_cong` làm dữ liệu attendance canonical; database đích không có `lumicine_attendance`.
- Dùng `employees.manager_employee_id` làm quan hệ quản lý trực tiếp.
- Dùng giờ hành chính Full-time 09:00–17:00 khi kiểm tra tăng ca; kiểm tra ca Intern theo lịch được phân.
- PHP queries/consumer đã được cập nhật theo tên bảng/cột mới; UI/API có hỗ trợ gán quản lý và phạm vi direct reports.
- Migration `database/migrations/2026-12-06-refactor-hr-attendance-workflows.sql` đã áp dụng. Index/FK được chuẩn hóa; adjustment, timesheet snapshot, phone và giờ nghỉ ca cũng đã đổi sang tên tiếng Anh.
- Counts giữ nguyên: employees 20, attendance 60, adjustments 5, leave 1, overtime 8, assignments 74, timesheet summaries 20. Kiểm tra duplicate/orphan trước và sau đều không có vấn đề.
- Smoke tests đọc HR, schedule, attendance, leave, overtime, payroll-periods thành công; payroll calculation đã chạy thành công trên bản sao dữ liệu; trang web trả HTTP 200. PHP lint, WorkSchedule tests và RBAC API tests đều đạt.
- Backup trước migration được giữ tại session storage để có thể phục hồi nếu cần.

## Các điểm cần lưu ý

- Không chạy MySQL integration test dành cho database ở port `33306`; thay vào đó migration được thử trên bản sao full-data cục bộ.
- Bảng legacy `lumicine_attendance` có thể còn trong schema source nhưng không có ở database đích; dữ liệu của nó không được nhập vào canonical records.
- Không xóa lịch sử attendance, adjustments, đơn đã xử lý hoặc workflow events.

## Tài liệu đã đối chiếu

- `database/schema.sql`
- `database/migrations/2026-11-20-create-lumicine-attendance.sql`
- `database/migrations/2026-11-21-add-overtime-employee-link.sql`
- `database/migrations/2026-11-21-add-overtime-validation.sql`
- `database/migrations/2026-11-22-create-leave-requests.sql`
- `database/migrations/2026-11-22-add-hrm-foreign-keys.sql`
- `database/migrations/2026-11-23-add-leave-types-and-termination-date.sql`
- `database/migrations/2026-11-23-create-employee-profiles.sql`
- `database/migrations/2026-11-28-add-employee-types-and-fulltime-attendance.sql`
- `database/migrations/2026-12-01-add-rbac-and-hrm-modules.sql`
- `database/migrations/2026-12-02-align-rbac-workflows.sql`
- `models/WorkSchedule.php`
