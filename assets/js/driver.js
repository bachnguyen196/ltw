"use strict";
editor = new bootstrap.Modal($("#editorModal"));
let onboardingStep = null;
const stepIcons = ["♙", "▤", "✓", "▰", "→"];
const niceDate = (value) =>
  value ? new Date(value.replace(" ", "T")).toLocaleString("vi-VN") : "Chưa gửi";
async function loadDriverProfile() {
  const d = await api("detail");
  currentDriver = d;
  $("#driverAccountName").textContent = d.full_name;
  const c = d.checklist;
  if (onboardingStep === null) onboardingStep = c.steps.findIndex((s) => !s.complete);
  if (onboardingStep < 0) onboardingStep = 4;
  $("#globalError").classList.add("d-none");
  const state = {
    draft: [
      "Bản nháp đang được lưu",
      "Hoàn thiện các bước bên dưới, sau đó gửi hồ sơ để được xét duyệt.",
    ],
    pending: [
      "Đã gửi hồ sơ thành công",
      "Quản trị viên đang kiểm tra thông tin. Bạn có thể theo dõi kết quả tại đây.",
    ],
    approved: [
      "Hồ sơ của bạn đã được duyệt",
      "Trạng thái hợp tác: " +
        labels[d.activity_status] +
        ". Các thay đổi mới sẽ cần gửi và duyệt lại.",
    ],
    rejected: [
      "Hồ sơ cần bổ sung thông tin",
      d.rejection_reason || "Kiểm tra lại hồ sơ và bổ sung theo yêu cầu của quản trị viên.",
    ],
  }[d.profile_status];
  $("#driverPortalContent").innerHTML =
    `<div class="application-status application-${esc(d.profile_status)}"><span class="application-icon">${d.profile_status === "approved" ? "✓" : d.profile_status === "pending" ? "◷" : "i"}</span><div><strong>${esc(state[0])}</strong><p>${esc(state[1])}</p></div>${badge(d.profile_status)}</div>
 ${d.profile_status === "draft" && d.rejection_reason ? `<div class="rejection-reminder"><strong>Yêu cầu bổ sung trước đó:</strong> ${esc(d.rejection_reason)}</div>` : ""}
 ${["blocked", "suspended", "resigned"].includes(d.activity_status) ? `<div class="rejection-reminder">Trạng thái hợp tác: <strong>${esc(labels[d.activity_status])}</strong>. Việc gửi hồ sơ không tự thay đổi quyết định này.</div>` : ""}
 <div class="onboarding-layout"><aside class="onboarding-rail"><div class="application-id"><span>MÃ ĐỐI TÁC</span><strong>${esc(d.driver_code)}</strong></div><div class="completion-heading"><strong>Tiến độ hồ sơ</strong><span>${c.completed}/${c.total} bước</span></div><div class="completion-track"><span style="width:${(c.completed / c.total) * 100}%"></span></div><nav class="onboarding-steps" aria-label="Các bước hoàn thiện hồ sơ">${[...c.steps, { key: "submit", title: "Kiểm tra & gửi hồ sơ", complete: ["pending", "approved"].includes(d.profile_status) }].map((s, i) => `<button type="button" class="onboarding-step ${i === onboardingStep ? "current" : ""} ${s.complete ? "complete" : ""}" data-step="${i}" ${i === onboardingStep ? 'aria-current="step"' : ""}><span class="step-number">${s.complete ? "✓" : i + 1}</span><span><strong>${esc(s.title)}</strong><small>${i === 4 ? (d.submitted_at ? "Đã gửi " + niceDate(d.submitted_at) : "Gửi khi đã hoàn thiện") : s.complete ? "Đã hoàn thiện" : "Cần bổ sung"}</small></span></button>`).join("")}</nav><div class="driver-help"><strong>Chuẩn bị trước khi bắt đầu</strong><p>Ảnh đại diện, CCCD hai mặt, GPLX hai mặt và ảnh đăng ký xe.</p><small>JPG, PNG, WebP · Tối đa 3 MB/ảnh</small></div></aside><div class="onboarding-stage" id="onboardingStage"></div></div>
 <section class="driver-history-card"><button class="history-toggle" type="button" data-bs-toggle="collapse" data-bs-target="#applicationHistory" aria-expanded="false" aria-controls="applicationHistory"><span>◷ Lịch sử hồ sơ & phản hồi</span><span>⌄</span></button><div class="collapse" id="applicationHistory"><div class="application-timeline">${d.reviews.map((r) => `<article><span class="timeline-dot"></span><div>${badge(r.decision)}<p>${esc(r.reason)}</p><small>${esc(r.admin_name || "Hệ thống")} · ${niceDate(r.reviewed_at)}</small></div></article>`).join("") || "<p>Chưa có lịch sử.</p>"}${d.history.map((h) => `<article><span class="timeline-dot"></span><div>${badge(h.old_status)} → ${badge(h.new_status)}<p>${esc(h.reason)}</p><small>${niceDate(h.changed_at)}</small></div></article>`).join("")}</div></div></section>`;
  renderOnboardingStep();
}
function renderOnboardingStep() {
  const d = currentDriver,
    c = d.checklist,
    s = c.steps[onboardingStep];
  let content = "";
  if (onboardingStep === 0)
    content = `<div class="profile-preview">${photo(d)}<div><strong>${esc(d.full_name)}</strong><span>${esc(d.phone)}</span></div></div><dl class="onboarding-info"><dt>Ngày sinh</dt><dd>${esc(d.date_of_birth || "Chưa bổ sung")}</dd><dt>Giới tính</dt><dd>${esc(labels[d.gender] || "Chưa bổ sung")}</dd><dt>Email</dt><dd>${esc(d.email || "Chưa bổ sung")}</dd><dt>Địa chỉ</dt><dd>${esc(d.address || "Chưa bổ sung")}</dd><dt>Khu vực</dt><dd>${esc(d.area_name)}</dd></dl><button class="btn btn-primary" data-self="profile">${s.complete ? "Chỉnh sửa thông tin" : "Bổ sung thông tin cá nhân"} →</button>`;
  if (onboardingStep === 1 || onboardingStep === 2) {
    const type = onboardingStep === 1 ? "identity" : "license",
      doc = d.documents.find((x) => x.document_type === type);
    content = doc
      ? `<dl class="onboarding-info"><dt>Số giấy tờ</dt><dd>${esc(doc.document_number)}</dd>${type === "license" ? `<dt>Hạng giấy phép</dt><dd>${esc(doc.license_class || "Chưa có")}</dd>` : ""}<dt>Ngày cấp</dt><dd>${esc(doc.issued_date || "Chưa có")}</dd><dt>Ngày hết hạn</dt><dd>${doc.expiry_date ? expiryLabel(doc.expiry_date) : "Không ghi hạn"}</dd></dl><div class="document-photo-grid">${[
          "front",
          "back",
        ]
          .map((side) => {
            const image = doc[side + "_image_path"];
            return `<div class="document-photo"><span>${side === "front" ? "Mặt trước" : "Mặt sau"}</span>${image ? `<a href="${media(image)}" target="_blank" rel="noopener"><img src="${media(image)}" alt="Ảnh ${side === "front" ? "mặt trước" : "mặt sau"} ${esc(labels[type])}"></a>` : '<div class="photo-placeholder">Chưa tải ảnh</div>'}</div>`;
          })
          .join(
            "",
          )}</div><button class="btn btn-primary" data-self-document="${doc.id}">Cập nhật giấy tờ →</button>`
      : `<div class="onboarding-empty"><span>${stepIcons[onboardingStep]}</span><h3>Thêm ${esc(labels[type].toLowerCase())}</h3><p>Chụp rõ hai mặt giấy tờ, không bị cắt góc hoặc che thông tin.</p><div class="photo-example"><span>MẶT TRƯỚC</span><span>MẶT SAU</span></div><button class="btn btn-primary" data-add-document="${type}">Tải ảnh & nhập thông tin →</button></div>`;
  }
  if (onboardingStep === 3)
    content = `<div class="vehicle-type-row">${[
      ["motorbike", "Xe máy", "2 bánh"],
      ["car", "Ô tô", "4 bánh"],
      ["truck", "Xe tải", "Chở hàng"],
    ]
      .map(
        ([type, title, sub]) =>
          `<button type="button" data-add-vehicle="${type}"><span>${type === "motorbike" ? "◉" : type === "car" ? "▰" : "▣"}</span><strong>${title}</strong><small>${sub}</small><b>+</b></button>`,
      )
      .join(
        "",
      )}</div>${d.vehicles.length ? d.vehicles.map((v) => `<article class="vehicle-item"><div class="vehicle-item-icon">${v.vehicle_type === "motorbike" ? "◉" : "▰"}</div><div><strong>${esc(v.license_plate)}</strong><p>${esc(labels[v.vehicle_type])} · ${esc(v.brand)} ${esc(v.model)}</p><small>${esc(labels[v.status])} · ${v.registration_image_path ? "Đã có ảnh đăng ký" : "Thiếu ảnh đăng ký"}</small></div><button class="btn btn-sm btn-light ms-auto" data-self-vehicle="${v.id}">Chỉnh sửa</button></article>`).join("") : '<div class="onboarding-empty small-empty"><h3>Bạn chưa thêm phương tiện</h3><p>Chọn loại xe phía trên để khai báo biển số và ảnh đăng ký.</p></div>'}`;
  if (onboardingStep === 4) {
    content = `<div class="review-checklist">${c.steps.map((step, i) => `<div><span class="review-check ${step.complete ? "done" : ""}">${step.complete ? "✓" : "!"}</span><div><strong>${esc(step.title)}</strong><small>${step.complete ? "Đã đủ thông tin" : esc(step.missing.join(", "))}</small></div><button class="btn btn-sm btn-light ms-auto" data-step="${i}">Kiểm tra</button></div>`).join("")}</div>${["pending", "approved"].includes(d.profile_status) ? `<div class="submission-result"><span>✓</span><h3>${d.profile_status === "approved" ? "Hồ sơ đã được duyệt" : "Hồ sơ đã được gửi"}</h3><p>${d.profile_status === "pending" ? "Bạn không cần gửi lại. Kết quả sẽ hiển thị tại đây sau khi quản trị viên xét duyệt." : "Bạn có thể kiểm tra trạng thái hợp tác ở phần thông tin hồ sơ."}</p><small>Gửi lúc: ${niceDate(d.submitted_at)}</small></div>` : `<div class="submission-confirm"><p>Kiểm tra thông tin trước khi gửi. Khi cần bổ sung, phản hồi của quản trị viên sẽ hiển thị tại đây.</p><button class="btn btn-primary" data-submit-profile ${c.ready ? "" : "disabled"}>Gửi hồ sơ xét duyệt →</button>${c.ready ? "" : "<small>Hoàn thiện đủ 4 bước để gửi hồ sơ.</small>"}</div>`}`;
  }
  if (onboardingStep === 0)
    content += AreaMaps.card("driverProfileMap", "Khu vực đăng ký hoạt động");
  $("#onboardingStage").innerHTML =
    `<header class="stage-heading"><span class="section-kicker">BƯỚC ${onboardingStep + 1} / 5</span><h2>${onboardingStep === 4 ? "Kiểm tra & gửi hồ sơ" : esc(s.title)}</h2><p>${onboardingStep === 0 ? "Thông tin chính xác giúp quá trình xét duyệt thuận tiện hơn." : onboardingStep === 3 ? "Khai báo phương tiện bạn sử dụng để hoạt động." : onboardingStep === 4 ? "Mọi thông tin đã được lưu. Hãy kiểm tra lần cuối trước khi gửi." : "Ảnh rõ nét, thông tin trùng khớp với giấy tờ gốc."}</p></header>${s && !s.complete ? `<div class="missing-note"><strong>Cần bổ sung:</strong> ${esc(s.missing.join(" · "))}</div>` : ""}<div class="stage-content">${content}</div><footer class="stage-footer"><button class="btn btn-light" data-step="${onboardingStep - 1}" ${onboardingStep === 0 ? "disabled" : ""}>← Quay lại</button><span>Thông tin được lưu khi bấm lưu từng bước.</span>${onboardingStep < 4 ? `<button class="btn btn-light next-step" data-step="${onboardingStep + 1}">${onboardingStep === 3 ? "Kiểm tra hồ sơ" : "Bước tiếp theo"} →</button>` : "<span></span>"}</footer>`;
  if (onboardingStep === 0)
    AreaMaps.render("driverProfileMap", [
      {
        id: d.area_id,
        area_name: d.area_name,
        latitude: d.latitude,
        longitude: d.longitude,
        is_active: d.area_is_active,
      },
    ]);
  document.querySelectorAll(".onboarding-step").forEach((b, i) => {
    b.classList.toggle("current", i === onboardingStep);
    if (i === onboardingStep) b.setAttribute("aria-current", "step");
    else b.removeAttribute("aria-current");
  });
}
$("#editorForm").addEventListener("submit", async (e) => {
  e.preventDefault();
  const button = e.target.querySelector('[type="submit"]');
  busy(button, true);
  e.target.querySelector(".form-error").textContent = "";
  try {
    await api(editorAction, new FormData(e.target));
    const hiddenEvent = new Promise((resolve) =>
      $("#editorModal").addEventListener("hidden.bs.modal", resolve, {
        once: true,
      }),
    );
    editor.hide();
    await hiddenEvent;
    if (editorAction === "submit-profile") onboardingStep = 4;
    await loadDriverProfile();
    bootstrap.Toast.getOrCreateInstance($("#successToast")).show();
  } catch (err) {
    if ($("#editorModal").classList.contains("show"))
      e.target.querySelector(".form-error").textContent = err.message;
    else error(err);
  } finally {
    busy(button, false);
  }
});
function openDriverDocument(doc) {
  documentEditor(doc);
  const select = $('#editorBody [name="document_type"]');
  select.insertAdjacentHTML("afterend", hidden("document_type", doc.document_type));
  select.disabled = true;
}
function editOwnProfile() {
  driverEditor(currentDriver);
  $("#editorTitle").textContent = "Thông tin cá nhân";
  $('#editorBody [name="driver_code"]').readOnly = true;
  $("#editorBody p").textContent =
    "Mã đối tác được cấp tự động. Thông tin được lưu vào bản nháp; bạn cần gửi hồ sơ sau khi hoàn thiện.";
}
$("#driverPortalContent").addEventListener(
  "click",
  run(async (e) => {
    const b = e.target.closest("button");
    if (!b) return;
    if (b.dataset.step !== undefined) {
      onboardingStep = Number(b.dataset.step);
      renderOnboardingStep();
      return;
    }
    if (b.dataset.self === "profile") editOwnProfile();
    if (b.dataset.addDocument) openDriverDocument({ document_type: b.dataset.addDocument });
    if (b.dataset.selfDocument)
      openDriverDocument(
        currentDriver.documents.find((d) => String(d.id) === b.dataset.selfDocument),
      );
    if (b.dataset.addVehicle) vehicleEditor({ vehicle_type: b.dataset.addVehicle });
    if (b.dataset.selfVehicle)
      vehicleEditor(currentDriver.vehicles.find((v) => String(v.id) === b.dataset.selfVehicle));
    if (b.hasAttribute("data-submit-profile")) {
      openEditor(
        "Gửi hồ sơ xét duyệt",
        "submit-profile",
        hidden("driver_id", currentDriver.id) +
          '<div class="submit-dialog-icon">✓</div><p>Bạn xác nhận các thông tin và hình ảnh đã khai báo là chính xác? Hồ sơ sẽ được chuyển đến quản trị viên để xét duyệt.</p>',
      );
      $('#editorForm [type="submit"]').textContent = "Xác nhận gửi hồ sơ";
    }
  }),
);
$("#refreshProfile").onclick = run(loadDriverProfile);
$("#passwordButton").onclick = () =>
  openEditor(
    "Đổi mật khẩu",
    "password",
    `<div class="row g-3">${input("Mật khẩu hiện tại", "current_password", "", "password", true)}${input("Mật khẩu mới (ít nhất 10 ký tự)", "new_password", "", "password", true)}</div>`,
  );
$("#logoutButton").onclick = run(async () => {
  await api("logout", new FormData());
  location.href = "./";
});
run(async () => {
  areas = await api("areas");
  await loadDriverProfile();
})();
