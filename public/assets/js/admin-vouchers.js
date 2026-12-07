(() => {
  "use strict";

  const root = document.querySelector("[data-promotions-root]");
  if (!root) return;

  const h = value => String(value ?? "").replace(/[&<>"']/g, char => ({
    "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;"
  })[char]);

  const money = (value, currency) => {
    const minor = BigInt(String(value || 0));
    const formatter = new Intl.NumberFormat("vi-VN", { style: "currency", currency });
    if (currency !== "USD") return formatter.format(minor);
    const cents = String(minor % 100n).padStart(2, "0");
    return formatter.formatToParts(minor / 100n)
      .map(part => part.type === "fraction" ? cents : part.value).join("");
  };

  function localDateTime(value) {
    const date = new Date(value);
    const pad = (number, size = 2) => String(number).padStart(size, "0");
    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}:${pad(date.getSeconds())}.${pad(date.getMilliseconds(), 3)}`;
  }

  async function api(method = "GET", body = null) {
    const response = await fetch("public/api/admin/vouchers.php", {
      method,
      credentials: "same-origin",
      headers: body ? { "Content-Type": "application/json" } : {},
      body: body ? JSON.stringify(body) : undefined
    });
    const data = await response.json().catch(() => ({}));
    if (!response.ok) {
      const error = new Error(data.error || "Không thể hoàn tất yêu cầu.");
      error.status = response.status;
      throw error;
    }
    return data;
  }

  function render(items, message = "") {
    root.innerHTML = `
      <link rel="stylesheet" href="public/assets/css/modules/admin-vouchers.css">
      <section class="promo-hero">
        <div>
          <span class="promo-eyebrow">SOMI · PROMOTION STUDIO</span>
          <h2>Voucher & ưu đãi</h2>
          <p>Tạo mã giảm giá, theo dõi lượt sử dụng và bật/tắt chương trình.</p>
        </div>
        <button class="promo-primary" type="button" data-new>Tạo voucher</button>
      </section>
      <p class="promo-status" role="status">${h(message)}</p>
      <section class="promo-grid">
        ${items.map(item => `
          <article class="promo-card">
            <div class="promo-card-top">
              <span class="promo-code">${h(item.code)}</span>
              <span class="promo-state ${item.active ? "is-on" : "is-off"}">
                ${item.active ? "Đang bật" : "Đang tắt"}
              </span>
            </div>
            <h3>${h(item.title)}</h3>
            <p class="promo-value">
              ${item.discount_type === "PERCENT"
                ? `${new Intl.NumberFormat("vi-VN", { maximumFractionDigits: 2 }).format(Number(item.discount_value) / 100)}% giảm`
                : `${money(item.discount_value, item.currency_code)} giảm`}
            </p>
            <div class="promo-meta">
              <span>Đã dùng <b>${h(item.total_used)}</b>${item.usage_limit ? ` / ${h(item.usage_limit)}` : ""}</span>
              <span>Đơn tối thiểu ${money(item.min_order_minor, item.currency_code)}</span>
            </div>
            <div class="promo-dates">${h(item.starts_at)} → ${h(item.ends_at)}</div>
            <div class="promo-actions">
              <button type="button" data-edit="${h(item.voucher_id)}">Sửa</button>
              <button type="button" data-toggle="${h(item.voucher_id)}">${item.active ? "Tắt" : "Bật"}</button>
            </div>
          </article>
        `).join("")}
      </section>
      <dialog class="promo-dialog" data-dialog>
        <form data-form>
          <div class="promo-dialog-heading">
            <div><span class="promo-eyebrow">VOUCHER SETUP</span><h2 data-dialog-title>Tạo voucher</h2></div>
            <button type="button" class="promo-close" data-close aria-label="Đóng">×</button>
          </div>
          <input type="hidden" name="voucher_id">
          <div class="promo-form-grid">
            <label>Mã voucher<input name="code" required maxlength="40" pattern="[A-Za-z0-9_-]{3,40}"></label>
            <label>Tên chương trình<input name="title" required maxlength="120"></label>
            <label>Loại giảm
              <select name="discount_type"><option value="PERCENT">Phần trăm</option><option value="FIXED">Số tiền</option></select>
            </label>
            <label><span data-discount-label>Giá trị giảm</span><input name="discount_value" type="number" min="1" required></label>
            <label>Tiền tệ<select name="currency_code"><option>VND</option><option>USD</option></select></label>
            <label>Đơn tối thiểu (đơn vị nhỏ nhất)<input name="min_order_minor" type="number" min="0" value="0" required></label>
            <label>Giảm tối đa (để trống nếu không giới hạn)<input name="max_discount_minor" type="number" min="1"></label>
            <label>Tổng lượt dùng (để trống nếu không giới hạn)<input name="usage_limit" type="number" min="1"></label>
            <label>Lượt tối đa mỗi khách<input name="per_customer_limit" type="number" min="1" value="1" required></label>
            <label>Bắt đầu<input name="starts_at" type="datetime-local" step="0.001" required></label>
            <label>Kết thúc<input name="ends_at" type="datetime-local" step="0.001" required></label>
          </div>
          <label class="promo-check"><input type="checkbox" name="active"> Bật ngay sau khi lưu</label>
          <p class="promo-error" data-error role="alert"></p>
          <div class="promo-actions">
            <button class="promo-primary" type="submit">Lưu voucher</button>
            <button type="button" data-close>Hủy</button>
          </div>
        </form>
      </dialog>`;

    const dialog = root.querySelector("[data-dialog]");
    const form = root.querySelector("[data-form]");

    function updateDiscountInput() {
      const percent = form.elements.discount_type.value === "PERCENT";
      const field = form.elements.discount_value;
      root.querySelector("[data-discount-label]").textContent = percent ? "Phần trăm giảm (%)" : "Số tiền giảm (đơn vị nhỏ nhất)";
      field.min = percent ? "0.01" : "1";
      field.step = percent ? "0.01" : "1";
      if (percent) field.max = "100";
      else field.removeAttribute("max");
    }
    form.elements.discount_type.onchange = () => {
      form.elements.discount_value.value = "";
      updateDiscountInput();
    };

    function open(item = null) {
      form.reset();
      form.elements.voucher_id.value = item?.voucher_id || "";
      root.querySelector("[data-dialog-title]").textContent = item ? "Chỉnh sửa voucher" : "Tạo voucher";
      if (item) {
        for (const field of [
          "code", "title", "discount_type", "discount_value", "currency_code",
          "min_order_minor", "max_discount_minor", "usage_limit",
          "per_customer_limit"
        ]) form.elements[field].value = item[field] ?? "";
        form.elements.starts_at.value = localDateTime(item.starts_at);
        form.elements.ends_at.value = localDateTime(item.ends_at);
        form.elements.active.checked = item.active === true || item.active === "t";
      }
      if (item?.discount_type === "PERCENT") form.elements.discount_value.value = Number(item.discount_value) / 100;
      updateDiscountInput();
      dialog.showModal();
    }

    root.querySelector("[data-new]").onclick = () => open();
    root.querySelectorAll("[data-edit]").forEach(button => {
      button.onclick = () => open(items.find(item => String(item.voucher_id) === button.dataset.edit));
    });
    root.querySelectorAll("[data-toggle]").forEach(button => {
      button.onclick = async () => {
        button.disabled = true;
        try {
          await api("POST", { action: "TOGGLE", voucher_id: button.dataset.toggle });
          await load("Đã cập nhật trạng thái voucher.");
        } catch (error) {
          await load(error.message);
        }
      };
    });
    root.querySelectorAll("[data-close]").forEach(button => button.onclick = () => dialog.close());

    form.onsubmit = async event => {
      event.preventDefault();
      if (!form.reportValidity()) return;
      const data = Object.fromEntries(new FormData(form));
      const editing = Boolean(data.voucher_id);
      const body = {
        action: editing ? "UPDATE" : "CREATE",
        ...data,
        discount_value: data.discount_type === "PERCENT"
          ? Math.round(Number(data.discount_value) * 100) : data.discount_value,
        min_order_minor: data.min_order_minor,
        per_customer_limit: Number(data.per_customer_limit),
        usage_limit: data.usage_limit ? Number(data.usage_limit) : null,
        max_discount_minor: data.max_discount_minor || null,
        active: form.elements.active.checked,
        starts_at: new Date(data.starts_at).toISOString(),
        ends_at: new Date(data.ends_at).toISOString()
      };
      try {
        await api("POST", body);
        dialog.close();
        await load("Đã lưu voucher.");
      } catch (error) {
        root.querySelector("[data-error]").textContent = error.message;
      }
    };
  }

  async function load(message = "") {
    root.innerHTML = `<p class="promo-loading">Đang tải voucher…</p>`;
    try {
      const data = await api();
      render(data.items || [], message);
    } catch (error) {
      root.innerHTML = `<section class="promo-error">${h(error.message)}</section>`;
    }
  }

  load();
})();
