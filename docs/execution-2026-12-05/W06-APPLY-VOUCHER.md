# W06 — Áp dụng Voucher và giới hạn

Ngày chạy tiếp06/12/2026. Trước triển khai xác minh giá/tiền tệ/minimum/thời gian/limits và transaction, chỉ dùng TEMP/schema fixture riêng. Không ghi bảng nghiệp vụ dùng chung.

VoucherService.preview thêm clock nội bộ tùy chọn, mặc định time(); HTTP không nhận clock client, không đổi hợp đồng endpoint. Clock giúp test starts inclusive và ends exclusive chính xác, không sửa đồng hồ hệ thống.

Kết quả:24/24 service (discount FIXED/PERCENT/floor/cap/subtotal0/minimum/time/code/currency/limits/preview không chiếm lượt/revalidation),12/12 migration TEMP giữ dữ liệu khi chạy lại,21/21 NO_CHARGE payment. Concurrency thật:16/16 assertions đạt, gồm last global use,last customer use,two allowed customers; xác minh chờ khóa và count cuối. Mọi schema fixture dọn trong finally.

Minh chứng: evidence/W06-service.json,W06-migration.json,W06-zero-payment.json,W06-concurrency.json. Hai ca tranh chấp không dùng hai request tuần tự giả.

Rule giữ hiện trạng: mỗi order một redemption; preview/quote chưa chiếm lượt; lúc create phải khóa/revalidate và rollback nếu đổi; cancellation không tự khôi phục lượt. Chưa coi luồng UI có đăng nhập Render hoặc toàn bộ ca Voucher trong bộ150ca là PASS. Tích hợp quote/create/payment đầy đủ tiếp W15.
