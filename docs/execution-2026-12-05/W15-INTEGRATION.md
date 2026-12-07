# W15 — Tích hợp ba module
Đã chạy 15 assertions service integration: chatbot qua transport giả → voucher miễn phí → quote → tạo đơn/retry/redemption → NO_CHARGE payment/matching → fixture đơn hoàn thành → Rating một lần và thống kê.

Có SQL thật trong TEMP/schema kiểm thử; HTTP suite 58/58 kiểm tra dùng kernel, guard, endpoint và SQL thật với tài khoản/session tổng hợp. CI database 11/11 batch thành công; schema được cleanup, không ghi bảng ứng dụng đang dùng chung.

Giới hạn: trạng thái hoàn thành được dựng fixture; chưa đi toàn bộ giao hàng GPS/upload/xác nhận qua UI. Browser dùng API mock, chatbot dùng transport mock. Chưa có E2E ba vai trò trên staging và chưa đánh giá ngữ nghĩa Gemini thật. Minh chứng: evidence/CI-final/database/ và evidence/W15-three-modules*.
