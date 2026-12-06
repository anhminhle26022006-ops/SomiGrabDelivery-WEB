(() => {
  "use strict";

  const root = document.querySelector("[data-review]");
  if (!root) return;

  const language =
    window.SomiI18n?.lang ||
    document.documentElement.lang ||
    "vi";

  const isVietnamese = language.toLowerCase().startsWith("vi");
  const t = (vi, en) => (isVietnamese ? vi : en);

  const escapeHtml = (value) =>
    String(value ?? "").replace(/[&<>"']/g, (char) => ({
      "&": "&amp;",
      "<": "&lt;",
      ">": "&gt;",
      '"': "&quot;",
      "'": "&#39;",
    })[char]);

  const params = new URLSearchParams(window.location.search);
  const orderCode = params.get("code") || params.get("order_code") || "";

  const tagOptions = {
    good: [
      t("Giao đúng giờ", "On time"),
      t("Cẩn thận với hàng", "Careful with parcel"),
      t("Thân thiện", "Friendly"),
      t("Liên lạc rõ ràng", "Clear communication"),
    ],
    bad: [
      t("Giao trễ", "Late delivery"),
      t("Hàng bị móp", "Parcel was damaged"),
      t("Không gọi trước", "Did not call first"),
      t("Thái độ chưa tốt", "Unprofessional"),
    ],
  };

  const ratingLabels = [
    "",
    t("Rất tệ", "Very poor"),
    t("Chưa tốt", "Poor"),
    t("Tạm được", "Okay"),
    t("Tốt", "Good"),
    t("Tuyệt vời", "Excellent"),
  ];

  async function api(method, body) {
    const options = {
      method,
      credentials: "same-origin",
      headers: {
        Accept: "application/json",
      },
    };

    if (body) {
      options.headers["Content-Type"] = "application/json";
      options.body = JSON.stringify(body);
    }

    const response = await fetch(
      `public/api/customer/reviews.php${method === "GET"
        ? `?${new URLSearchParams({ code: orderCode })}`
        : ""}`,
      options
    );

    let data;
    try {
      data = await response.json();
    } catch {
      throw new Error(t("Máy chủ trả về dữ liệu không hợp lệ.", "The server returned an invalid response."));
    }

    if (!response.ok) {
      const error = new Error(data.error || t("Không thể xử lý yêu cầu.", "The request could not be completed."));
      error.code = data.code;
      throw error;
    }

    return data;
  }

  function showMessage(message, isError = false) {
    root.innerHTML = `
      <section class="c-state">
        <h1>${escapeHtml(message)}</h1>
        <a class="btn btn-dark" href="?page=customer&amp;view=orders">
          ${escapeHtml(t("Về danh sách đơn", "Back to orders"))}
        </a>
      </section>`;
    if (isError) root.querySelector("h1")?.setAttribute("role", "alert");
  }

  function renderExistingReview(data) {
    const review = data.review;
    const stars = "★".repeat(review.rating) + "☆".repeat(5 - review.rating);

    root.innerHTML = `
      <section class="c-state" style="max-width:680px">
        <span class="c-state-icon c-tone-green" aria-hidden="true">✓</span>
        <h1>${escapeHtml(t("Bạn đã đánh giá đơn hàng này", "You reviewed this order"))}</h1>
        <p>
          <strong aria-label="${escapeHtml(t(`${review.rating} trên 5 sao`, `${review.rating} out of 5 stars`))}">
            ${stars}
          </strong>
        </p>
        <p>${escapeHtml(review.comment || "")}</p>
        ${review.tags?.length
          ? `<p>${review.tags.map((tag) => `<span class="c-tag-toggle">${escapeHtml(tag)}</span>`).join(" ")}</p>`
          : ""}
        <a class="btn btn-dark" href="?page=customer&amp;view=orders">
          ${escapeHtml(t("Về danh sách đơn", "Back to orders"))}
        </a>
      </section>`;
  }

  function renderForm(data) {
    const order = data.order;
    const shipper = data.shipper;

    if (!data.eligible) {
      if (data.review) {
        renderExistingReview(data);
        return;
      }

      const reason = order.status !== "DELIVERED"
        ? t("Chỉ có thể đánh giá sau khi đơn giao hoàn tất.", "You can review an order after delivery is complete.")
        : t("Đơn hàng chưa có lượt giao hoàn tất để đánh giá.", "This order has no completed delivery to review.");

      showMessage(reason);
      return;
    }

    let selectedRating = 0;
    let submitting = false;
    const selectedTags = new Set();

    root.innerHTML = `
      <section class="c-state" style="max-width:680px">
        <h1>${escapeHtml(t("Đánh giá chuyến giao", "Rate your delivery"))}</h1>
        <p>
          ${escapeHtml(t("Đơn hàng", "Order"))}
          <strong>${escapeHtml(order.order_code)}</strong>
        </p>
        <section class="card card-body">
          <h2>${escapeHtml(shipper?.name || t("Shipper", "Shipper"))}</h2>
          <p>
            ${Number(shipper?.rating_count ?? 0) <= 0 || shipper?.rating_average == null
              ? escapeHtml(t("Chưa có điểm đánh giá", "No rating yet"))
              : escapeHtml(`${Number(shipper.rating_average).toFixed(2)} / 5 · ${shipper.rating_count} ${t("đánh giá", "reviews")}`)}
          </p>

          <div class="c-rate" role="radiogroup" aria-label="${escapeHtml(t("Chọn số sao từ 1 đến 5", "Choose 1 to 5 stars"))}">
            ${[1, 2, 3, 4, 5].map((number) => `
              <button
                type="button"
                role="radio"
                aria-checked="false"
                aria-label="${escapeHtml(`${number} ${t("sao", "stars")}: ${ratingLabels[number]}`)}"
                tabindex="${number === 1 ? 0 : -1}"
                data-star="${number}"
              >★</button>
            `).join("")}
          </div>

          <p data-rating-label aria-live="polite">
            ${escapeHtml(t("Chọn số sao để đánh giá", "Select a star rating"))}
          </p>

          <div data-review-options hidden>
            <p data-tag-heading></p>
            <div class="c-tags" data-tag-list></div>

            <label class="form-label" for="review-comment">
              ${escapeHtml(t("Nhận xét thêm (không bắt buộc)", "Additional comment (optional)"))}
            </label>
            <textarea
              class="form-control"
              id="review-comment"
              maxlength="500"
              rows="4"
            ></textarea>
            <small data-comment-count>0/500</small>
          </div>

          <p data-review-status role="status" aria-live="polite"></p>
          <button type="button" class="btn btn-dark w-100" data-submit disabled>
            ${escapeHtml(t("Gửi đánh giá", "Submit review"))}
          </button>
        </section>
      </section>`;

    const starButtons = [...root.querySelectorAll("[data-star]")];
    const options = root.querySelector("[data-review-options]");
    const submit = root.querySelector("[data-submit]");
    const comment = root.querySelector("#review-comment");
    const status = root.querySelector("[data-review-status]");

    const paintStars = (rating) => {
      starButtons.forEach((button) => {
        button.tabIndex = Number(button.dataset.star) === (selectedRating || 1) ? 0 : -1;
        const active = Number(button.dataset.star) <= rating;
        button.classList.toggle("on", active);
        button.setAttribute(
          "aria-checked",
          String(Number(button.dataset.star) === selectedRating)
        );
      });
    };

    const renderTags = () => {
      const choices = selectedRating >= 4 ? tagOptions.good : tagOptions.bad;
      root.querySelector("[data-tag-heading]").textContent =
        selectedRating >= 4
          ? t("Bạn hài lòng nhất điều gì?", "What did you like most?")
          : t("Điều gì cần được cải thiện?", "What could be improved?");

      root.querySelector("[data-tag-list]").innerHTML = choices.map((tag) => `
        <button
          type="button"
          class="c-tag-toggle"
          data-tag="${escapeHtml(tag)}"
          aria-pressed="${selectedTags.has(tag)}"
        >${escapeHtml(tag)}</button>
      `).join("");

      root.querySelectorAll("[data-tag]").forEach((button) => {
        button.addEventListener("click", () => {
          const tag = button.dataset.tag;
          if (selectedTags.has(tag)) {
            selectedTags.delete(tag);
          } else if (selectedTags.size < 8) {
            selectedTags.add(tag);
          }

          button.setAttribute("aria-pressed", String(selectedTags.has(tag)));
        });
      });
    };

    starButtons.forEach((button) => {
      button.addEventListener("mouseenter", () => {
        paintStars(Number(button.dataset.star));
      });
      button.addEventListener("mouseleave", () => {
        paintStars(selectedRating);
      });
      button.addEventListener("focus", () => {
        paintStars(Number(button.dataset.star));
      });
      button.addEventListener("keydown", (event) => {
        const index = starButtons.indexOf(button);
        const direction = ["ArrowRight", "ArrowDown"].includes(event.key) ? 1
          : ["ArrowLeft", "ArrowUp"].includes(event.key) ? -1 : 0;
        const target = event.key === "Home" ? 0 : event.key === "End" ? 4
          : direction ? (index + direction + 5) % 5 : null;
        if (target === null || submitting) return;
        event.preventDefault();
        starButtons[target].click();
        starButtons[target].focus();
      });
      button.addEventListener("click", () => {
        if (submitting) return;
        selectedRating = Number(button.dataset.star);
        paintStars(selectedRating);
        root.querySelector("[data-rating-label]").textContent = ratingLabels[selectedRating];
        options.hidden = false;
        submit.disabled = false;
        selectedTags.clear();
        renderTags();
      });
    });

    comment.addEventListener("input", () => {
      root.querySelector("[data-comment-count]").textContent =
        `${comment.value.length}/500`;
    });

    submit.addEventListener("click", async () => {
      if (!selectedRating || submit.disabled) return;

      submitting = true;
      submit.disabled = true;
      root.querySelectorAll("[data-star], [data-tag], #review-comment").forEach(control => { control.disabled = true; });
      status.textContent = t("Đang gửi đánh giá…", "Submitting review…");

      try {
        const result = await api("POST", {
          code: order.order_code,
          rating: selectedRating,
          tags: [...selectedTags],
          comment: comment.value.trim(),
        });

        const saved = {
          ...data,
          review: result.review,
        };
        renderExistingReview(saved);
      } catch (error) {
        if (error.code === "REVIEW_ALREADY_EXISTS") {
          try {
            const latest = await api("GET");
            if (latest.review) {
              renderExistingReview(latest);
              return;
            }
          } catch { /* Keep the form and its values if refreshing fails. */ }
        }
        status.textContent = error.message;
        submitting = false;
        root.querySelectorAll("[data-star], [data-tag], #review-comment").forEach(control => { control.disabled = false; });
        submit.disabled = false;
      }
    });
  }

  async function load() {
    if (!orderCode) {
      showMessage(t("Thiếu mã đơn hàng.", "Order code is missing."), true);
      return;
    }

    root.innerHTML = `<p role="status">${escapeHtml(t("Đang tải đơn hàng…", "Loading order…"))}</p>`;

    try {
      renderForm(await api("GET"));
    } catch (error) {
      showMessage(error.message, true);
    }
  }

  document.addEventListener("DOMContentLoaded", load, { once: true });
  if (document.readyState !== "loading") load();
})();
