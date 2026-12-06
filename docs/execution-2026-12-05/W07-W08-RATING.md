# W07/W08 — Rating sau nâng cấp và kiểm chứng

Ngày chạy lại06/12/2026, PHP8.3.37. W07 kế thừa patch local đã thực hiện04/12: không xây lại Rating; rule chỉ chủ đơn DELIVERED+COMPLETED và một review/đơn là rule cũ được giữ.

Đã kiểm lại simulator bị loại, keyboard, draft/error/retry, tab trùng và khóa aggregate theo shipper. W08:37/37 service assertions,11/11 concurrency assertions thật,15/15 browser checks và14ảnh mock; HTTP guard/ownership/duplicate thêm trong W05-after.json. Không phát hiện ca W07 thất bại cần sửa mới.

Minh chứng: evidence/W08-service.json,W08-concurrency.json,W08-browser/browser-validation.json và screenshots. Service TEMP rollback, race schema fixture cleanup; browser dùng API/danh tính mock. Không dùng ảnh này thay ảnh baseline W02 và không coi là Render/login E2E.

Người dùng duyệt nghiệm thu; review người thật vẫn chưa xác nhận. Bộ150ca thiết kế giữ NOT RUN lịch sử; register đợt này chỉ ghi assertion/variant có bằng chứng, không coi37+11+15 là toàn bộ44test case Rating đã hoàn tất.
