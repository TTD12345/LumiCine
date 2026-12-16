# Kế hoạch đổi tên bảng HRM sang tiếng Việt

> **Trạng thái:** migration đổi tên bảng đã được chuẩn bị, nhưng chưa áp dụng lên database thật.
> Database thật không được thay đổi cho đến khi có bản sao lưu và phê duyệt.

## Mục tiêu

- Tất cả bảng dùng tiếng Việt không dấu, viết thường, phân tách bằng dấu gạch dưới.
- Không đổi tên cột trong lần đổi này.
- Không thay đổi dữ liệu, khóa chính, khóa ngoại hoặc ràng buộc.
- Các truy vấn PHP và test phải dùng tên bảng tiếng Việt sau migration.

## Quy tắc đổi tên

- Tên bảng dùng danh từ số ít hoặc quy tắc thống nhất.
- Không dùng tiền tố tiếng Anh như `lumicine_`.
- Không trộn tiếng Việt và tiếng Anh trong tên bảng.
- Tên bảng mới phải tồn tại duy nhất trước khi ứng dụng được triển khai.

## Ánh xạ bảng

| Tên hiện tại | Tên tiếng Việt |
|---|---|
| `employees` | `nhan_vien` |
| `departments` | `phong_ban` |
| `shifts` | `ca_lam_viec` |
| `shift_assignments` | `phan_ca` |
| `attendance_records` | `cham_cong` |
| `lumicine_attendance` | `cham_cong_tai_khoan_cu` |
| `attendance_adjustments` | `dieu_chinh_cham_cong` |
| `timesheet_summaries` | `tong_hop_cong` |
| `overtime_requests` | `don_tang_ca` |
| `lumicine_leave_requests` | `don_nghi_phep` |
| `lumicine_users` | `nguoi_dung` |
| `lumicine_roles` | `vai_tro` |
| `lumicine_permissions` | `quyen` |
| `lumicine_user_roles` | `vai_tro_theo_nguoi_dung` |
| `lumicine_role_permissions` | `quyen_theo_vai_tro` |
| `lumicine_user_permissions` | `quyen_theo_nguoi_dung` |
| `lumicine_management_scopes` | `pham_vi_quan_ly` |
| `lumicine_notifications` | `thong_bao` |
| `lumicine_workflow_events` | `su_kien_quy_trinh` |
| `lumicine_activity_logs` | `nhat_ky_hoat_dong` |
| `lumicine_salary` | `luong` |
| `lumicine_salary_details` | `chi_tiet_luong` |
| `lumicine_contracts` | `hop_dong` |
| `lumicine_recruitment` | `tuyen_dung` |
| `lumicine_candidates` | `ung_vien` |
| `lumicine_rewards` | `khen_thuong` |
| `lumicine_disciplinary_records` | `ky_luat` |
| `lumicine_face_profiles` | `ho_so_khuon_mat` |
| `lumicine_schedule_requirements` | `yeu_cau_ca` |
| `lumicine_schedule_requirement_positions` | `vi_tri_yeu_cau_ca` |
| `lumicine_schedule_policy` | `chinh_sach_ca_lam_viec` |
| `lumicine_schedule_rule_settings` | `cau_hinh_quy_tac_ca` |
| `lumicine_holidays` | `ngay_nghi` |
| `lumicine_settings` | `cau_hinh` |
| `lumicine_ai_permissions` | `quyen_ai` |
| `lumicine_ai_role_permissions` | `quyen_ai_theo_vai_tro` |
| `lumicine_ai_user_permissions` | `quyen_ai_theo_nguoi_dung` |
| `lumicine_ai_data_scopes` | `pham_vi_du_lieu_ai` |
| `lumicine_ai_field_policies` | `chinh_sach_truong_ai` |
| `lumicine_ai_consent_records` | `ghi_nhan_dong_y_ai` |
| `lumicine_ai_access_logs` | `nhat_ky_truy_cap_ai` |
| `lumicine_ai_system_settings` | `cau_hinh_he_thong_ai` |

## Migration

Migration:

`database/migrations/2026-12-15-rename-tables-vietnamese.sql`

Migration sử dụng `RENAME TABLE` để giữ nguyên:

- dữ liệu
- khóa chính
- khóa ngoại
- index
- kiểu dữ liệu
- `NULL`/`NOT NULL`
- giá trị mặc định

Migration có thể chạy lại:

- Nếu bảng cũ không tồn tại nhưng bảng mới tồn tại, migration bỏ qua.
- Nếu cả bảng cũ và bảng mới cùng tồn tại, migration dừng với lỗi xung đột.
- Nếu bảng cũ tồn tại và bảng mới chưa tồn tại, migration đổi tên.

Các bảng AI không có trong migration lịch sử nhưng có trong database thực tế được đưa vào cùng ánh xạ. Nếu bảng AI không tồn tại ở database đích, migration bỏ qua.

## Các bước áp dụng

1. Sao lưu đầy đủ database và xác nhận phục hồi.
2. Chạy migration trên database sao chép.
3. Kiểm tra số dòng trước/sau từng bảng.
4. Kiểm tra khóa ngoại, index và tên bảng.
5. Chạy PHP lint và test.
6. Chạy smoke test các trang HRM, ca, chấm công, nghỉ phép, tăng ca và lương.
7. Chỉ sau khi xác nhận mới áp dụng migration lên database thật.

## Điểm cần lưu ý

- Không chạy `DROP`, `TRUNCATE` hoặc `DELETE` dữ liệu trong migration.
- Không thay đổi khóa chính hoặc khóa ngoại.
- Không đổi tên cột trong migration này.
- Không dùng `lumicine_*` trong tên bảng mới.
- Nếu có consumer ngoài repository đang truy cập tên bảng cũ, phải cập nhật consumer trước khi áp dụng.
- Nếu có database được tạo từ `schema.sql`, schema phải được cập nhật để tạo trực tiếp tên bảng tiếng Việt.
