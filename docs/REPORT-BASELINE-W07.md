# Ghi chú trình bày báo cáo: baseline trước nâng cấp Rating

Ngày ghi nhận: 05/12/2026. Căn cứ: người dùng xác nhận cách trình bày trong cuộc trao đổi.

## Mốc bắt đầu của đợt công việc

Đợt thực hiện 7 ngày từ 03–09/12/2026 bắt đầu từ project có sẵn, tại thời điểm chưa thực hiện nâng cấp W07. Project đã có Rating cơ bản; W07 là kết quả nâng cấp trong đợt này. Không trình bày project là đã hoàn thành nâng cấp W07 ngay từ đầu đợt.

Baseline mã nguồn trước W07: nhánh dev, commit e0382efaddd026c701183a18eac96f0226ceac07. Thay đổi W07 được thực hiện ngày 04/12/2026 trên local. Trạng thái deploy/review/nghiệm thu phải cập nhật theo bằng chứng tại ngày lập báo cáo, không mặc định đã hoàn thành.

## Phân biệt chức năng có sẵn và phần nâng cấp

Trước W07 đã có: API gửi sao/nhận xét; kiểm tra chủ đơn; chỉ đơn DELIVERED có assignment COMPLETED được đánh giá; mỗi đơn một đánh giá; lưu và tổng hợp điểm shipper.

W07 bổ sung hoặc sửa: tách Rating khỏi simulator và script demo; khóa theo shipper để cập nhật aggregate khi nhiều đơn đánh giá đồng thời; thao tác sao bằng bàn phím; khóa trường khi đang gửi; giữ bản nháp khi lỗi; đọc lại review gốc khi tab khác đã gửi.

Quy tắc đơn hoàn thành và mỗi đơn một lần là quy tắc được kế thừa và kiểm chứng lại, không được ghi là chức năng lần đầu xây dựng ở W07.

## Trình tự trình bày

1. W01/W02: khảo sát project và Rating trước nâng cấp, ghi hiện trạng và gap list.
2. W03: xác định yêu cầu, backlog, tiêu chí chất lượng và thiết kế test case cho phần nâng cấp cùng regression.
3. W07: trình bày thay đổi đã thực hiện, đối chiếu trước/sau.
4. W08: trình bày việc kiểm chứng phần nâng cấp và các quy tắc cũ cần giữ.
5. Bàn giao: ghi phiên bản sau nâng cấp, kết quả thực thi, môi trường và các phần chưa nghiệm thu.

Đây là trình tự logic của công việc. Ngày tạo/chỉnh tài liệu phải dùng ngày thực tế; không ghi lùi ngày để tạo cảm giác test case đã được viết trước khi nâng cấp. Bộ 150 ca chi tiết được tổng hợp ngày 05/12/2026 và để NOT RUN. Kết quả kiểm thử W07 chạy ngày 04/12/2026 được ghi riêng; không tự chuyển thành PASS cho các ca mới.

## Đoạn dùng trong báo cáo

“Nhóm thực hiện đợt nâng cấp trên nền tảng SOMI Grab Delivery đã có sẵn. Tại mốc khảo sát ban đầu, hệ thống đã cung cấp chức năng Rating cơ bản và các quy tắc chỉ đánh giá đơn giao hoàn thành, mỗi đơn một lần. Trong W07, nhóm kế thừa chức năng này và cải thiện việc tách giao diện khỏi mô phỏng demo, cập nhật điểm khi có đánh giá đồng thời, thao tác bằng bàn phím và xử lý lỗi/gửi trùng. Các kiểm thử liên quan kiểm chứng cả phần nâng cấp và tính đúng đắn của quy tắc được giữ lại. Báo cáo phân biệt rõ hiện trạng trước nâng cấp, thay đổi đã thực hiện và kết quả kiểm thử sau nâng cấp.”

## Sử dụng ảnh và minh chứng

Ảnh hiện trạng W02 phải ghi rõ thuộc phiên bản trước W07. Ảnh sau sửa dùng làm minh chứng kết quả W07, không đặt lại thành ảnh khảo sát ban đầu. Ảnh dùng API mock phải ghi rõ mock/local; không trình bày là dữ liệu thật trên Render. Không xóa hoặc thay đổi các kết quả lịch sử để khớp câu chuyện báo cáo.
