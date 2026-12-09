# W09 — Thiết kế Chatbot và nguồn FAQ

Ngày xác minh06/12/2026. Kế thừa GeminiSupportService/public/api/customer/assistant.php/customer/assistant.js; không thêm quyền xem/sửa đơn hoặc refund cho chatbot.

## Phạm vi và FAQ version

FAQ nguồn duy nhất trong GeminiSupportService::FAQ,8nhóm: tạo đơn,báo giá,thanh toán,theo dõi,hủy,voucher,đánh giá,hỗ trợ. Báo giá phụ thuộc tuyến/policy/thời điểm/thời tiết. Thanh toán chỉ xác nhận qua provider hợp lệ. Voucher áp ở quote. Review sau giao xong. Ngoài FAQ: nói không chắc và dẫn Hỗ trợ. Không bịa giá/mã voucher/trạng thái riêng hoặc nói đã thực hiện hủy/refund.

## Luồng và hợp đồng

```mermaid
flowchart LR
 UI[UI Chat Customer] --> G[POST assistant.php: session/role/quyền/origin/JSON]
 G --> L[Đọc app_language của user]
 L --> S[FAQ + system instruction + message]
 S --> API[Gemini Interactions API]
 API --> P[Chỉ model_output/text; giới hạn4000ký tự]
 P --> UI
```

POST {message:string}, max1500ký tự sau trim; body max8192bytes; không trường lạ/nested. CUSTOMER support.read_own, same-origin. Success200 {answer}; lỗi401/403/400/413/415/422 từ guard/input; cấu hình/provider503 với code cụ thể. Backend chỉ đọc app_language, không chuyển order/account data tới model.

API chính thức đã đối chiếu: https://aistudio.google.com/docs/interactions-overview và https://aistudio.google.com/api-reference/interactions-api . Request /v1beta/interactions có model,input,system_instruction,store=false; response steps với model_output/content/text. Model mặc định hiện có gemini-3.8-flash có trong tài liệu; không tự đổi model. GEMINI_MODEL cấu hình từ backend; key x-goog-api-key không nằm frontend.

## Xác minh trước W10 và thay đổi dự kiến

Giữ FAQ/endpoint/model hiện có. Thêm transport dependency để unit test thật không gọi provider; default vẫn HTTPS. Chặn response hỏng/shape lạ/status thất bại, giữ giới hạn output. Không ghi raw provider body hoặc curl error có thể chứa dữ liệu vào log. UI phải từ chối200 JSON thiếu answer, hiển thị text an toàn và không kẹt pending; bổ sung bản dịch UI theo cơ chế i18n có sẵn.

Local GEMINI_API_KEY đang thiếu. Kiểm thử mock chỉ chứng minh wiring/parse/error/UI và prompt contract; không chứng minh model thật đáp đúng FAQ hoặc chống injection. Live semantic3lượt/câu cần test key/quota và môi trường riêng; thiếu thì BLOCKED, không fallback giả FAQ hoặc ghi đạt.

## Đầu ra

FAQ/prompt contract có nguồn, luồng/API spec, unit fixtures cho provider timeout/429/JSON/empty/shape, browser payload/error/XSS/VI-EN; trạng thái live provider tách riêng. Store=false chỉ là tùy chọn API, không tự tuyên bố toàn bộ retention ngoài hệ thống bằng0.
