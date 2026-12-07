# Báo cáo bàn giao W01–W18
Ngày tổng hợp thực tế: 06/12/2026. Lịch kế hoạch: 03–09/12/2026.

Đã triển khai và kiểm chứng phần mã nguồn/CI; hồ sơ sẵn sàng review. Chưa đủ điều kiện nghiệm thu toàn bộ hoặc phát hành production.

Source bàn giao: `829d9a94d01dc4a0d487414baceb253451f20358`; branch `codex/w01-w18-quality`, đã push. Baseline trước nâng cấp: `e0382efa`. Rating cơ bản đã tồn tại trước dự án nâng cấp; W07 kế thừa quy tắc đơn hoàn thành và đánh giá một lần, bổ sung độ ổn định/tương tác/kiểm thử. Không trình bày các quy tắc kế thừa là chức năng mới xây từ đầu.

CI thật thành công: https://github.com/anhminhle26022006-ops/SomiGrabDelivery-WEB/actions/runs/47634161014

## Kết quả theo công việc

|Mục|Đầu ra và trạng thái|
|---|---|
|W01–W04|Khảo sát, runbook, hiện trạng/gap, yêu cầu/test plan, thiết kế Voucher; tài liệu trong thư mục này|
|W05–W06|Voucher quản trị/áp dụng: validation, giới hạn, phần trăm, số tiền lớn; service/HTTP/browser/concurrency đã kiểm tra|
|W07–W08|Nâng cấp Rating hiện có; kiểm quyền, một lần, điểm trung bình, khóa đồng thời, UI/retry/keyboard; test đã chạy|
|W09–W11|Thiết kế/chat UI/provider adapter và kiểm thử mock; Gemini thật chưa chạy|
|W12|Git workflow/checklist/branch đã push; tạo PR bị403; chưa human review/merge|
|W13–W14|GitHub Actions chạy thật; lint, pure, PHPStan, PostgreSQL, HTTP và browser xanh|
|W15|Tích hợp service ba module đạt15 assertions; chưa E2E toàn luồng shipping trên staging|
|W16|Sửa/retest lỗi và regression tự động; chưa chạy đủ150 ca thiết kế|
|W17|Đã lập quyết định chưa triển khai CD/staging do thiếu điều kiện; Render chỉ smoke đọc|
|W18|Báo cáo, log, ảnh, registers, source patch và ZIP; chờ người dùng nghiệm thu|

## Minh chứng đã xác minh

CI database11/11 batch; browser4/4 batch (bao gồm runtime). HTTP58/58 kiểm tra, fixture cleaned; không ghi bảng ứng dụng. Rating37 service +11 concurrency +15 browser; Voucher24 service +16 concurrency +8 browser; Chatbot30 transport +11 browser; tích hợp15 assertions. Các số không tương đương số test case đầy đủ. Lint255PHP/50JS, pure7/7 batch, PHPStan level1 phạm vi cấu hình không lỗi.

Một lỗi thời điểm hiệu lực policy được CI phát hiện và đã sửa giữ microsecond; các lỗi khác trong bug-log.json. Minh chứng trước/sau được giữ. Ảnh UI là browser fixture/mock, không phải production. Trạng thái hoàn thành trong integration dựng fixture; provider không gọi thật.

## Các điểm còn chờ

- Gemini test key/quota và kết quả semantic/ngoài phạm vi/injection thật.
- Staging Render, DB/Storage/provider sandbox tách riêng để chạy shipping E2E.
- Chạy đầy đủ150 ca theo từng bước; execution-coverage.json bảo toàn trạng thái chưa chạy trọn ca.
- Chốt ngưỡng hiệu năng trước đo: đề xuất warm GET p95≤1s, POST nội bộ≤2s, UI≤3s,20 đồng thời; chưa duyệt/chưa đo; cold start và LLM đánh giá riêng.
- Tạo PR bằng tài khoản có quyền, review người thật và nghiệm thu của người dùng. Link: https://github.com/anhminhle26022006-ops/SomiGrabDelivery-WEB/compare/dev...codex/w01-w18-quality?expand=1

Chưa merge dev, chưa deploy hoặc ghi dữ liệu Render thật. Tài liệu Word cũ trong hồ sơ trước chưa xác minh phân trang; bản bàn giao hiện tại dùng Markdown và HTML.

## Tệp để đối chiếu

PLAN.md; task-register.json; risk-register.json; bug-log.json; execution-coverage.json; W12-W14-CI-QUALITY.md; W15-INTEGRATION.md; W16-REGRESSION.md; W17-STAGING-DECISION.md; DEMO-AND-ACCEPTANCE.md; PR-BODY.md. Evidence CI cuối trong evidence/CI-final; ảnh Voucher đã ghép CSS ứng dụng trong evidence/W18-voucher-visual.
