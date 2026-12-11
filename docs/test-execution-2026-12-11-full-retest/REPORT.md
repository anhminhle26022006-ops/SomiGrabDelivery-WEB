# Kết quả kiểm thử SOMI

Commit kiểm thử: `cd5e57313b2a18b369409f4f6fd3cae0cd215b42` · nhánh `dev` · không sửa source được Git theo dõi.

80 dòng kết quả: **73 Pass · 3 Fail · 4 Partial**.

Cách ghi nhận: 52 ca có trace riêng; 27 ca đối chiếu assertion/bộ regression thực sự đã chạy; 1 ca dùng ma trận UI. Không coi Excel hoặc chạy lại CI là bằng chứng thực thi 80 ca độc lập.

Môi trường: PostgreSQL mới chỉ lắng nghe loopback `127.0.0.1:55439`, database `somi_full_test`; PHP 8.3.37; Chrome/Playwright; storage tạm. Provider thanh toán/bản đồ/mail được inject hoặc mock trong fixture. Không có chuyển tiền/gửi email thật. Các server/cluster của đợt chạy được dừng sau mỗi lượt.

Nguồn: workbook blob `b8ef282bf4f110080bc571d1f2d0ef5df0a1157f`, sheet `Test case Register`, dòng 158–237. Bản nguồn giữ nguyên tại [source.xlsx](source.xlsx).

## person3_backend

Bộ gốc: **FAIL**, `Ticket not found` khi gọi listing Admin mà thiếu role. Bản fixture bổ sung: **PASS**. Xem [person3_backend.stderr.log](person3_backend.stderr.log), [person3_backend.supplement.stdout.log](person3_backend.supplement.stdout.log) và [person3_backend.fixture.patch](person3_backend.fixture.patch).

## shipper_matching

Bộ gốc: **FAIL**, expectation deadline 60 giây không còn khớp open dispatch. Matching mới và race accept đồng thời đạt; TC-FULL-039 vẫn Fail so với Excel. Xem [shipper_matching.stderr.log](shipper_matching.stderr.log) và [open_dispatch_race.stdout.log](open_dispatch_race.stdout.log).

## shipper_policy_workflows

Bộ gốc: **FAIL**, `ARRIVAL_REQUIRED`. Fixture bổ sung ghi GPS/arrival rồi chạy tiếp: **PASS**. Xem [shipper_policy_workflows.stderr.log](shipper_policy_workflows.stderr.log), [shipper_policy_workflows.supplement.stdout.log](shipper_policy_workflows.supplement.stdout.log) và [shipper_policy_workflows.fixture.patch](shipper_policy_workflows.fixture.patch).

## TC-FULL-001 đến TC-FULL-080

Pass chỉ áp dụng cho phạm vi đã nêu trong log. Partial giữ rõ bước/điều kiện chưa được xác nhận; local service pass không thay thế staging/browser E2E.

