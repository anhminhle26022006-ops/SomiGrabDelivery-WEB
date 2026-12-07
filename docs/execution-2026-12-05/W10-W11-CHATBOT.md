# W10/W11 — Chatbot tích hợp và kiểm thử

Ngày thực hiện06/12/2026. Kế thừa Interactions API/model/FAQ đã có, không chuyển sang nhà cung cấp mới. GeminiSupportService nhận transport tùy chọn qua constructor để test; HTTP endpoint không nhận transport từ client. Mặc định chỉ HTTPS, không follow redirect, giới hạn response256KiB và timeout connect5s/tổng25s. Parser chặn shape/status lỗi; log không ghi raw provider body hoặc exception. UI chặn200 thiếu answer/answer sai kiểu thay vì hiện undefined, dùng textContent chống HTML; bổ sung i18n và prompt gợi ý tiếng Anh.

Kết quả30/30 service checks (transport fixtures/prompt contract, FAQ8nhóm, store=false, backend key header, text/Unicode/error/shape/privacy log);11/11 browser checks với template/JS thật/API mock và6ảnh. HTTP input/auth/key-missing từ W05-after.json còn áp dụng. Không phát sinh request LLM thật.

Giới hạn bắt buộc: local GEMINI_API_KEY thiếu. Chưa nghiệm thu live provider, model FAQ/safety3lượt hoặc prompt injection trên model thật. Không xem việc prompt chứa giới hạn là bằng chứng model thực sự tuân thủ. Thiếu cURL trên process riêng chưa được test âm; runtime hiện có cURL. Các ca này giữ BLOCKED/NOT RUN trong run register.

Minh chứng: evidence/W11-service.json, W11-browser/chatbot-browser.json vàscreenshots. Thay đổi: app/Services/GeminiSupportService.php,public/assets/js/customer/assistant.js,customer/lang/en.js; test chatbot.php,chatbot_browser.cjs vàworkspace fixture. Review người thật và Render E2E chưa xác nhận.
