# Củng cố Voucher, Rating và Chatbot; bổ sung CI kiểm thử tách biệt
Base dev; head codex/w01-w18-quality (829d9a94d01dc4a0d487414baceb253451f20358).

Sửa validation ngày/giới hạn voucher, chính xác phần trăm/BIGINT, kiểm soát lỗi chatbot, tương tác Rating và khóa thống kê đồng thời. Giữ microsecond khi chọn chính sách giá. Bổ sung fixture HTTP/DB/concurrency/browser và workflow CI.

Validation: https://github.com/anhminhle26022006-ops/SomiGrabDelivery-WEB/actions/runs/47634161014, cả hai job thành công; HTTP58/58, database11/11 batch, browser4/4 batch, lint/pure/PHPStan xanh.

Giới hạn: chưa live Gemini semantic, chưa staging shipping E2E, chưa chạy đủ150 ca, chưa human review. Không deploy production. Cần review trước merge.
