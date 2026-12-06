# W02 — Hiện trạng và mốc trước/sau nâng cấp

Kiểm lại05/12/2026. Mốc khảo sát trước W07 là commit e0382efa. Không thay ảnh lịch sử bằng ảnh mới: bộ docs/rating-order-audit-2026-12-04/evidence là trước W07, bộ docs/w07-rating-evidence là sau W07; đều ghi rõ API mock/local.

Hiện trạng trước W07 đã có Rating API và rule đúng chủ đơn, DELIVERED+COMPLETED, một review/đơn. W07 nâng cấp UI bỏ demo, aggregate concurrency, keyboard và error/retry/duplicate. Không trình bày rule cũ là mới xây.

Đã đối chiếu app/Domain/Order.php, CustomerOrderService, CustomerReviewService, DeliveryService/Completion/Return, PaymentService và MatchingService. Chỉ RETURNED khi shipper có ảnh/báo bàn giao và Customer xác nhận. Rating không ảnh hưởng ưu tiên matching theo sao; giữ D01–D04.

Gap được tái kiểm bằng nguồn: simulator/aggregate đã có patch W07, chưa coi là deployed. Các gap HTTP/auth/CRUD voucher, lỗi ngày admin, chatbot/provider và CI đang được xử lý ở W05/W08/W10–W14. E2E có đăng nhập trên Render dùng chung chưa chạy. Các claim PASS của ngày trước giữ lịch sử, không gộp thành kết quả mới.

Đầu ra kế thừa: ../rating-order-audit-2026-12-04/CURRENT-STATE.md; GAPS-BACKLOG.md; 10 ảnh mock. Ghi chú baseline: ../REPORT-BASELINE-W07.md. Report Word hiện trạng đã có trong thư mục exports của đợt khảo sát; không sửa ngày ghi lịch sử.
