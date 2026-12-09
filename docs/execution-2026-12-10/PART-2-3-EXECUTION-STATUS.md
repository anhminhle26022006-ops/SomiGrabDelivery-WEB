# Phần 2–3 — Retest, review và staging (2026-12-10)

Các thay đổi đã được cập nhật theo thứ tự `MINH-ANH` → `dev` → `main`; nhánh retest `ANH-THU` được tạo từ main. Mọi kết quả bên dưới gắn với SHA/build và artifact tương ứng.

## Phần 2 — TC-Q-013 và TC-Q-014

### TC-Q-013 — Retest độc lập

**Trạng thái: Retest tự động đã chạy; Đinh Thị Anh Thư đã review và xác nhận.** Phân loại severity/priority của toàn bộ defect B01–B08 vẫn cần ghi vào bug log để xác định đầy đủ phạm vi Critical/High.

Bằng chứng tự động hiện có:

- `php -n tests/qa_no_curl.php`: PASS; FAQ fallback không cần cURL.
- `php tests/chatbot.php`: PASS 40/40; có test các lỗi timeout, 429, JSON sai, câu trả lời rỗng/quá dài và không lộ canary.
- CI ở SHA `088f3c113efb7548401dd6bcdad7f7f6ddb9e637`: syntax/unit PASS, integration/browser PASS, Sonar Quality Gate PASS; TC-Q-008 PASS; case-ID 101/101 PASS; bộ chỉ mục 150 ca ghi nhận 133 Pass, 16 Blocked, 1 Partial. Cùng bộ mã trên `dev` tại SHA `627ed72` cũng PASS cả ba job.
- Trên nhánh `ANH-THU`, chạy lại `php -n tests/qa_no_curl.php` PASS và `php tests/chatbot.php` PASS 40/40.
- CI trên `ANH-THU` SHA `8961fbb`: syntax/unit PASS, integration/browser PASS, Sonar Quality Gate PASS; Clover export PASS sau sửa atomic. TC-Q-008 PASS, case-ID 101/101 PASS; chỉ mục 150 ca: 133 Pass, 16 Blocked, 1 Partial. Retest tự động tại `ANH-THU` PASS; bản sửa coverage đã được đồng bộ về `MINH-ANH`, `dev` và `main` (HEAD `a1ca446`).

Hồ sơ kỹ thuật cần hoàn tất để đóng TC-Q-013:

1. Hoàn thiện severity/priority cho B01–B08 trong defect log; hiện chưa có phân loại đủ để khẳng định đây là toàn bộ tập Critical/High.
2. Kiểm baseline fail ban đầu, commit sửa tương ứng và kết quả CI mới; chọn/review các case hồi quy liên quan từng defect.
3. Giữ bằng chứng theo từng case: SHA/build, kết quả, evidence link và defect ID. Review đã được xác nhận; chưa có ngày giờ/biên bản riêng trong PR để đối chiếu. Chỉ đóng defect nếu retest PASS và không hồi quy; P1 FAIL/NOT RUN/BLOCKED vẫn là chặn.

### TC-Q-014 — Review bàn giao và nghiệm thu

**Trạng thái: Review chéo đã được xác nhận; chờ người dùng chốt nghiệm thu cuối.** PR #37 có comment review voucher picker của Nguyễn Đinh Thảo Nhi; review của Đinh Thị Anh Thư đã được xác nhận.

Checklist cho reviewer chéo:

- Đối chiếu từng dòng PASS với case ID, SHA/build, log hoặc artifact thật; đánh dấu rõ test mock/fixture, không gọi đó là staging E2E.
- Xác minh link và checksum artifact; loại bỏ PII, API key, session cookie và dữ liệu thật.
- Ghi rõ các ca còn Blocked/Partial, điều kiện chạy lại, lỗi còn mở và các ngưỡng hiệu năng chưa được duyệt.
- PR #37 có nhận xét review của Nguyễn Đinh Thảo Nhi về voucher picker; reviewer Anh Thư đã xác nhận review. PR #37: https://github.com/anhminhle26022006-ops/SomiGrabDelivery-WEB/pull/37.
- Người dùng/nhóm xác nhận nghiệm thu sau khi xem release checklist. Chỉ chuyển sang Accepted sau xác nhận thật.

## Phần 3 — Các ca yêu cầu staging riêng

**Trạng thái cả bốn ca: Blocked; chưa tìm thấy staging tách biệt.** Người dùng đã nêu Render hiện dùng dữ liệu thật/chung. Máy làm việc hiện không có `docker`, `psql` hoặc `pg_ctl`; CI có PostgreSQL fixture riêng nhưng chỉ chạy test tự động trên schema tạm. Không dùng Render đang chia sẻ dữ liệu để thử các luồng này.

| Case | Phần cần chạy | Bằng chứng để gỡ Blocked |
|---|---|---|
| TC-I-019 | Từ customer tạo quote có voucher 50.000−10.000, thanh toán sandbox; shipper nhận/giao; customer review; admin/shipper kiểm tra điểm, số lượng và quyền riêng tư | URL staging, SHA deploy, ID bộ dữ liệu giả, log/ảnh từng bước ba vai trò, snapshot DB trước/sau chứng minh một order/payment/review hợp lệ và không rò dữ liệu |
| TC-Q-010 | Warm 2 phút; ramp 1→20 phiên trong 2 phút; hold 10 phút; 2–5 giây think time; ≥100 mẫu mỗi loại; 3 lượt; tách API nội bộ khỏi Gemini/provider | Cấu hình instance/region, load profile được nhóm duyệt, raw samples và p50/p95/error cho từng endpoint; DB reconciliation. Mục tiêu p95 GET≤1s, POST≤2s và lỗi≤1% hiện là đề xuất, cần duyệt trước khi dùng làm gate |
| TC-Q-011 | Đo UI sau login; browser/network cố định; warm đủ ≥100 mẫu; cold start 3 lượt và báo riêng | Trace/network profile, định nghĩa mốc “ready”, số mẫu/điều kiện browser. p95 UI≤3s là đề xuất; nếu không xác minh cold instance thì phần cold vẫn Blocked |
| TC-Q-012 | CI thật cho SHA được chọn; so deploy SHA; smoke login/Voucher/Rating/Chatbot trên staging | Link workflow/log, SHA tested, URL và SHA deploy khớp, smoke evidence bằng test account. CI fixture đơn lẻ không hoàn thành phần smoke staging |

Điều kiện tối thiểu để bắt đầu nhóm 3: một URL staging không chia sẻ production, database/storage riêng với dữ liệu giả, tài khoản Customer/Shipper/Admin thử nghiệm, payment/email/weather/map sandbox hoặc stub được ghi rõ, lịch/clock và cấu hình tài nguyên ghi lại, cùng người phụ trách quyền truy cập. Không đặt secret vào log/artifact. Sau khi có các điều kiện này, chạy lại từng case và thay trạng thái bằng kết quả thực tế.

## Quyết định hiện tại

- Không đánh dấu TC-Q-013/014 đã hoàn thành khi chưa có người review độc lập và nghiệm thu.
- Không đánh dấu TC-I-019, TC-Q-010–012 PASS bằng CI fixture hoặc Render dùng dữ liệu chung.
- Giữ Blocked các ca staging; báo lý do và bằng chứng điều kiện môi trường chưa đáp ứng.
