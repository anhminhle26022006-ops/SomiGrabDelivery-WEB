# W04 — Thiết kế dữ liệu, luồng và API Voucher

## Kế thừa và quy tắc

Nguồn: database/migrations/20261130_sqa_qc_features.sql; VoucherService; OrderQuoteService; CustomerOrderService; public/api/admin/vouchers.php. Thiết kế mô tả chức năng hiện có, không xây lại module hoặc tự thêm chính sách.

Code trim/uppercase,3–40ký tự A–Z/0–9/_/-. VND dùng đồng, USD dùng cent; PERCENT dùng basis points10000=100%. Discount FIXED hoặc floor(subtotal×value/10000), cap theo max_discount nếu có rồi cap subtotal, tổng không âm. Minimum bao gồm biên bằng; starts_at bao gồm biên, ends_at loại trừ. Active và currency phải đúng. Usage tổng và per-customer đếm voucher_redemptions, không chỉ đơn đã giao.

Không có cơ chế tự hoàn lượt sau hủy trong code hiện tại; không tự triển khai rule hoàn lượt chưa được yêu cầu. Một order có tối đa một redemption (UNIQUE order_id). USD voucher không có nghĩa đã mở USD checkout, payment hiện khóa USD.

## Dữ liệu và ERD

```mermaid
erDiagram
 USERS ||--o{ VOUCHERS : created_by
 CUSTOMER_PROFILES ||--o{ VOUCHER_REDEMPTIONS : customer_id
 VOUCHERS ||--o{ VOUCHER_REDEMPTIONS : voucher_id
 ORDERS ||--o| VOUCHER_REDEMPTIONS : order_id_unique
```

vouchers: voucher_id identity,code UNIQUE,title,currency_code,discount_type,discount_value,min_order_minor,max_discount_minor nullable,usage_limit nullable,per_customer_limit,starts_at/ends_at TIMESTAMPTZ,active boolean,created_by FK users,created_at/updated_at. CHECK giá trị không âm/dương theo trường,ends>starts,PERCENT<=10000. usage_limit và per_customer_limit là INTEGER DB: cần chặn overflow ở validation trước SQL.

voucher_redemptions: redemption_id,voucher_id FK,customer_id FK customer_profiles,order_id FK UNIQUE,discount_minor>=0,redeemed_at. Index theo voucher/customer. Không xóa voucher đã có redemption qua API hiện tại.

## Luồng và transaction

```mermaid
flowchart TD
 A[Customer nhập mã] --> B[Preview hoặc quote kiểm tra điều kiện]
 B --> C[Lưu quote snapshot, chưa chiếm lượt]
 C --> D[Create order trong transaction và idempotency key]
 D --> E[Khóa voucher FOR UPDATE]
 E --> F[Kiểm tra lại điều kiện và discount]
 F --> G[Ghi redemption và commit order]
 F --> H[Điều kiện đổi: lỗi, rollback toàn bộ]
```

CustomerOrderService khóa customer/quote; tạo order rồi redeem trong cùng transaction. VoucherService.redeem khóa voucher trước preview lại; nếu discount thay đổi409 VOUCHER_CHANGED; nếu disabled/expired/limit thì422 code tương ứng. Rollback không để order/redemption dở. Retry cùng quote/key trả order cũ không trừ lượt; khác quote cùng key409.

## API spec

- GET admin/vouchers.php: ADMIN + promotion.manage;200 items, tổng dùng; tối đa200, created_at DESC.
- POST admin/vouchers.php: same-origin, ADMIN + promotion.manage, JSON; action CREATE201, UPDATE200, TOGGLE200; audit cùng transaction. Không DELETE.
- CREATE/UPDATE fields: code,title,currency_code VND/USD,discount_type FIXED/PERCENT,discount_value,min_order_minor,nullable max_discount_minor/usage_limit,per_customer_limit,starts_at,ends_at,active boolean. UPDATE cần voucher_id; TOGGLE chỉ action/voucher_id. Trường lạ422 INVALID_FIELDS.
- POST customer/vouchers.php: CUSTOMER order.create; {code,subtotal_minor:string,currency_code};200 voucher/discount. Read-only preview, không redemption; write=false hiện không có origin guard mutation.
- POST customer/quotes.php: QP chuẩn và voucher_code;201 quote(snapshot). Giá phải lấy policy/provider server, không tin subtotal client từ preview khi tạo order.
- POST customer/orders.php: {quote_id}, Idempotency-Key;201 mới,200 retry; redemption chỉ xuất hiện sau tạo order thành công.

Lỗi hợp đồng:422 INVALID_VOUCHER,VOUCHER_UNAVAILABLE,VOUCHER_CURRENCY_MISMATCH,VOUCHER_EXPIRED,VOUCHER_MINIMUM_NOT_MET,VOUCHER_LIMIT_REACHED,VOUCHER_ALREADY_USED;409 VOUCHER_CHANGED hoặc UNIQUE/CONCURRENT_CHANGE;404 voucher admin không tồn tại;401/403 guard;415 JSON_REQUIRED,400 INVALID_JSON,422 INVALID_FIELDS/VALIDATION_ERROR.

## Xác minh trước W05/W06 và nghiệm thu

Dùng PHP8.3; session/role/permission và DB fixture thật; không route test production. Tái hiện lỗi ngày parse/rollover/thiếu timezone và INTEGER overflow trước sửa. Kiểm discount/cap/rounding/thời gian/limits, retry/race cuối lượt, total0 NO_CHARGE. UI timezone/USD/toggle và API audit phải có kết quả thật riêng. Không áp migration trên DB thật/dùng chung.
