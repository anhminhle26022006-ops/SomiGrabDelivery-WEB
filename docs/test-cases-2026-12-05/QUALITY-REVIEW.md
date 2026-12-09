# Rà soát chất lượng bộ test case — 05/12/2026

Kết quả rà soát thiết kế: PASS. Có 150 ca: Voucher46, Rating44, Chatbot26, tích hợp20, chất lượng14. Toàn bộ 150 ca để NOT RUN; không chạy chức năng ứng dụng trong lượt soạn này.

Đã kiểm tra ID duy nhất, đầy đủ dữ liệu/điều kiện trước/ít nhất3 bước mỗi ca, expected ở từng bước, cleanup, ưu tiên, owner/reviewer khác nhau, nguồn tồn tại, R01–R11 và T01–T19 được truy vết. V01–V07/C01–C06/Q01–Q03 là yêu cầu mở rộng cho các module còn lại. Không gán Voucher CRUD vào nhóm thanh toán chỉ để làm đẹp độ phủ.

Đã rà ngữ nghĩa với mã: percent basis points; floor/cap discount; biên starts/ends/minimum; sai kiểu/trường lạ; ownership và assignment hoàn tất; review một lần/đồng thời/rollback; chatbot FAQ và provider; callback SePay; lịch/GPS/bằng chứng; hoàn hàng phải có shipper bàn giao và Customer xác nhận. Ca ngày admin không parse được ghi mục tiêu422 và khả năng FAIL hiện trạng503, không hợp thức hóa lỗi.

Đã mở lại Word, đối chiếu mọi thao tác và expected từ JSON với nội dung Word; gói ZIP kiểm tra integrity và checksum. HTML dùng cùng dữ liệu được Chrome kiểm đủ150 cards không tràn ngang, đủ bảng bước; đã mở ảnh ca dài nhất mỗi nhóm để xem font và bố cục.

Giới hạn: chưa render/phân trang Word do môi trường thiếu Word/LibreOffice. Kiểm tra HTML không thay thế phân trang Word. Chưa có review độc lập của thành viên; tên reviewer là người được phân công. Không coi kết quả thiết kế là kết quả chạy ứng dụng hoặc nghiệm thu Render. Ngưỡng hiệu năng vẫn là đề xuất chưa được người dùng chốt.
