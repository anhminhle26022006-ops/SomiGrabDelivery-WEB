# SomiGrabDelivery — EXP01

Phạm vi bản cập nhật gồm các liên kết thay đổi theo [RTM và Test Register V4](https://drive.google.com/drive/folders/1tGmj-uWK0TqbV0kckzgWUEi91YrW0Dwv). Trạng thái dưới đây là kết quả lịch sử của từng ca. Việc thêm liên kết không thay thế kiểm thử hay xác nhận của reviewer.

## Truy vết hai chiều

| Mã ca | Yêu cầu trực tiếp sau cập nhật | Điều kiện cần kiểm tra | Kết quả V4 |
|---|---|---|---|
| TC-R-002 | R01, R03, R04, NFR-02 | Sau commit, một review 5 sao có COUNT = 1 và AVG = 5,00 trên hồ sơ Shipper. | Pass |
| TC-R-036 | R02, R04, NFR-02 | Hai yêu cầu đồng thời trên một đơn chỉ tạo một review. Tổng số và điểm chỉ cập nhật một lần. | Pass |
| TC-R-037 | R04, NFR-02 | Hai đơn cùng Shipper được đánh giá đồng thời. COUNT = 2 và AVG = 4,00 ở cả SQL và hồ sơ. | Pass |
| TC-R-038 | R04, NFR-02 | Rollback không để lại review mới. Tổng số và điểm trung bình trở về giá trị trước giao dịch. | Pass |
| TC-FULL-080 | SYS-03, SYS-01 | Kiểm tra quyền đọc và ghi chéo tài khoản giữa Customer, Shipper và Admin. Khi từ chối, dữ liệu phải giữ nguyên. | Partial |

**NFR-02.** Đối chiếu số lượng và điểm trung bình của hồ sơ Shipper với `order_reviews` sau commit hoặc rollback. Bốn ca Rating trên là minh chứng trực tiếp thay cho các liên kết thanh toán. Nguồn là CI #57, build `92316dfc`, run `48522627484`. Xem [kiểm thử giao dịch](tests/customer_reviews.php) và [kiểm thử đồng thời](tests/customer_reviews_concurrency.php).

**SYS-01.** Giữ TC-FULL-069, TC-FULL-070 và TC-FULL-071. Thêm TC-FULL-080 bên cạnh liên kết SYS-03 hiện có. Ba Pass và một Partial nên SYS-01 vẫn chưa xác minh đầy đủ. Ca 080 chỉ được đếm một lần trong bộ mở rộng. Build đã chạy là `cd5e57313b2a`, bản lưu [minh chứng TC-FULL-080](https://github.com/anhminhle26022006-ops/SomiGrabDelivery-WEB/blob/e3afde59de42b746c3acd28f2eafb925b5748a2a/docs/test-execution-2026-12-11-full-retest/TC-FULL-080.json) nằm ở commit khác.

## Mốc so sánh trước khi sửa BUG-03

Chốt mã nguồn trước sửa tại `main` — `70b95e73b21687653482056936a25df9d3be2284`. Dùng SHA cố định dù nhánh tiếp tục thay đổi. Đây là mốc cho phép đo mới, không gán kết quả CI #57 hoặc TC-FULL cho mốc này.

Tạo nhánh sửa từ SHA trên. Ghi lại kết quả trước sửa với tài khoản thử nghiệm bị khóa, sau đó chạy cùng kịch bản trên commit chỉ sửa BUG-03. Giữ nguyên dữ liệu khởi tạo, cấu hình, môi trường và công cụ. So sánh mã HTTP và nội dung phản hồi đã ẩn dữ liệu nhạy cảm. Kiểm tra hồi quy đăng nhập hợp lệ. Lưu SHA sau sửa, log và xác nhận kiểm thử độc lập trước khi đóng lỗi.
