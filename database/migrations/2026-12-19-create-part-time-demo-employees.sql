-- Insert 30 fictional Part-time employees without creating login accounts.
-- Existing employee codes and emails are never overwritten.

INSERT IGNORE INTO nhan_vien (
    employee_code, full_name, position_title, employee_type,
    email, phone_number, birth_date, gender,
    permanent_address, current_address, hire_date,
    department_id, status, termination_date, manager_employee_id
) VALUES
    ('PT001', 'Nguyễn Minh Anh', 'Nhân viên hành chính part-time', 'PARTTIME', 'pt001@example.test', '0901000001', '1998-03-12', 'female', '123 Lê Lợi, Quận 1, TP.HCM', '123 Lê Lợi, Quận 1, TP.HCM', '2026-10-01', 1, 1, NULL, NULL),
    ('PT002', 'Trần Gia Bảo', 'Nhân viên tuyển dụng part-time', 'PARTTIME', 'pt002@example.test', '0901000002', '1999-07-24', 'male', '45 Nguyễn Trãi, Quận 5, TP.HCM', '45 Nguyễn Trãi, Quận 5, TP.HCM', '2026-10-03', 1, 1, NULL, NULL),
    ('PT003', 'Lê Thu Hà', 'Nhân viên hỗ trợ nhân sự part-time', 'PARTTIME', 'pt003@example.test', '0901000003', '2000-01-18', 'female', '78 Cách Mạng Tháng 8, Quận 3, TP.HCM', '78 Cách Mạng Tháng 8, Quận 3, TP.HCM', '2026-10-05', 1, 1, NULL, NULL),
    ('PT004', 'Phạm Quốc Huy', 'Nhân viên văn phòng part-time', 'PARTTIME', 'pt004@example.test', '0901000004', '1997-11-09', 'male', '214 Trường Chinh, Tân Bình, TP.HCM', '214 Trường Chinh, Tân Bình, TP.HCM', '2026-10-07', 1, 1, NULL, NULL),
    ('PT005', 'Võ Thanh Tâm', 'Nhân viên lễ tân part-time', 'PARTTIME', 'pt005@example.test', '0901000005', '2001-05-30', 'female', '66 Phan Xích Long, Phú Nhuận, TP.HCM', '66 Phan Xích Long, Phú Nhuận, TP.HCM', '2026-10-09', 1, 1, NULL, NULL),
    ('PT006', 'Bùi Khánh Dung', 'Nhân viên kế toán part-time', 'PARTTIME', 'pt006@example.test', '0901000006', '1998-08-14', 'female', '19 Lý Thường Kiệt, Quận 10, TP.HCM', '19 Lý Thường Kiệt, Quận 10, TP.HCM', '2026-10-11', 2, 1, NULL, NULL),
    ('PT007', 'Đặng Tuấn Kiên', 'Nhân viên kế toán hỗ trợ part-time', 'PARTTIME', 'pt007@example.test', '0901000007', '1999-02-27', 'male', '90 Điện Biên Phủ, Bình Thạnh, TP.HCM', '90 Điện Biên Phủ, Bình Thạnh, TP.HCM', '2026-10-13', 2, 1, NULL, NULL),
    ('PT008', 'Ngô Bảo Châu', 'Nhân viên thanh toán part-time', 'PARTTIME', 'pt008@example.test', '0901000008', '2000-06-05', 'female', '135 Nam Kỳ Khởi Nghĩa, Quận 3, TP.HCM', '135 Nam Kỳ Khởi Nghĩa, Quận 3, TP.HCM', '2026-10-15', 2, 1, NULL, NULL),
    ('PT009', 'Dương Hồng Sơn', 'Nhân viên kiểm soát chi phí part-time', 'PARTTIME', 'pt009@example.test', '0901000009', '1997-12-21', 'male', '27 Bà Huyện Thanh Quan, Quận 3, TP.HCM', '27 Bà Huyện Thanh Quan, Quận 3, TP.HCM', '2026-10-17', 2, 1, NULL, NULL),
    ('PT010', 'Lý Minh Trang', 'Nhân viên kế toán thuế part-time', 'PARTTIME', 'pt010@example.test', '0901000010', '2001-04-16', 'female', '311 Xô Viết Nghệ Tĩnh, Bình Thạnh, TP.HCM', '311 Xô Viết Nghệ Tĩnh, Bình Thạnh, TP.HCM', '2026-10-19', 2, 1, NULL, NULL),
    ('PT011', 'Hồ Gia Long', 'Nhân viên bán hàng part-time', 'PARTTIME', 'pt011@example.test', '0901000011', '1998-09-02', 'male', '52 Nguyễn Văn Cừ, Quận 5, TP.HCM', '52 Nguyễn Văn Cừ, Quận 5, TP.HCM', '2026-10-21', 3, 1, NULL, NULL),
    ('PT012', 'Mai Thu Uyên', 'Nhân viên tư vấn kinh doanh part-time', 'PARTTIME', 'pt012@example.test', '0901000012', '2000-02-11', 'female', '80 Hoàng Văn Thụ, Tân Bình, TP.HCM', '80 Hoàng Văn Thụ, Tân Bình, TP.HCM', '2026-10-23', 3, 1, NULL, NULL),
    ('PT013', 'Vũ Đức Thành', 'Nhân viên chăm sóc khách hàng part-time', 'PARTTIME', 'pt013@example.test', '0901000013', '1999-10-08', 'male', '141 Nguyễn Thị Minh Khai, Quận 3, TP.HCM', '141 Nguyễn Thị Minh Khai, Quận 3, TP.HCM', '2026-10-25', 3, 1, NULL, NULL),
    ('PT014', 'Lương Ngọc Hân', 'Nhân viên hỗ trợ kinh doanh part-time', 'PARTTIME', 'pt014@example.test', '0901000014', '2001-07-19', 'female', '205 Lê Văn Sỹ, Phú Nhuận, TP.HCM', '205 Lê Văn Sỹ, Phú Nhuận, TP.HCM', '2026-10-27', 3, 1, NULL, NULL),
    ('PT015', 'Đỗ Quang Vinh', 'Nhân viên phát triển khách hàng part-time', 'PARTTIME', 'pt015@example.test', '0901000015', '1997-06-23', 'male', '33 Nguyễn Đình Chiểu, Quận 3, TP.HCM', '33 Nguyễn Đình Chiểu, Quận 3, TP.HCM', '2026-10-29', 3, 1, NULL, NULL),
    ('PT016', 'Trịnh Hải Yến', 'Nhân viên nội dung part-time', 'PARTTIME', 'pt016@example.test', '0901000016', '1999-01-31', 'female', '12 Nguyễn Kiệm, Gò Vấp, TP.HCM', '12 Nguyễn Kiệm, Gò Vấp, TP.HCM', '2026-11-01', 4, 1, NULL, NULL),
    ('PT017', 'Đinh Gia Khiêm', 'Nhân viên thiết kế đồ họa part-time', 'PARTTIME', 'pt017@example.test', '0901000017', '2000-08-12', 'male', '44 Quang Trung, Gò Vấp, TP.HCM', '44 Quang Trung, Gò Vấp, TP.HCM', '2026-11-03', 4, 1, NULL, NULL),
    ('PT018', 'Chu Bảo Ngọc', 'Nhân viên truyền thông part-time', 'PARTTIME', 'pt018@example.test', '0901000018', '2001-03-04', 'female', '95 Lê Đức Thọ, Gò Vấp, TP.HCM', '95 Lê Đức Thọ, Gò Vấp, TP.HCM', '2026-11-05', 4, 1, NULL, NULL),
    ('PT019', 'Tạ Minh Khang', 'Nhân viên social media part-time', 'PARTTIME', 'pt019@example.test', '0901000019', '1998-12-15', 'male', '150 Phạm Văn Đồng, Thủ Đức, TP.HCM', '150 Phạm Văn Đồng, Thủ Đức, TP.HCM', '2026-11-07', 4, 1, NULL, NULL),
    ('PT020', 'Lâm Thanh Vy', 'Nhân viên sự kiện part-time', 'PARTTIME', 'pt020@example.test', '0901000020', '2000-05-26', 'female', '8 Võ Văn Ngân, Thủ Đức, TP.HCM', '8 Võ Văn Ngân, Thủ Đức, TP.HCM', '2026-11-09', 4, 1, NULL, NULL),
    ('PT021', 'Phan Đức Anh', 'Nhân viên hỗ trợ kỹ thuật part-time', 'PARTTIME', 'pt021@example.test', '0901000021', '1997-09-17', 'male', '36 Kha Vạn Cân, Thủ Đức, TP.HCM', '36 Kha Vạn Cân, Thủ Đức, TP.HCM', '2026-11-11', 5, 1, NULL, NULL),
    ('PT022', 'Cao Thị Kim Oanh', 'Nhân viên kiểm thử part-time', 'PARTTIME', 'pt022@example.test', '0901000022', '1999-04-28', 'female', '55 Xa Lộ Hà Nội, Thủ Đức, TP.HCM', '55 Xa Lộ Hà Nội, Thủ Đức, TP.HCM', '2026-11-13', 5, 1, NULL, NULL),
    ('PT023', 'Tô Nhật Nam', 'Nhân viên vận hành hệ thống part-time', 'PARTTIME', 'pt023@example.test', '0901000023', '2000-10-20', 'male', '102 Lê Văn Việt, Thủ Đức, TP.HCM', '102 Lê Văn Việt, Thủ Đức, TP.HCM', '2026-11-15', 5, 1, NULL, NULL),
    ('PT024', 'Bạch Minh Châu', 'Nhân viên hỗ trợ phần mềm part-time', 'PARTTIME', 'pt024@example.test', '0901000024', '2001-01-06', 'female', '73 Đặng Văn Bi, Thủ Đức, TP.HCM', '73 Đặng Văn Bi, Thủ Đức, TP.HCM', '2026-11-17', 5, 1, NULL, NULL),
    ('PT025', 'Kiều Quang Đạt', 'Nhân viên quản trị dữ liệu part-time', 'PARTTIME', 'pt025@example.test', '0901000025', '1998-06-29', 'male', '88 Võ Văn Tần, Quận 3, TP.HCM', '88 Võ Văn Tần, Quận 3, TP.HCM', '2026-11-19', 5, 1, NULL, NULL),
    ('PT026', 'Nguyễn Thảo My', 'Nhân viên hỗ trợ ban giám đốc part-time', 'PARTTIME', 'pt026@example.test', '0901000026', '1999-08-07', 'female', '17 Lê Thánh Tôn, Quận 1, TP.HCM', '17 Lê Thánh Tôn, Quận 1, TP.HCM', '2026-11-21', 6, 1, NULL, NULL),
    ('PT027', 'Trần Hoàng Linh', 'Nhân viên thư ký part-time', 'PARTTIME', 'pt027@example.test', '0901000027', '2000-03-22', 'female', '29 Đồng Khởi, Quận 1, TP.HCM', '29 Đồng Khởi, Quận 1, TP.HCM', '2026-11-23', 6, 1, NULL, NULL),
    ('PT028', 'Lê Phương Nhi', 'Nhân viên điều phối part-time', 'PARTTIME', 'pt028@example.test', '0901000028', '2001-09-10', 'female', '61 Hai Bà Trưng, Quận 1, TP.HCM', '61 Hai Bà Trưng, Quận 1, TP.HCM', '2026-11-25', 6, 1, NULL, NULL),
    ('PT029', 'Đỗ Văn Khôi', 'Nhân viên hỗ trợ điều hành part-time', 'PARTTIME', 'pt029@example.test', '0901000029', '1997-04-13', 'male', '240 Nguyễn Huệ, Quận 1, TP.HCM', '240 Nguyễn Huệ, Quận 1, TP.HCM', '2026-11-27', 6, 1, NULL, NULL),
    ('PT030', 'Huỳnh Ngọc Trúc', 'Nhân viên quan hệ nội bộ part-time', 'PARTTIME', 'pt030@example.test', '0901000030', '2000-12-03', 'female', '105 Pasteur, Quận 3, TP.HCM', '105 Pasteur, Quận 3, TP.HCM', '2026-11-29', 6, 1, NULL, NULL);
