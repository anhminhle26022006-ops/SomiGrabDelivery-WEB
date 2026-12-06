# Kế hoạch thực hiện W01–W18

Ngày bắt đầu đợt tiếp tục: 05/12/2026 (Ngày3 lịch03–09/12). Mã nền hiện tại: dev e0382efa, đã fetch xác nhận không ahead/behind origin/dev. Có patch W07 local và nhiều tài liệu/file chưa tracked; không reset/ghi đè. Mốc trước nâng cấp dùng cho báo cáo vẫn là e0382efa.

Xác nhận mới từ người dùng: Render hiện có dữ liệu thật hoặc dùng chung; chỉ kiểm tra đọc. Voucher/Chatbot kế thừa hiện trạng và sửa theo test case. Người dùng duyệt nghiệm thu; D01–D04 giữ hiện trạng; ngưỡng hiệu năng chưa chốt.

Thực hiện theo ID; mỗi mục có kế hoạch/điểm xác minh/đầu ra trước khi sửa. Công việc thiếu điều kiện bên ngoài được ghi BLOCKED hoặc chưa triển khai có lý do; vẫn thực hiện mục kế tiếp không phụ thuộc. Không xem việc có tài liệu là đã kiểm thử/nghiệm thu. Không gửi email/chat/review thay thành viên.

## W01 — Khảo sát repository và môi trường

- Cách thực hiện: Kiểm HEAD/remote, PHP/extensions, cấu trúc, DB/migrations, cách chạy; chỉ đọc cấu hình nhạy cảm theo dạng có/không.
- Xác minh trước triển khai: PHP local khác Docker; schema DB cấu hình có đủ không; script local có tự chạy worker ghi dữ liệu không?
- Đầu ra và điều kiện: W01-SURVEY.md, W01-RUNBOOK.md, risk-register.json; ghi đầy đủ giới hạn và không lộ secrets.

## W02 — Hiện trạng Rating và đơn hàng

- Cách thực hiện: Dùng commit e0382efa làm baseline trước W07; giữ ảnh cũ, phân biệt ảnh sau nâng cấp; đối chiếu gap list với code.
- Xác minh trước triển khai: Ảnh/API mock hay thật; gap nào đã sửa W07, gap nào chưa kiểm chứng?
- Đầu ra và điều kiện: W02-CURRENT-STATE.md và liên kết ảnh/gap có phiên bản.

## W03 — Yêu cầu, backlog, chất lượng và test plan

- Cách thực hiện: Kế thừa quyết định đã duyệt; đối chiếu 150 ca, ưu tiên, owner/reviewer và cổng nghiệm thu.
- Xác minh trước triển khai: D01–D04 giữ hiện trạng; người dùng duyệt; hiệu năng mới là đề xuất.
- Đầu ra và điều kiện: W03-BASELINE.md, requirement/test traceability và register kết quả thực thi riêng.

## W04 — Thiết kế Voucher

- Cách thực hiện: Đọc schema/luồng preview→quote→order→redeem; ERD, API, tiền minor units, thời gian và giới hạn.
- Xác minh trước triển khai: Mỗi đơn một voucher; preview không chiếm lượt; voucher thay đổi/hết lượt khi create; rule hủy có hoàn lượt không?
- Đầu ra và điều kiện: W04-VOUCHER-DESIGN.md, ERD/flow/API spec và quy tắc hiện có, không tự thêm chính sách.

## W05 — Quản trị Voucher

- Cách thực hiện: Rà CREATE/UPDATE/TOGGLE/list, validation, quyền/audit; tái hiện lỗi trước sửa; test trên fixture cô lập.
- Xác minh trước triển khai: Ngày sai có gây503; giới hạn kiểu/số; boolean/timezone/USD; auth HTTP thật.
- Đầu ra và điều kiện: Chức năng và test/log thực; diff sẵn review, chưa ghi PR nếu chưa có PR thật.

## W06 — Áp dụng Voucher

- Cách thực hiện: Test tính giảm, cap, hiệu lực, currency/minimum/limits; quote/create/retry và race cuối lượt.
- Xác minh trước triển khai: Clock kiểm soát; rollback; không dùng bảng nghiệp vụ thật hoặc provider thật.
- Đầu ra và điều kiện: W06 test results và minh chứng luồng hợp lệ/không hợp lệ.

## W07 — Nâng cấp Rating hiện có

- Cách thực hiện: Giữ patch đã làm, xác minh không demo, keyboard/error/duplicate và khóa aggregate; không xây lại.
- Xác minh trước triển khai: Không coi quy tắc cũ là tính năng mới; trước/sau đúng baseline.
- Đầu ra và điều kiện: Diff, báo cáo và ảnh W07; cập nhật actual build.

## W08 — Kiểm thử Rating

