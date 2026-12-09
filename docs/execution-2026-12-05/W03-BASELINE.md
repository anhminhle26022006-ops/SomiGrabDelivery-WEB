# W03 — Baseline yêu cầu và kiểm thử đang dùng

Xác nhận05/12/2026: kế thừa hiện trạng Voucher/Chatbot, sửa theo test case; Render có dữ liệu thật/dùng chung nên chỉ đọc. D01–D04 giữ hiện trạng Rating; người dùng duyệt nghiệm thu; hiệu năng vẫn đề xuất. Không còn coi các quyết định này là chưa được trả lời.

Dùng R01–R11 và nhóm V01–V07/C01–C06/Q01–Q03 từ bộ150ca docs/test-cases-2026-12-05. Đã có ma trận T01–T19. Tất cả150ca thiết kế đang NOT RUN; run register đợt này chỉ đổi các ca có bằng chứng actual đầy đủ, không đánh đồng script checks với số test case được chạy.

Backlog giữ ưu tiên W05 validation/admin, W06 discount/limits/concurrency, W07/W08 Rating, W09–W11 chatbot, W12–W14 CI, W15 integration, W16 regression, W17 staging có điều kiện, W18 handover. Phân công cá nhân và reviewer tham chiếu bản W03 đã lập; agent không tự tạo xác nhận review của thành viên.

Tiêu chí: P1 đầy đủ mới nghiệm thu, không lỗi quyền/số tiền/trạng thái/duplicate; case BLOCKED/NOT RUN không tính PASS. Provider/mock tách; không thử tải/mutation trên Render chung. Ngày tài liệu150ca là05/12, không ghi lùi W03 về03/12.

Đầu ra: ../test-cases-2026-12-05/SOMI-Test-case-chi-tiet-2026-12-05.docx; test-cases.json; fixtures.json; quality-review.json. Run actual bổ sung ở evidence đợt này; không ghi đè register thiết kế lịch sử.
