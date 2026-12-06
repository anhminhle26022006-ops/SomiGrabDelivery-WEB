## Vấn đề và hành vi sau sửa

Mô tả trigger, kết quả trước/sau và baseline/commit.

## Kiểm chứng

- [ ] PHP8.3 lint và static analysis
- [ ] Unit/service/HTTP/browser/race phù hợp
- [ ] Log/evidence gắn đúng build; mock và live tách rõ
- [ ] Không secret/PII/runtime trong diff hoặc artifact
- [ ] DB/provider test cô lập; không ghi Render chung

## Review và giới hạn

Người thực hiện/reviewer theo module; chưa có review người thật thì ghi rõ. Các ca NOT RUN/BLOCKED và điều kiện bổ sung phải liệt kê. Người dùng duyệt nghiệm thu trước merge/deploy.
