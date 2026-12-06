# W01 — Hướng dẫn chạy dự án và kiểm tra môi trường

1. Dùng PHP8.3 với PDO PostgreSQL, mbstring,bcmath,curl,fileinfo,openssl. Bản portable đã chuẩn bị ở tests/.runtime/php83/php.exe (ignored); đây là công cụ local, không commit binary. Dockerfile là mốc runtime deploy.
2. Cấu hình .env local theo .env.example; server/process env ưu tiên. Không gửi .env/keys/cookies lên Git hoặc đóng gói artifact. Xác nhận DB test riêng trước mọi thao tác ghi.
3. Chạy server thủ công từ repo: tests/.runtime/php83/php.exe -S 127.0.0.1:3093 index.php. Dùng cổng trống. Lệnh này không tự khởi động matching/worker.
4. Không dùng scripts/start-local.ps1 cho khảo sát trên DB dùng chung: script này còn khởi động run-local-matching.ps1 có thể ghi dữ liệu. Không chạy migrate/seed/worker cho đến khi môi trường test được xác minh.
5. Pure tests có thể chạy environment.php,domain_entities.php,order_schedule.php. DB tests phải đọc kiểm tra isolation/cleanup trước khi chạy. Dùng SOMI_TEST_PHP trỏ PHP8.3 cho harness hỗ trợ biến này.
6. Môi trường Render người dùng cung cấp chỉ đọc. Chưa có URL staging tách dữ liệu/provider; không dùng live để đo tải.

Khi handover, ghi phiên bản PHP/Node/DB, commit và kết quả thật. Không nhập lại SOMI_database.sql vào DB hiện có. Các lỗi/khác biệt môi trường phải được ghi vào risk/bug register.
