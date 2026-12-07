# W17 — Quyết định staging/CD có điều kiện

Ngày06/12/2026. Người dùng xác nhận Render hiện có dữ liệu thật hoặc dùng chung. Không dùng URL này làm staging, không tạo đơn/thu tiền/gọi LLM/fault injection/concurrency hoặc đo tải trên đó. CI nhánh feature chỉ test fixture PostgreSQL và API/model mock, không deploy.

Đã thực hiện smoke ẩn danh GET/HEAD đọc-only, lưu evidence/W17-readonly.json. Việc trang đăng nhập/assets phản hồi không chứng minh E2E sau đăng nhập hoặc version feature đã deploy.

## Quyết định

Chưa triển khai CD hoặc staging Render mới. Điều kiện còn thiếu: service staging tách riêng, DB test và Storage tách hoặc namespace đã xác nhận, provider sandbox/test keys, quyền deploy phù hợp và chính sách cleanup/cost do chủ dự án chọn. Không tự tạo dịch vụ trả phí hoặc sao chép secrets production để vượt điều kiện.

## Checklist chuẩn bị

1. Chủ dự án tạo/xác nhận service staging riêng; chọn branch codex/w01-w18-quality và Dockerfile PHP8.3, không đổi service production đang chạy dev.
2. Cấp DB test riêng, không import dữ liệu người dùng thật. Áp schema/migrations trên DB test, seed tài khoản/đơn giả, xác minh permissions/constraints.
3. Cấu hình env trong Render, không trong repo: DBtest; SOMI_PUBLIC_URL=stagingURL; Gemini testkey/model/quota; SePay sandbox; email test sink; Storage test. Không đặt key thật trong chat/report.
4. Giữ auto-deploy tắt tới khi chủ dự án duyệt build/config. Worker chỉ trỏ DB/provider test. Kiểm health và SHA bằng chứng.
5. Chạy E2E ba vai trò, provider semantic test có kiểm soát và performance sau khi chốt SLA; lưu build/URL/log/ảnh không PII.
6. Người dùng duyệt nghiệm thu trước merge/release; có rollback về image/commit trước, không rollback DB bằng xóa dữ liệu thật.

W17 đã có đầu ra quyết định chưa triển khai đúng điều kiện trong kế hoạch; không được đánh dấu đã có CD/staging chỉ vì có CI YAML hoặc URL production.
