# W12 — Git workflow và quy tắc review

Áp dụng cho đợt W01–W18, cập nhật06/12/2026. Bản dev là tích hợp; Render hiện có dữ liệu thật/dùng chung. Không merge/push thẳng dev để thử nghiệm; chuẩn bị nhánh codex/w01-w18-quality từ mốc hiện tại e0382efa, giữ thay đổi local. Không force push hoặc gom file untracked không thuộc đợt này.

## Nhánh và PR

Dùng codex/<phạm-vi>, commit mô tả trigger và hành vi sau sửa. PR vào dev ở trạng thái draft trước nghiệm thu; mô tả baseline/các bug đã sửa/test thật và giới hạn. Không coi nhánh có file YAML là CI đã chạy. Không bật auto-merge/deploy khi chưa được người dùng duyệt kết quả cụ thể.

## Review chéo

Voucher: Lê Minh Anh thực hiện, Đinh Thị Anh Thư review. Rating: Đinh Thị Anh Thư thực hiện, Nguyễn Đinh Thảo Nhi review. Chatbot: Nguyễn Đinh Thảo Nhi thực hiện, Lê Minh Anh review. Pipeline/integration Minh Anh điều phối, Thư/Nhi phối hợp. Không tự xác nhận review dưới tên thành viên; người dùng là người duyệt nghiệm thu cuối.

## Checklist trước commit/PR

- Diff chỉ gồm source/test/docs trong scope; không .env,key,cookie,session,runtime,binary tools hoặc scripts phân tích lịch sử không liên quan.
- PHP8.3 và extensions đúng Docker; lint/PHPStan/tests phù hợp chạy đạt, có log; phân biệt mock/DB/HTTP/live model.
- Mọi lỗi được tái hiện trước/sau và có bug ID; regression liên quan đạt, case chưa chạy không ghi PASS.
- Schema test không fallback production; callback/worker/provider không gọi thật; Render chung chỉ đọc.
- Người review kiểm transaction/auth/ownership/money/timezone/race và liên kết evidence; chưa có review thì ghi chưa có.
- Xác minh HEAD/remote, git diff --check, file stage tường minh; không commit tất cả bằng git add .

## Cổng merge

CI/local checks chỉ là bằng chứng kỹ thuật. Live model key/staging chưa có thì giữ giới hạn; không nhận là sản phẩm đã nghiệm thu. Merge/release phải có quyết định của người dùng và ghi build/URL/môi trường. CD không có môi trường riêng thì ghi chưa triển khai ở W17.
