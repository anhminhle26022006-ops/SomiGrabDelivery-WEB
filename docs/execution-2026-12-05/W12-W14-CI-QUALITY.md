# W12–W14 — Git và kiểm tra chất lượng
Ngày thực tế: 06/12/2026. Source: 829d9a94d01dc4a0d487414baceb253451f20358; baseline dev e0382efa.

Nhánh codex/w01-w18-quality đã đẩy lên GitHub. Quy tắc branch/review: docs/GIT-WORKFLOW.md; checklist: .github/PULL_REQUEST_TEMPLATE.md. Chưa merge dev. Tạo PR bằng integration bị 403 Resource not accessible by integration; chưa có PR và chưa có review người thật. Mở PR thủ công: https://github.com/anhminhle26022006-ops/SomiGrabDelivery-WEB/compare/dev...codex/w01-w18-quality?expand=1; nội dung có trong PR-BODY.md.

CI thật: https://github.com/anhminhle26022006-ops/SomiGrabDelivery-WEB/actions/runs/47634161014. Hai job thành công trên đúng SHA trên. Workflow nằm tại .github/workflows/ci.yml, thay file CI trước nằm sai thư mục. PHP8.3, Node24, PostgreSQL17, Playwright1.65.0. DB và khóa provider dùng fixture; không dùng secrets production.

Kết quả: lint 255 PHP/50 JS; pure 7/7 batch; database 11/11 batch; browser 4/4 batch. Batch gồm kiểm tra runtime, không phải số test case. HTTP thật 58/58 kiểm tra; session giả trong schema tách biệt, không kiểm chứng password login. PHPStan level1 trong phạm vi service/endpoint khai báo tại phpstan.neon: không lỗi. Chưa cấu hình Sonar; không coi static analysis này là audit bảo mật toàn bộ hệ thống.

CI lần đầu phát hiện lỗi so sánh thời điểm hiệu lực chính sách giá bị mất microsecond. Đã sửa OrderQuoteService giữ microsecond và chạy lại CI thành công; không nới expected để che lỗi.
