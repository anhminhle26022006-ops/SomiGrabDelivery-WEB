# W01 — Biên bản khảo sát repository

Ngày khảo sát05/12/2026. Điều phối theo kế hoạch: Lê Minh Anh. Đây là kết quả kiểm tra kỹ thuật, không giả biên bản họp/đã có review người thật.

## Repository và baseline

Remote: https://github.com/anhminhle26022006-ops/SomiGrabDelivery-WEB.git. Nhánh local dev tại e0382efa; đã fetch origin/dev trong lượt này, ahead0/behind0. Có3 file ứng dụng sửa từ W07 và nhiều file tài liệu/test chưa tracked. Không reset hoặc gom toàn bộ file chưa tracked vào commit. Baseline báo cáo trước W07 giữ e0382efa; ảnh/test sau nâng cấp phải ghi phiên bản.

## Công nghệ và cấu trúc

PHP MVC-style, view HTML, JavaScript fetch/AJAX, PostgreSQL qua PDO, database schema somi. Docker dùng PHP8.3-FPM cùng Apache/supervisor. Không có bước build frontend bắt buộc. app/Services chứa nghiệp vụ; app/Views chứa giao diện; public/api là entry point; public/assets là tài nguyên; database là schema/migrations; bin là workers; tests có service/browser/HTTP; scripts hỗ trợ chạy local.

Tích hợp hiện có: Geoapify và Open-Meteo cho route/weather, SePay cho payment, Resend email, Supabase/Postgres và private storage, Gemini chatbot. Việc có code không chứng minh key/provider/live hoạt động; chưa gọi provider trong khảo sát.

## Kết quả môi trường

XAMPP tại C:/xampp/php/php.exe là8.0.30, có PDO pgsql/mbstring/bcmath/curl/fileinfo/openssl. Không khớp Docker8.3; array_is_list cần8.1+. Chuẩn bị PHP8.3 portable trong tests/.runtime/php83, kiểm SHA-256 theo metadata php.net, không sửa global/XAMPP. Node local24.x; browser test dùng Playwright đã có trong tests/.runtime/browser-tools, Chrome headless. Không tìm thấy Docker/gh/composer trên PATH trong lượt kiểm tra.

CI có nội dung PHP/JS lint nhưng file ở .github/ci.yml nên chưa đủ để GitHub Actions tự nhận. W13 sửa đường dẫn. Không báo CI PASS cho đến khi có run/log thực trên GitHub.

## Database và ranh giới test

Cấu hình lấy từ environment/.env, không in giá trị ra báo cáo. W01 chỉ đọc metadata trong transaction READ ONLY, không query dữ liệu người dùng. Kết quả tại evidence/W01-environment.json khi sẵn. Không import base schema hoặc chạy migration trên DB dùng chung. Test nghiệp vụ tiếp theo dùng TEMP hoặc schema fixture cô lập với search_path chỉ fixture/pg_catalog và cleanup.

Render hiện có dữ liệu thật/dùng chung theo xác nhận người dùng; chỉ kiểm tra đọc URL. Không test tạo đơn, payment, fault injection, concurrency hoặc load trên URL này. staging/CD thiếu môi trường riêng sẽ ghi chưa triển khai, không coi live URL là staging.

## Rủi ro và điều kiện hoàn thành

Risk register: risk-register.json. W01 hoàn thành khảo sát khi có inventory/runtime/DB check hoặc giới hạn kết nối, runbook và risk register. Tình trạng sẵn sàng deploy/acceptance tách riêng, không bị che bởi kết quả khảo sát.