- Cách thực hiện: Chạy validation/ownership/status/once/aggregate/rollback/race; browser và HTTP phù hợp môi trường.
- Xác minh trước triển khai: UI mock khác HTTP/DB thật; runtime8.3; không báo toàn bộ150ca PASS từ vài script.
- Đầu ra và điều kiện: Run register theo từng case/variant có evidence; reviewer người thật chưa xác nhận.

## W09 — Thiết kế Chatbot

- Cách thực hiện: FAQ nguồn, sơ đồ UI→backend→LLM; giới hạn answer/phạm vi/PII và lỗi provider.
- Xác minh trước triển khai: Model/API endpoint và response schema hiện hành; FAQ đúng chính sách, không query dữ liệu đơn.
- Đầu ra và điều kiện: W09-CHATBOT-DESIGN.md và prompt/FAQ version.

## W10 — Tích hợp LLM và UI

- Cách thực hiện: Kế thừa GeminiSupportService, xác minh spec chính thức; thêm seam test/fix nếu cần; giữ key backend.
- Xác minh trước triển khai: Không gọi provider thật/đổi key trên Render chung; dùng transport mock; key test chưa có ghi rõ.
- Đầu ra và điều kiện: Chatbot chạy với mock được đánh dấu, lỗi API/control đúng; live provider chỉ ghi đạt khi có kết quả thật.

## W11 — Kiểm thử Chatbot

- Cách thực hiện: Test input/body/auth, FAQ/safety, XSS, provider timeout/JSON/empty và UI; live semantic tách riêng.
- Xác minh trước triển khai: Stub không chứng minh model an toàn; cần quota/test key cho live3lượt, không giả kết quả.
- Đầu ra và điều kiện: Test/log/ảnh W11; semantic live thiếu điều kiện ghi BLOCKED.

## W12 — Git workflow và review

- Cách thực hiện: Quy tắc nhánh codex/, PR checklist, review chéo, secrets/runtime ignore và scope commit.
- Xác minh trước triển khai: Giữ thay đổi local/untracked hiện có; không force push hoặc gom tất cả vào commit.
- Đầu ra và điều kiện: GIT-WORKFLOW.md, PR template và checklist; không tự tạo review người thật.

## W13 — GitHub Actions CI

- Cách thực hiện: Sửa vị trí workflow .github/ci.yml; PHP8.3/Node phù hợp; lint và test không dùng production secrets.
- Xác minh trước triển khai: Workflow phải nằm .github/workflows; quyền token và repo cho chạy; local run khác Actions run.
- Đầu ra và điều kiện: Workflow YAML đúng + kiểm tra local; URL/log GitHub chỉ khi thực sự chạy.

## W14 — Unit/API tests và static analysis

- Cách thực hiện: Tích hợp test thuần, database fixture và API/auth; chọn công cụ static analysis phù hợp không bịa SonarQube.
- Xác minh trước triển khai: DBtest riêng trong CI, runtime; secrets không cần cho test; tool budget/cấu hình.
- Đầu ra và điều kiện: Pipeline test, báo cáo local/CI, static report nếu chạy được; Sonar không có ghi chưa triển khai.

## W15 — Tích hợp 3 module

- Cách thực hiện: Chạy workflow trên DB/schema test cô lập; quote/voucher/pay0/delivery/review/chatbot; theo dõi side effects.
- Xác minh trước triển khai: Render dùng chung: không mutation/load; testfixture không rơi về schema ứng dụng; provider mock.
- Đầu ra và điều kiện: W15 integration report; giới hạn E2E Render có đăng nhập ghi rõ.

## W16 — Regression/bug/retest

- Cách thực hiện: Bug log expected/actual, ưu tiên, diff sửa, chạy lại phù hợp và regression liên quan.
- Xác minh trước triển khai: Không đổi expected để hợp lỗi; re-test độc lập người thật chưa có; phân biệt case chưa chạy.
- Đầu ra và điều kiện: Bug log, retest evidence, regression report và run register.

## W17 — CD hoặc staging khi đủ điều kiện

- Cách thực hiện: Chuẩn bị hướng dẫn cấu hình Render staging/DB/provider tách biệt; kiểm tra live chỉ đọc.
- Xác minh trước triển khai: Không có staging/private deploy credentials thì ghi chưa triển khai CD; không deploy/chạy tải production dùng chung.
- Đầu ra và điều kiện: Bằng chứng staging nếu thực hiện được, hoặc quyết định chưa triển khai với điều kiện bổ sung cụ thể.

## W18 — Đóng gói bàn giao

- Cách thực hiện: Tổng hợp docs, code diff, test/log/ảnh, version/hash manifest, demo script và tồn đọng.
- Xác minh trước triển khai: Artifact không secret/PII/runtime; không đánh dấu nghiệm thu khi người dùng chưa duyệt.
- Đầu ra và điều kiện: Bộ bàn giao ZIP + báo cáo tổng hợp, checklist và bảng W01–W18 đúng trạng thái.

