"use strict";
document.querySelectorAll("[data-login-role]").forEach((button) =>
  button.addEventListener("click", () => {
    $("#loginRole").value = button.dataset.loginRole;
    document.querySelectorAll("[data-login-role]").forEach((el) => {
      el.classList.toggle("selected", el === button);
      el.setAttribute("aria-pressed", el === button ? "true" : "false");
    });
  }),
);
document.querySelectorAll(".password-toggle").forEach((button) =>
  button.addEventListener("click", () => {
    const field = $("#loginPassword");
    const show = field.type === "password";
    field.type = show ? "text" : "password";
    button.textContent = show ? "Ẩn" : "Hiện";
    button.setAttribute("aria-label", show ? "Ẩn mật khẩu" : "Hiện mật khẩu");
    button.setAttribute("aria-pressed", show ? "true" : "false");
  }),
);
if ($("#registerForm")) {
  (async () => {
    try {
      const areas = await api("public-areas");
      $("#registerArea").innerHTML =
        '<option value="">Chọn khu vực của bạn</option>' +
        areas.map((a) => `<option value="${a.id}">${esc(a.area_name)}</option>`).join("");
      $("#registerMapSlot").innerHTML = AreaMaps.card("registerAreaMap", "Khu vực bạn đăng ký");
      AreaMaps.bindSelect($("#registerArea"), areas, "registerAreaMap");
    } catch (e) {
      $("#registerForm .form-error").textContent = e.message;
    }
  })();
  $("#registerForm").addEventListener("submit", async (e) => {
    e.preventDefault();
    const form = e.target,
      button = form.querySelector('[type="submit"]');
    form.querySelector(".form-error").textContent = "";
    if (form.elements.password.value !== form.elements.confirm_password.value) {
      form.querySelector(".form-error").textContent = "Xác nhận mật khẩu chưa khớp.";
      return;
    }
    busy(button, true);
    try {
      await api("register", new FormData(form));
      location.href = "./";
    } catch (err) {
      form.querySelector(".form-error").textContent = err.message;
    } finally {
      busy(button, false);
    }
  });
}