| Ca | Kết quả | Tên ca | Log |
|---|---|---|---|
| TC-FULL-001 | PASS | Đăng ký tài khoản hợp lệ | [cases/TC-FULL-001.log](cases/TC-FULL-001.log) |
| TC-FULL-002 | PASS | Từ chối dữ liệu đăng ký thiếu hoặc sai định dạng | [cases/TC-FULL-002.log](cases/TC-FULL-002.log) |
| TC-FULL-003 | PASS | Từ chối đăng ký trùng định danh | [cases/TC-FULL-003.log](cases/TC-FULL-003.log) |
| TC-FULL-004 | PASS | Xác minh email và số điện thoại bằng mã hợp lệ | [cases/TC-FULL-004.log](cases/TC-FULL-004.log) |
| TC-FULL-005 | PASS | Từ chối mã xác minh sai, hết hạn hoặc dùng lại | [cases/TC-FULL-005.log](cases/TC-FULL-005.log) |
| TC-FULL-006 | PASS | Đăng nhập đúng/sai thông tin và đăng xuất | [cases/TC-FULL-006.log](cases/TC-FULL-006.log) |
| TC-FULL-007 | PASS | Đặt lại mật khẩu bằng token một lần | [cases/TC-FULL-007.log](cases/TC-FULL-007.log) |
| TC-FULL-008 | PASS | Đổi mật khẩu cần mật khẩu hiện tại hợp lệ | [cases/TC-FULL-008.log](cases/TC-FULL-008.log) |
| TC-FULL-009 | PASS | Đọc và cập nhật hồ sơ đúng chủ tài khoản | [cases/TC-FULL-009.log](cases/TC-FULL-009.log) |
| TC-FULL-010 | PASS | Tải avatar đúng định dạng và giới hạn kích thước | [cases/TC-FULL-010.log](cases/TC-FULL-010.log) |
| TC-FULL-011 | PASS | Gửi và duyệt yêu cầu quốc tịch | [cases/TC-FULL-011.log](cases/TC-FULL-011.log) |
| TC-FULL-012 | PASS | Tạo, cập nhật, đặt mặc định và xóa địa chỉ | [cases/TC-FULL-012.log](cases/TC-FULL-012.log) |
| TC-FULL-013 | PASS | Ngăn truy cập địa chỉ của customer khác | [cases/TC-FULL-013.log](cases/TC-FULL-013.log) |
| TC-FULL-014 | PASS | Tra cứu địa chỉ qua bản đồ với kết quả và kết quả rỗng | [cases/TC-FULL-014.log](cases/TC-FULL-014.log) |
| TC-FULL-015 | PASS | Từ chối tọa độ và địa chỉ vượt biên | [cases/TC-FULL-015.log](cases/TC-FULL-015.log) |
| TC-FULL-016 | PASS | Hiển thị danh mục kiện hàng đang hoạt động | [cases/TC-FULL-016.log](cases/TC-FULL-016.log) |
| TC-FULL-017 | PASS | Báo giá theo loại kiện, khối lượng và tuyến đường | [cases/TC-FULL-017.log](cases/TC-FULL-017.log) |
| TC-FULL-018 | PASS | Kiểm tra biên khối lượng, khoảng cách và vùng phục vụ | [cases/TC-FULL-018.log](cases/TC-FULL-018.log) |
| TC-FULL-019 | PASS | Giữ báo giá nhất quán khi thời tiết/provider lỗi | [cases/TC-FULL-019.log](cases/TC-FULL-019.log) |
| TC-FULL-020 | PASS | Báo giá phản ánh currency và lựa chọn đơn vị | [cases/TC-FULL-020.log](cases/TC-FULL-020.log) |
| TC-FULL-021 | PASS | Tạo đơn từ quote hợp lệ | [cases/TC-FULL-021.log](cases/TC-FULL-021.log) |
| TC-FULL-022 | PASS | Từ chối giá hoặc quyền sở hữu bị giả mạo | [cases/TC-FULL-022.log](cases/TC-FULL-022.log) |
| TC-FULL-023 | PASS | Đặt lịch lấy hàng trong và ngoài khoảng cho phép | [cases/TC-FULL-023.log](cases/TC-FULL-023.log) |
| TC-FULL-024 | PASS | Danh sách và chi tiết đơn chỉ hiện đơn của mình | [cases/TC-FULL-024.log](cases/TC-FULL-024.log) |
| TC-FULL-025 | PASS | Hủy đơn trước/sau khi có shipper | [cases/TC-FULL-025.log](cases/TC-FULL-025.log) |
| TC-FULL-026 | PASS | Theo dõi vị trí và trạng thái đơn | [cases/TC-FULL-026.log](cases/TC-FULL-026.log) |
| TC-FULL-027 | PASS | Checkout dùng số tiền phía server và đúng phương thức | [cases/TC-FULL-027.log](cases/TC-FULL-027.log) |
| TC-FULL-028 | PASS | Từ chối callback sai chữ ký, sai số tiền hoặc sai đơn | [cases/TC-FULL-028.log](cases/TC-FULL-028.log) |
| TC-FULL-029 | PASS | Callback thanh toán gửi lặp là idempotent | [cases/TC-FULL-029.log](cases/TC-FULL-029.log) |
| TC-FULL-030 | PASS | Đơn miễn phí không gọi cổng thanh toán | [cases/TC-FULL-030.log](cases/TC-FULL-030.log) |
| TC-FULL-031 | PASS | Hoàn tiền đúng số tiền khi hủy và không hoàn hai lần | [cases/TC-FULL-031.log](cases/TC-FULL-031.log) |
| TC-FULL-032 | PASS | Nộp hồ sơ đăng ký shipper hợp lệ và thiếu dữ liệu | [cases/TC-FULL-032.log](cases/TC-FULL-032.log) |
| TC-FULL-033 | PASS | KYC từ chối file sai MIME, quá cỡ hoặc truy cập chéo | [cases/TC-FULL-033.log](cases/TC-FULL-033.log) |
| TC-FULL-034 | PASS | Admin duyệt/từ chối KYC và ghi lịch sử | [cases/TC-FULL-034.log](cases/TC-FULL-034.log) |
| TC-FULL-035 | PASS | Thêm và thay đổi tài khoản ngân hàng shipper | [cases/TC-FULL-035.log](cases/TC-FULL-035.log) |
| TC-FULL-036 | PASS | Bật/tắt trạng thái sẵn sàng nhận đơn | [cases/TC-FULL-036.log](cases/TC-FULL-036.log) |
| TC-FULL-037 | PASS | Matching theo vùng, năng lực và chính sách | [cases/TC-FULL-037.log](cases/TC-FULL-037.log) |
| TC-FULL-038 | PASS | Chặn hai shipper cùng nhận một đơn đồng thời | [cases/TC-FULL-038.log](cases/TC-FULL-038.log) |
| TC-FULL-039 | FAIL | Từ chối shipper sai quyền hoặc offer hết hạn | [cases/TC-FULL-039.log](cases/TC-FULL-039.log) |
| TC-FULL-040 | PASS | Đi qua các trạng thái giao hàng theo đúng thứ tự | [cases/TC-FULL-040.log](cases/TC-FULL-040.log) |
| TC-FULL-041 | PASS | GPS arrival trong/ngoài vùng và dữ liệu lỗi | [cases/TC-FULL-041.log](cases/TC-FULL-041.log) |
| TC-FULL-042 | PASS | Tải và đọc bằng chứng giao hàng an toàn | [cases/TC-FULL-042.log](cases/TC-FULL-042.log) |
| TC-FULL-043 | PASS | Không hoàn tất giao hàng khi thiếu điều kiện bắt buộc | [cases/TC-FULL-043.log](cases/TC-FULL-043.log) |
| TC-FULL-044 | PASS | Quy trình giao thất bại, hủy và hoàn hàng | [cases/TC-FULL-044.log](cases/TC-FULL-044.log) |
| TC-FULL-045 | PASS | Đơn đã hoàn hàng không được đánh giá như đơn giao thành công | [cases/TC-FULL-045.log](cases/TC-FULL-045.log) |
| TC-FULL-046 | PASS | Tổng đơn, trạng thái và lịch sử đúng dữ liệu | [cases/TC-FULL-046.log](cases/TC-FULL-046.log) |
| TC-FULL-047 | PASS | Tính earnings, phí và số dư payout | [cases/TC-FULL-047.log](cases/TC-FULL-047.log) |
| TC-FULL-048 | PASS | Đọc và đánh dấu thông báo shipper | [cases/TC-FULL-048.log](cases/TC-FULL-048.log) |
| TC-FULL-049 | PASS | Chặn workspace và action admin khi thiếu quyền | [cases/TC-FULL-049.log](cases/TC-FULL-049.log) |
| TC-FULL-050 | PASS | Tìm kiếm, lọc và phân trang người dùng | [cases/TC-FULL-050.log](cases/TC-FULL-050.log) |
| TC-FULL-051 | PASS | Khóa/mở tài khoản và bảo vệ session | [cases/TC-FULL-051.log](cases/TC-FULL-051.log) |
| TC-FULL-052 | PASS | Xử lý yêu cầu quốc tịch có phân quyền | [cases/TC-FULL-052.log](cases/TC-FULL-052.log) |
| TC-FULL-053 | PASS | Admin xem và thực hiện thao tác vận hành đơn | [cases/TC-FULL-053.log](cases/TC-FULL-053.log) |
| TC-FULL-054 | PASS | Sửa chính sách giá và kiểm tra hiệu lực | [cases/TC-FULL-054.log](cases/TC-FULL-054.log) |
| TC-FULL-055 | PASS | Tạo/sửa/bật/tắt danh mục kiện hàng | [cases/TC-FULL-055.log](cases/TC-FULL-055.log) |
| TC-FULL-056 | PASS | Xem hồ sơ và xử lý vi phạm/hủy của shipper | [cases/TC-FULL-056.log](cases/TC-FULL-056.log) |
| TC-FULL-057 | PASS | Dashboard, notifications và work queue cập nhật đúng | [cases/TC-FULL-057.log](cases/TC-FULL-057.log) |
| TC-FULL-058 | PASS | Xem payment và đối chiếu tổng giao dịch | [cases/TC-FULL-058.log](cases/TC-FULL-058.log) |
| TC-FULL-059 | PASS | Duyệt và đối soát refund | [cases/TC-FULL-059.log](cases/TC-FULL-059.log) |
| TC-FULL-060 | PASS | Duyệt tài khoản ngân hàng và đối soát payout | [cases/TC-FULL-060.log](cases/TC-FULL-060.log) |
| TC-FULL-061 | PASS | Tạo, xem và retry payout không trùng | [cases/TC-FULL-061.log](cases/TC-FULL-061.log) |
| TC-FULL-062 | PASS | Tiếp nhận và trả lời ticket hỗ trợ | [cases/TC-FULL-062.log](cases/TC-FULL-062.log) |
| TC-FULL-063 | PARTIAL | Xem và xử lý review theo chính sách | [cases/TC-FULL-063.log](cases/TC-FULL-063.log) |
| TC-FULL-064 | PASS | Audit log ghi actor, action, target và thời gian | [cases/TC-FULL-064.log](cases/TC-FULL-064.log) |
| TC-FULL-065 | PASS | Email verification/reset và log gửi thư an toàn | [cases/TC-FULL-065.log](cases/TC-FULL-065.log) |
| TC-FULL-066 | PASS | Job queue retry, dead-letter và chống chạy đồng thời | [cases/TC-FULL-066.log](cases/TC-FULL-066.log) |
| TC-FULL-067 | PASS | Lịch tác vụ, email logs và tác vụ person3 | [cases/TC-FULL-067.log](cases/TC-FULL-067.log) |
| TC-FULL-068 | PASS | Thời tiết provider thành công, timeout và cache | [cases/TC-FULL-068.log](cases/TC-FULL-068.log) |
| TC-FULL-069 | PASS | Chặn đọc file riêng tư khi không có quyền | [cases/TC-FULL-069.log](cases/TC-FULL-069.log) |
| TC-FULL-070 | PASS | Kiểm tra upload MIME, kích thước và tên file | [cases/TC-FULL-070.log](cases/TC-FULL-070.log) |
| TC-FULL-071 | PASS | Kiểm tra lỗi, Origin và giới hạn payload | [cases/TC-FULL-071.log](cases/TC-FULL-071.log) |
| TC-FULL-072 | PASS | Đổi vi/en và giữ lựa chọn giữa các workspace | [cases/TC-FULL-072.log](cases/TC-FULL-072.log) |
| TC-FULL-073 | PASS | Kiểm tra trang chính desktop, tablet và mobile | [cases/TC-FULL-073.log](cases/TC-FULL-073.log) |
| TC-FULL-074 | FAIL | Dùng bàn phím và trình đọc nhãn cho form trọng yếu | [cases/TC-FULL-074.log](cases/TC-FULL-074.log) |
| TC-FULL-075 | FAIL | Thông báo đọc/chưa đọc đúng owner ở ba workspace | [cases/TC-FULL-075.log](cases/TC-FULL-075.log) |
| TC-FULL-076 | PASS | Chạy migration từ schema mới và schema đang dùng | [cases/TC-FULL-076.log](cases/TC-FULL-076.log) |
| TC-FULL-077 | PASS | Khởi động với cấu hình đủ/thiếu và kiểm tra secret | [cases/TC-FULL-077.log](cases/TC-FULL-077.log) |
| TC-FULL-078 | PARTIAL | Kiểm tra route và migration sau triển khai trên staging an toàn | [cases/TC-FULL-078.log](cases/TC-FULL-078.log) |
| TC-FULL-079 | PARTIAL | Luồng customer đặt đơn đến shipper giao và admin theo dõi | [cases/TC-FULL-079.log](cases/TC-FULL-079.log) |
| TC-FULL-080 | PARTIAL | Rà soát truy cập chéo customer, shipper và admin | [cases/TC-FULL-080.log](cases/TC-FULL-080.log) |

