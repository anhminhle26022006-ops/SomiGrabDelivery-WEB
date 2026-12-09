# Demo và nghiệm thu
1. Checkout codex/w01-w18-quality đúng SHA ghi trong báo cáo; đọc docs/GIT-WORKFLOW.md và W01-RUNBOOK.md.
2. Mở CI cuối và tải log đã lưu evidence/CI-final. Có thể tái chạy workflow trên nhánh với PostgreSQL service fixture, không trỏ DB production.
3. Demo ảnh Voucher/Rating/Chatbot trong evidence; nhãn rõ browser API mock. Kiểm tra test source để xem expected, fixture và cleanup.
4. Review quy tắc Rating: đúng khách sở hữu đơn; trạng thái hoàn thành hợp lệ; mỗi đơn một đánh giá; lần gửi lại bị từ chối/hiển thị đánh giá đã lưu. Đây là quy tắc kế thừa, W07 nâng cấp trên nền có sẵn.
5. Khi có staging riêng, seed dữ liệu giả, chạy ba vai trò từ tạo đơn đến giao hàng/xác nhận rồi đánh giá; chạy Gemini thật cho FAQ/ngoài phạm vi/injection/lỗi provider bằng test key/quota; bổ sung từng case result.
6. Đinh Thị Anh Thư review Rating; Lê Minh Anh tổng hợp/Voucher; Nguyễn Đinh Thảo Nhi Chatbot; review chéo theo PLAN, ghi người và ngày thực tế. Hiện chưa có chữ ký/review.
7. Người dùng duyệt nghiệm thu sau khi đối chiếu bằng chứng; chưa coi CI xanh là duyệt phát hành. PR phải tạo qua tài khoản có quyền. Merge/deploy Render chỉ sau khi chốt cấu hình và điều kiện W17.
