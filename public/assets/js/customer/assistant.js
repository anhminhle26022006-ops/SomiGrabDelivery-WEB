(() => {
  "use strict";

  const root = document.querySelector("[data-assistant]");
  if (!root) return;

  const form = root.querySelector("[data-form]");
  const input = root.querySelector("#ca-message");
  const messages = root.querySelector("[data-messages]");
  const send = root.querySelector("[data-send]");
  const status = root.querySelector("[data-status]");

  function addMessage(text, kind) {
    const article = document.createElement("article");
    article.className = `ca-message ${kind === "user" ? "ca-user" : "ca-bot"}`;

    if (kind !== "user") {
      const avatar = document.createElement("span");
      avatar.className = "ca-avatar";
      avatar.textContent = "S";
      article.append(avatar);
    }

    const bubble = document.createElement("div");
    bubble.className = "ca-bubble";
    bubble.textContent = text;
    article.append(bubble);
    messages.append(article);
    messages.scrollTop = messages.scrollHeight;
    return article;
  }

  async function ask(question) {
    const text = question.trim();
    if (!text || send.disabled) return;

    addMessage(text, "user");
    input.value = "";
    input.style.height = "auto";
    send.disabled = true;
    status.textContent = "SOMI đang soạn câu trả lời…";

    const pending = addMessage("Đang tìm câu trả lời…", "bot");
    try {
      const response = await fetch("public/api/customer/assistant.php", {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ message: text })
      });

      const data = await response.json().catch(() => ({}));
      if (!response.ok) {
        throw new Error(data.error || "Chatbot hiện chưa trả lời được. Vui lòng thử lại.");
      }

      pending.querySelector(".ca-bubble").textContent = data.answer;
      status.textContent = "";
    } catch (error) {
      pending.remove();
      addMessage(error.message || "Có lỗi kết nối. Vui lòng thử lại.", "bot");
      status.textContent = "Chưa gửi được câu trả lời.";
    } finally {
      send.disabled = false;
      input.focus();
    }
  }

  form.addEventListener("submit", event => {
    event.preventDefault();
    ask(input.value);
  });

  input.addEventListener("input", () => {
    input.style.height = "auto";
    input.style.height = `${Math.min(input.scrollHeight, 120)}px`;
  });

  root.querySelectorAll("[data-prompt]").forEach(button => {
    button.addEventListener("click", () => ask(button.dataset.prompt || ""));
  });
})();