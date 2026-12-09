# Phần 2–3 — Retest, review và staging (2026-12-10)

Nhánh làm việc: `MINH-ANH`. Mọi kết quả bên dưới phải gắn với SHA/build và artifact tương ứng. CI mới trên SHA `c189e84cebcbba8210475c52cd9a0aa7aa706ba2` đang chạy khi lập ghi chú này; chưa dùng trạng thái đang chạy để kết luận PASS.

## Phần 2 — TC-Q-013 và TC-Q-014

### TC-Q-013 — Retest độc lập

**Trạng thái: Partial; phần automated retest có thể chạy, còn xác nhận retester độc lập chưa có.** Người được giao kiểm tra độc lập là Đinh Thị Anh Thư theo hồ sơ phân công. Không ghi thay xác nhận của chị.

Bằng chứng tự động hiện có:

- `php -n tests/qa_no_curl.php`: PASS; FAQ fallback không cần cURL.
- `php tests/chatbot.php`: PASS 32/32; có test các lỗi timeout, 429, JSON sai, câu trả lời rỗng/quá dài và không lộ canary.
- CI ở SHA `238cc4c017187f491bb65ee4d938b73faa57ca16`: bước syntax/unit PASS; bước case-ID ghi 100/101 PASS, TC-Q-008 FAIL do test cũ kỳ vọng HTTP 503 trong khi sản phẩm trả FAQ dự phòng HTTP 200. Test đã được sửa trên SHA `c189e84cebcbba8210475c52cd9a0aa7aa706ba2`; chờ CI chạy lại.

Việc chị Anh Thư cần hoàn tất để đóng TC-Q-013:

1. Xem defect log và xác định severity/priority cho B01–B08; log hiện chưa có phân loại severity đủ để khẳng định đây là toàn bộ tập Critical/High.
2. Kiểm baseline fail ban đầu, commit sửa tương ứng và kết quả CI mới; chọn/review các case hồi quy liên quan từng defect.
3. Ghi họ tên người retest, ngày giờ, SHA/build, case ID, kết quả, evidence link và defect ID. Chỉ đóng defect nếu retest PASS và không hồi quy; P1 FAIL/NOT RUN/BLOCKED vẫn là chặn.

### TC-Q-014 — Review bàn giao và nghiệm thu

**Trạng thái: Blocked/Pending người review và người dùng nghiệm thu.** CI xanh hay artifact tự tạo không thay thế chữ ký người review.

Checklist cho reviewer chéo:

- Đối chiếu từng dòng PASS với case ID, SHA/build, log hoặc artifact thật; đánh dấu rõ test mock/fixture, không gọi đó là staging E2E.
- Xác minh link và checksum artifact; loại bỏ PII, API key, session cookie và dữ liệu thật.
- Ghi rõ các ca còn Blocked/Partial, điều kiện chạy lại, lỗi còn mở và các ngưỡng hiệu năng chưa được duyệt.
- Hai thành viên review để lại comment trên PR bằng tài khoản của chính họ; ghi tên, ngày, phạm vi, nhận xét và kết luận. Chưa có PR/comment nên chưa thể ghi review hoàn tất.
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
