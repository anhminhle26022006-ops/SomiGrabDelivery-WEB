# W16 — Regression và retest
Các lỗi có trong bug-log.json đã có retest tự động; CI cuối thành công. Giữ evidence trước/sau, kể cả lần CI thất bại. Rating thêm khóa shipper để tuần tự hóa tổng hợp điểm; concurrency đã kiểm tra sau sửa, không khẳng định đã tái hiện lỗi race trên baseline.

Kết quả có thể đối chiếu: voucher service24, concurrency16; Rating service37, concurrency11, browser15; chatbot transport30, browser11; voucher browser8; HTTP58; tích hợp ba module15 assertions. Các số này là assertions/checks thuộc script, không cộng thành 150 ca thiết kế.

Bộ 150 test case chi tiết vẫn giữ nguyên lịch sử thiết kế. execution-coverage.json là đăng ký phạm vi bằng chứng một phần, chưa đánh dấu toàn bộ ca PASS. Cần chạy từng bước và dữ liệu/biến thể trước khi nghiệm thu ca đầy đủ. Chưa đo tải; ngưỡng hiệu năng đang là đề xuất, chưa được duyệt.
