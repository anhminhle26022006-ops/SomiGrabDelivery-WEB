# Báo cáo QA/QC theo `QAQC_updated.xlsx`

Ngày rà soát: 08/12/2026  
Nhánh: `MINH-ANH`  
Phạm vi: kiểm thử và cải thiện chất lượng hệ thống đang có. Workbook và tài liệu kèm theo là nguồn mô tả phạm vi; chúng không thay thế yêu cầu trực tiếp của người dùng. Workbook cập nhật ghi rõ không phát triển thêm chức năng nghiệp vụ.

## Mốc Git

- Đã fetch remote và cập nhật con trỏ local `main`/`dev` theo `origin/main`/`origin/dev`.
- Đã cập nhật `MINH-ANH` bằng cả hai nhánh. Merge `dev` cần xử lý xóa/sửa tại `tests/person1_backend.php`; đã giữ bản từ `dev`.
- Đã giữ 7 commit local cũ của `dev` tại `backup/dev-before-sync-20261208` trước đồng bộ.
- Sau đó đưa vào `MINH-ANH` các commit QA phù hợp về voucher, rating, chatbot FAQ, kiểm tra đầu vào, CI và test; không đưa commit bổ sung tra cứu đơn hàng qua chatbot vì đó là chức năng nghiệp vụ ngoài phạm vi workbook.
- `MINH-ANH` hiện có các commit QA cục bộ, chưa push; chưa có GitHub Actions run cho HEAD hiện tại.

## Kết quả chạy được trên máy này

| Kiểm tra | Kết quả | Giới hạn |
|---|---:|---|
| PHP syntax | 255 file qua `php -l` | PHP cài trên máy là 8.0.30; workflow dự án yêu cầu 8.3 |
| JavaScript syntax | 50 file qua `node --check` | Không thay thế kiểm tra trình duyệt |
| Domain entity | 136 assertions PASS | Unit thuần, không dùng DB |
| Voucher input | 22 assertions PASS | Validation thuần, không gọi API |
| Chatbot transport/prompt | 30 assertions PASS | Mock transport; không gọi Gemini thật, không xác minh ngữ nghĩa model |
| PostgreSQL / HTTP / concurrency | Chưa chạy | XAMPP PHP thiếu `pdo_pgsql`; không kết nối DB trong `.env` |
| Browser | Chưa chạy | Chưa cài `tests/browser/node_modules`/Playwright browser |
| PHPStan, SonarQube, JMeter, OWASP ZAP | Chưa chạy | Công cụ chưa có trên máy; không có staging riêng đã xác nhận |

Không chạy thao tác ghi lên Render hoặc dịch vụ bên ngoài. Không đọc/in giá trị bí mật trong `.env`.

## Trạng thái các đầu việc workbook W01–W25

“Đã có artefact” không đồng nghĩa “đã chạy/đã nghiệm thu”. Chỉ đánh dấu hoàn tất phần có bằng chứng nêu trên.

| ID | Trạng thái hiện tại | Bằng chứng / phần còn thiếu |
|---|---|---|
| W01 | Đã khảo sát cục bộ | Repo, nhánh, PHP/extensions và cách chạy đã kiểm tra; DB runtime thiếu driver PostgreSQL |
| W02 | Đã có theo workbook | Workbook ghi xong; các ghi chú hiện trạng rating/order có trong hồ sơ bàn giao cũ |
| W03 | Đã có theo workbook | Workbook ghi xong; tiếp tục dùng test plan và tiêu chí đã có |
| W04 | Chưa hoàn tất | Cần kiểm kê chức năng Customer/Shipper/Admin theo phiên bản sau merge |
| W05 | Chưa hoàn tất | Cần hoàn chỉnh ma trận kịch bản riêng cho Customer và kết quả chạy |
| W06 | Chưa hoàn tất | Cần ma trận kịch bản Shipper/Admin và kết quả chạy |
| W07 | Một phần | Có kiểm tra cú pháp/unit; chưa có kiểm thử UI toàn hệ thống, bug log/evidence đầy đủ |
| W08 | Đã chuẩn bị, chưa chạy | Có Postman collection kiểm tra read-only voucher list/preview và review detail; cần test accounts/session cookie và test server |
| W09 | Bị chặn | Không có `pdo_pgsql`; chưa có PostgreSQL fixture cục bộ khả dụng |
| W10 | Bị chặn | Có kiểm thử Playwright trong repo, nhưng không phải Selenium và chưa cài/chạy browser |
| W11 | Một phần | Voucher input và chatbot mock PASS; rating/browser/DB và Gemini live chưa chạy |
| W12 | Một phần | Git workflow/checklist đã có; chưa tạo PR hoặc có peer review thật |
| W13 | Đã cấu hình, chưa xác minh trên HEAD | Workflow đặt ở `.github/workflows/ci.yml`; cần push để GitHub Actions chạy |
| W14 | Một phần | Unit và syntax cục bộ chạy; API/DB/static analysis chưa chạy |
| W15 | Bị chặn | Cần PostgreSQL test schema cho tích hợp liên module |
| W16 | Một phần | Đã áp dụng một số sửa lỗi QA có sẵn và chạy lại unit phù hợp; chưa có bug log/retest toàn hệ thống |
| W17 | Chưa triển khai | Chưa xác nhận staging riêng/credential triển khai; không deploy lên môi trường dùng chung |
| W18 | Một phần | Có tài liệu cũ và báo cáo này; chưa đóng gói demo/evidence ZIP mới hoặc nghiệm thu |
| W19 | Bị chặn | Chưa có JMeter và staging được phép chạy tải |
| W20 | Chưa chạy | SonarQube server/scanner chưa có; PHPStan cũng chưa chạy cục bộ |
| W21 | Chưa chạy | Chưa có OWASP ZAP/Postman; không active-scan môi trường live |
| W22 | Bị chặn | UI/API/DB tích hợp cần DB fixture và browser chưa sẵn sàng |
| W23 | Một phần | Unit liên quan đã chạy lại; regression UI/DB chưa thể chạy |
| W24 | Một phần | Có số liệu thật cho lint/unit cục bộ; chưa có log toàn pipeline để tính metric tổng thể |
| W25 | Chưa hoàn tất | Chưa có reviewer đồng đội xác nhận; không giả lập review người thật |

## Cổng tiếp tục

Để đóng các mục bị chặn cần PHP 8.3 với `pdo_pgsql`, PostgreSQL fixture tách biệt, cài Playwright hoặc môi trường Selenium được nhóm chọn, và quyền truy cập GitHub để chạy workflow trên commit đã push. JMeter/ZAP chỉ chạy khi có staging được phép kiểm thử. Sau khi có môi trường, chạy workflow CI và cập nhật từng dòng bằng log/artifact thực; không chuyển trạng thái sang PASS chỉ dựa trên tài liệu hoặc test mock.
