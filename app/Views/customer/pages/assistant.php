<?php
declare(strict_types=1);
?>
<link rel="stylesheet" href="<?= e(assetUrl('public/assets/css/modules/customer-assistant.css')) ?>">

<section class="ca-shell" data-assistant>
  <header class="ca-header">
    <a class="ca-back" href="?page=customer&amp;view=reports">← Hỗ trợ</a>
    <span class="ca-mark" aria-hidden="true">S</span>
    <div>
      <p class="ca-eyebrow">SOMI SUPPORT</p>
      <h1>Trợ lý SOMI</h1>
      <p class="ca-subtitle">Hỏi nhanh về đặt đơn, báo giá và sử dụng dịch vụ.</p>
    </div>
  </header>

  <div class="ca-privacy">
    <span aria-hidden="true">✦</span>
    <p>Trợ lý hỗ trợ FAQ và tra cứu đơn của bạn. Thông tin riêng được ẩn. Đừng gửi mật khẩu hoặc thông tin thanh toán.</p>
  </div>

  <div class="ca-messages" data-messages role="log" aria-live="polite">
    <article class="ca-message ca-bot">
      <span class="ca-avatar">S</span>
      <div class="ca-bubble">Xin chào! Mình có thể giúp bạn tìm hiểu cách dùng SOMI.</div>
    </article>
  </div>

  <div class="ca-prompts" aria-label="Câu hỏi gợi ý">
    <button type="button" data-prompt="Đơn hàng của tôi">Đơn hàng của tôi</button>
    <button type="button" data-prompt="Làm sao để tạo đơn giao hàng?">Tạo đơn thế nào?</button>
    <button type="button" data-prompt="Tôi có thể theo dõi đơn ở đâu?">Theo dõi đơn ở đâu?</button>
    <button type="button" data-prompt="Làm sao để dùng voucher?">Dùng voucher thế nào?</button>
  </div>

  <form class="ca-composer" data-form>
    <label class="visually-hidden" for="ca-message">Câu hỏi của bạn</label>
    <textarea id="ca-message" name="message" rows="1" maxlength="1500"
      placeholder="Nhập câu hỏi của bạn…" required></textarea>
    <button type="submit" data-send aria-label="Gửi câu hỏi">Gửi</button>
  </form>
  <p class="ca-status" data-status role="status"></p>
</section>

<script defer src="<?= e(assetUrl('public/assets/js/customer/assistant.js')) ?>"></script>