## Ca chưa đủ điều kiện kết luận Pass

- **TC-FULL-063**: Đã kiểm tra list/filter/RBAC và từ chối sửa điểm qua API read-only. Chưa có thao tác moderation được hỗ trợ/được xác định để xác nhận toàn bộ bước moderation/audit trong Excel.
- **TC-FULL-078**: Chỉ smoke ứng dụng local đúng checkout; chưa có remote staging deployment/commit endpoint và provider sandbox được triển khai.
- **TC-FULL-079**: Luồng local cùng một order đã đạt qua service thật; pricing/payment/mail được inject, proof là metadata fixture. Chưa chạy staging + browser handoff ba vai trò như điều kiện Excel.
- **TC-FULL-080**: Local service ownership matrix với hai người dùng mỗi vai trò đã đạt, cùng HTTP owner/RBAC ở các ca khác. Chưa chạy toàn bộ UI/API matrix trên staging riêng.

## Phát hiện và dữ liệu chi tiết

[BUGS.md](BUGS.md) · [execution-results.csv](execution-results.csv) · [execution-results.json](execution-results.json)

UI: 72/72 tổ hợp responsive và 48/48 tổ hợp Voucher/Rating/Chatbot đạt với API mock. Đã xác nhận vi/en qua reload/chuyển workspace và định dạng tiền/ngày. Lỗi accessibility đăng nhập được ghi riêng, không bị che bởi tổng UI Pass.

Các lần lỗi do harness được lưu trong thư mục attempt tương ứng; kết quả gốc và kết quả bổ sung không được gộp thành một lần chạy Pass.
