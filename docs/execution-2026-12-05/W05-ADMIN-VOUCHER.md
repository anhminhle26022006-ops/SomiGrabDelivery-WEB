# W05 — Quản trị Voucher, triển khai và kiểm chứng

Hoàn tất kiểm chứng local05/12/2026; tổng hợp tiếp06/12/2026. Kế thừa API/UI hiện có, không xây lại.

Đã tái hiện/sửa: ngày không parse trả503; ngày rollover tự thành hợp lệ; usage_limit/per_customer_limit vượt PostgreSQL INTEGER trả503. DeliveryInput có timestamp ISO8601 tường minh và kiểm warning/error; integerLimit<=2147483647. API trả422 VALIDATION_ERROR, không biến dữ liệu sai thành lỗi dịch vụ. Ngày timezone không rõ/relative bị chặn, phù hợp payload ISO từ UI.

UI sửa phần trăm lẻ:1250 basis points hiển thị12,5%, editor nhập12.5%, lưu12.75% thành1275; không làm tròn13%. Số tiền FIXED/min/max gửi dạng chuỗi tránh Number làm mất chính xác số nguyên lớn. Giữ đổi timezone tuyệt đối và USD100cent=1USD.

Minh chứng: evidence/W05-before.json có50 checks,46pass/4fail; W05-after.json50/50pass, schema fixture đã dọn. evidence/W05-input.json21/21pass. UI trước3/6pass, sau6/6pass tại W05-ui-before/after/voucher-browser.json. HTTP dùng session guard/permission/SQL thật nhưng tài khoản/schema tổng hợp, không phải chứng minh password login hoặc Render E2E.

Files: app/Services/DeliveryInput.php, public/api/admin/vouchers.php, public/assets/js/admin-vouchers.js; tests/voucher_input.php,module_http.py,module_http_fixture.php,admin_vouchers_browser.cjs. Chưa commit/PR hoặc review người thật; các đầu ra này cần ghi trạng thái riêng ở W12/W18.
