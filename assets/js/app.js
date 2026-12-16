"use strict";
const $ = (s) => document.querySelector(s);
const esc = (v) =>
  String(v ?? "").replace(
    /[&<>"']/g,
    (c) => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[c],
  );
const labels = {
  draft: "Bản nháp",
  pending: "Chờ xét duyệt",
  approved: "Đã duyệt",
  rejected: "Cần bổ sung",
  inactive: "Chưa hoạt động",
  active: "Đang hoạt động",
  suspended: "Tạm ngưng",
  blocked: "Bị khóa",
  resigned: "Đã nghỉ",
  motorbike: "Xe máy",
  car: "Ô tô",
  truck: "Xe tải",
  in_use: "Đang sử dụng",
  maintenance: "Bảo trì",
  identity: "CCCD / Căn cước",
  license: "Giấy phép lái xe",
  male: "Nam",
  female: "Nữ",
  other: "Khác",
};
const badge = (s) => `
  <span class="status-badge status-${esc(s)}">${esc(labels[s] || s)}</span>
`;
function expiryLabel(date) {
  if (!date) return '<span class="text-secondary">—</span>';
  const today = new Date();
  today.setHours(0, 0, 0, 0);
  const end = new Date(today);
  end.setDate(end.getDate() + 30);
  const expiry = new Date(date + "T00:00:00");
  const tone = expiry < today ? "expired" : expiry <= end ? "soon" : "";
  return `
    <span class="expiry-date ${tone}">
      ${esc(date)}${
        tone
          ? "<small>" + (tone === "expired" ? "Đã hết hạn" : "Sắp hết hạn") + "</small>"
          : ""
      }
    </span>
  `;
}
const media = (name) => "media.php?name=" + encodeURIComponent(name);
const photo = (d) =>
  d.avatar_path
    ? `
        <img class="driver-photo" src="${media(d.avatar_path)}" alt="Ảnh tài xế" />
      `
    : `
        <span class="driver-photo">
          ${esc(d.full_name?.trim().split(/\s+/).pop()?.slice(0, 1) || "TX")}
        </span>
      `;
// Gửi yêu cầu AJAX và trả dữ liệu JSON; lỗi được đưa về form gọi hàm.
async function api(action, data = null, params = {}) {
  const res = await fetch(
    action === "logout"
      ? "logout.php"
      : "api.php?" + new URLSearchParams({ action, ...params }),
    {
      method: data ? "POST" : "GET",
      headers: {
        Accept: "application/json",
        "X-CSRF-Token": $('meta[name="csrf-token"]').content,
      },
      body: data,
    },
  );
  let json;
  try {
    json = await res.json();
  } catch {
    throw Error("Máy chủ chưa trả về JSON. Kiểm tra PHP và cấu hình máy chủ.");
  }
  if (!res.ok || !json.success) {
    if (res.status === 401 && action !== "login") location.reload();
    throw Error(json.message || "Có lỗi xảy ra.");
  }
  return json.data;
}
function error(e) {
  $("#globalError").textContent = e.message;
  $("#globalError").classList.remove("d-none");
}
function run(fn) {
  return (...args) =>
    Promise.resolve()
      .then(() => fn(...args))
      .catch(error);
}
function busy(button, value) {
  button.disabled = value;
}
if ($("#loginForm"))
  $("#loginForm").addEventListener("submit", async (e) => {
    e.preventDefault();
    const btn = e.target.querySelector('[type="submit"]');
    busy(btn, true);
    e.target.querySelector(".form-error").textContent = "";
    try {
      await api("login", new FormData(e.target));
      location.reload();
    } catch (err) {
      e.target.querySelector(".form-error").textContent = err.message;
    } finally {
      busy(btn, false);
    }
  });
let areas = [],
  currentView = "dashboard",
  currentPage = 1,
  currentDriver = null,
  editorAction = "",
  afterSave = null,
  listSequence = 0;
let editor, detail;
const isDriverPortal = document.body.dataset.role === "driver";
const refreshProfileDetail = (id) =>
  isDriverPortal ? loadDriverProfile() : showDetail(id);
const input = (label, name, value = "", type = "text", required = false) => `
  <div class="col-md-6">
    <label class="form-label" for="field-${name}">${label}${required ? " *" : ""}</label>
    <input
      class="form-control"
      id="field-${name}"
      name="${name}"
      type="${type}"
      value="${esc(value)}"
      ${required ? "required" : ""}
      ${type === "file" ? 'accept="image/jpeg,image/png,image/webp"' : ""}
      ${type === "number" ? 'min="0" step="0.01"' : ""}
    />
  </div>
`;
const select = (label, name, options, value = "") => `
  <div class="col-md-6">
    <label class="form-label" for="field-${name}">${label}</label>
    <select class="form-select" id="field-${name}" name="${name}">
      ${Object.entries(options)
        .map(
          ([k, v]) => `
            <option value="${esc(k)}" ${String(value) === String(k) ? "selected" : ""}>
              ${esc(v)}
            </option>
          `,
        )
        .join("")}
    </select>
  </div>
`;
const hidden = (name, value) => `
  <input type="hidden" name="${name}" value="${esc(value)}" />
`;
function openEditor(title, action, html, callback = null) {
  $('#editorForm [type="submit"]').classList.remove("btn-danger");
  $('#editorForm [type="submit"]').classList.add("btn-primary");
  editorAction = action;
  afterSave = callback;
  $("#editorTitle").textContent = title;
  $("#editorBody").innerHTML = html;
  $("#editorForm .form-error").textContent = "";
  $('#editorForm [type="submit"]').textContent = "Lưu thay đổi";
  if (detail && $("#detailModal").classList.contains("show")) {
    $("#detailModal").addEventListener("hidden.bs.modal", () => editor.show(), {
      once: true,
    });
    detail.hide();
  } else editor.show();
}
// Dùng một form cho cả thêm và sửa. Khi sửa, d chứa dữ liệu hồ sơ hiện tại.
async function driverEditor(d = {}) {
  if (!d.id) {
    try {
      d = { ...d, ...(await api("next-driver-code")) };
    } catch (e) {
      error(e);
      return;
    }
  }
  openEditor(
    d.id ? "Chỉnh sửa người vận chuyển" : "Thêm người vận chuyển",
    "driver-save",
    hidden("id", d.id || "") +
      `
        <div class="row g-3">
          <div class="col-md-6">
            <label class="form-label" for="field-driver_code">Mã tài xế (tự động)</label>
            <input
              class="form-control"
              id="field-driver_code"
              value="${esc(d.driver_code || "")}"
              readonly
              aria-describedby="driverCodeHint"
            />
            <small id="driverCodeHint" class="text-secondary">
              ${
                d.id
                  ? "Mã tài xế được giữ nguyên."
                  : "Mã chính thức được cấp khi lưu; có thể thay đổi nếu có người tạo trước."
              }
            </small>
          </div>
          ${input("Họ và tên", "full_name", d.full_name || "", "text", true)}
          ${input("Số điện thoại", "phone", d.phone || "", "tel", true)}
          ${input("Email", "email", d.email || "", "email")}
          ${select(
            "Giới tính",
            "gender",
            { male: "Nam", female: "Nữ", other: "Khác" },
            d.gender || "male",
          )}
          ${input("Ngày sinh", "date_of_birth", d.date_of_birth || "", "date")}
          ${select(
            "Khu vực hoạt động",
            "area_id",
            Object.fromEntries(
              areas.filter((a) => Number(a.is_active)).map((a) => [a.id, a.area_name]),
            ),
            d.area_id,
          )}
          ${input("Ảnh đại diện (tối đa 3 MB)", "avatar", "", "file")}
          ${input("Địa chỉ", "address", d.address || "")}
        </div>
        <p class="small text-secondary mt-3 mb-0">
          Hồ sơ mới được lưu ở bản nháp. Hoàn thiện thông tin, giấy tờ và phương tiện
          trước khi gửi xét duyệt.
        </p>
      `,
  );
  $("#editorBody").insertAdjacentHTML(
    "beforeend",
    '<details class="profile-map-preview"><summary>Xem bản đồ khu vực đã chọn</summary>' +
      AreaMaps.card("profileEditorMap", "Khu vực đăng ký hoạt động") +
      "</details>",
  );
  AreaMaps.bindSelect($('#editorBody [name="area_id"]'), areas, "profileEditorMap");
}
function table(items) {
  if (!items.length)
    return `
      <div class="empty">
        <strong>Không có tài xế trong danh sách này</strong>
        Thêm người vận chuyển hoặc thay đổi bộ lọc để xem kết quả.
      </div>
    `;
  return `
    <table class="table">
      <thead>
        <tr>
          <th>NGƯỜI VẬN CHUYỂN</th>
          <th>ĐIỆN THOẠI</th>
          <th>KHU VỰC</th>
          <th>HỒ SƠ</th>
          <th>HOẠT ĐỘNG</th>
          <th>HẠN GIẤY TỜ</th>
          <th>THAO TÁC</th>
        </tr>
      </thead>
      <tbody>
        ${items
          .map(
            (d) => `
              <tr>
                <td>
                  <div class="driver-cell">
                    ${photo(d)}
                    <div>
                      <strong>${esc(d.full_name)}</strong>
                      <small>${esc(d.driver_code)}</small>
                    </div>
                  </div>
                </td>
                <td>${esc(d.phone)}</td>
                <td>${esc(d.area_name)}</td>
                <td>${badge(d.profile_status)}</td>
                <td>${badge(d.activity_status)}</td>
                <td>${expiryLabel(d.nearest_expiry)}</td>
                <td>
                  ${
                    d.deleted_at
                      ? `
                        <button
                          class="btn btn-sm btn-light"
                          data-restore="${d.id}"
                          data-code="${esc(d.driver_code)}"
                          data-name="${esc(d.full_name)}"
                        >
                          Khôi phục
                        </button>
                      `
                      : `
                        <div class="driver-row-actions">
                          <button class="btn btn-sm btn-light" data-detail="${d.id}">
                            Chi tiết ↗
                          </button>
                          <button
                            class="btn btn-sm btn-outline-danger"
                            data-delete="${d.id}"
                            data-code="${esc(d.driver_code)}"
                            data-name="${esc(d.full_name)}"
                            aria-label="Xóa tài xế ${esc(d.full_name)}"
                          >
                            Xóa
                          </button>
                        </div>
                      `
                  }
                </td>
              </tr>
            `,
          )
          .join("")}
      </tbody>
    </table>
  `;
}
async function refreshStats() {
  const s = await api("stats");
  $("#pendingCount").textContent = s.pending;
  $("#statsCards").innerHTML = [
    ["Tổng số tài xế", s.total, "Xem toàn bộ đội ngũ", "♙", "all", "neutral"],
    ["Đang hoạt động", s.active, "Xem tài xế đang hoạt động", "↗", "active", "success"],
    ["Hồ sơ chờ duyệt", s.pending, "Kiểm tra và phê duyệt", "◷", "pending", "warning"],
    ["Tài xế bị khóa", s.blocked, "Kiểm tra tài xế bị khóa", "⊘", "blocked", "danger"],
  ]
    .map(
      ([title, n, note, icon, quick, tone]) => `
        <button type="button" class="stat-card stat-${tone}" data-quick="${quick}">
          <span class="stat-label">
            ${title}
            <span class="stat-icon" aria-hidden="true">${icon}</span>
          </span>
          <span class="stat-value">${Number(n).toLocaleString("vi-VN")}</span>
          <span class="stat-note">
            ${note}
            <span aria-hidden="true">→</span>
          </span>
        </button>
      `,
    )
    .join("");
  $("#countAll").textContent = s.total;
  $("#countPending").textContent = s.pending;
  $("#reviewQueue").innerHTML = s.queue.length
    ? s.queue
        .map(
          (d) => `
            <div class="queue-row">
              <div class="driver-cell">
                ${photo(d)}
                <div>
                  <strong>${esc(d.full_name)}</strong>
                  <small>${esc(d.driver_code)} · ${esc(d.area_name)}</small>
                </div>
              </div>
              <div class="queue-time">
                Đã gửi
                <small>
                  ${esc((d.submitted_at || "").slice(0, 16) || "Trước cập nhật")}
                </small>
              </div>
              <button class="btn btn-sm btn-primary" data-detail="${d.id}">
                Xét duyệt →
              </button>
            </div>
          `,
        )
        .join("")
    : `
        <div class="queue-empty">
          <span>✓</span>
          <strong>Đã xử lý hết hồ sơ</strong>
          <p>Hồ sơ tài xế gửi mới sẽ xuất hiện tại đây.</p>
        </div>
      `;
  $("#activityFeed").innerHTML = s.activity.length
    ? s.activity
        .map(
          (item) => `
            <button class="activity-entry" data-detail="${item.driver_id}">
              <span class="activity-dot activity-${esc(item.decision)}"></span>
              <span>
                <strong>${esc(item.full_name)}</strong>
                <small>
                  ${esc(labels[item.decision])} · ${esc(item.reviewed_at.slice(0, 16))}
                </small>
              </span>
              <b>↗</b>
            </button>
          `,
        )
        .join("")
    : '<div class="empty">Chưa có hoạt động.</div>';
  const total = Number(s.total);
  $("#areaChart").innerHTML = s.areas.length
    ? s.areas
        .map((a) => {
          const percent = total ? (Number(a.total) / total) * 100 : 0;
          const percentText = percent.toLocaleString("vi-VN", {
            maximumFractionDigits: 1,
          });
          return `
            <div class="chart-row">
              <div class="chart-label">
                <span>${esc(a.area_name)}</span>
                <strong>
                  ${a.total} tài xế
                  <span class="chart-percent">· ${percentText}%</span>
                </strong>
              </div>
              <div
                class="chart-track"
                role="meter"
                aria-label="${esc(a.area_name)}"
                aria-valuemin="0"
                aria-valuemax="100"
                aria-valuenow="${percent}"
                aria-valuetext="${a.total} tài xế, ${percentText}% tổng đội ngũ"
              >
                <div class="chart-fill" style="width:${percent}%"></div>
              </div>
            </div>
          `;
        })
        .join("")
    : '<div class="empty">Chưa có khu vực.</div>';
  $("#attentionTitle").textContent = Number(s.pending)
    ? `Có ${s.pending} hồ sơ chờ xét duyệt`
    : "Không có hồ sơ chờ duyệt";
  $("#attentionText").textContent = Number(s.pending)
    ? "Kiểm tra giấy tờ và phương tiện để hoàn tất phê duyệt tài xế."
    : "Các hồ sơ đã được xử lý. Bạn có thể tiếp tục theo dõi giấy tờ của đội ngũ.";
  $("#expiryNote").textContent =
    `${s.expiring} giấy tờ đã hết hạn hoặc sẽ hết hạn trong 30 ngày.`;
}
function updateFilterControls() {
  const form = $("#filters");
  const entries = [...new FormData(form)].filter(([, value]) => String(value).trim());
  $("#resetFilters").classList.toggle("d-none", entries.length === 0);
  const advanced = ["activity_status", "vehicle_type", "document_expiry", "trash"].filter(
    (name) => form.elements[name].value,
  ).length;
  $("#advancedFilterCount").textContent = advanced ? "(" + advanced + ")" : "";
}
// Lấy lại danh sách theo bộ lọc rồi cập nhật bảng, không tải lại trang.
async function loadDrivers(page = 1) {
  updateFilterControls();
  const sequence = ++listSequence;
  const params = Object.fromEntries(new FormData($("#filters")));
  if (currentView === "pending") params.profile_status = "pending";
  const data = await api("drivers", null, { ...params, page });
  if (sequence !== listSequence) return;
  currentPage = data.page;
  if (!$("#adminAreaMap"))
    $("#adminMapSlot").innerHTML = AreaMaps.card(
      "adminAreaMap",
      "Phân bố theo khu vực đang lọc",
    );
  AreaMaps.render(
    "adminAreaMap",
    data.selected_area ? [data.selected_area] : data.map_areas,
  );
  $("#listSummary").textContent =
    `${params.trash === "1" ? "Thùng rác tài xế" : "Danh sách người vận chuyển"} · ${data.total} kết quả`;
  $("#driverTable").innerHTML = table(data.items);
  document.querySelectorAll("[data-profile-tab]").forEach((b) => {
    const selected =
      params.trash !== "1" &&
      b.dataset.profileTab === ($('#filters [name="profile_status"]').value || "");
    b.classList.toggle("selected", selected);
    b.setAttribute("aria-pressed", selected ? "true" : "false");
  });
  $("#resultCount").textContent =
    `${data.total} tài xế · Trang ${data.page}/${data.pages}`;
  const start = Math.max(1, data.page - 2),
    end = Math.min(data.pages, data.page + 2);
  $("#pagination").innerHTML =
    `<button
      class="btn btn-sm btn-light"
      data-page="${data.page - 1}"
      ${data.page === 1 ? "disabled" : ""}
    >←</button>` +
    Array.from({ length: end - start + 1 }, (_, i) => start + i)
      .map(
        (n) => `
          <button
            class="btn btn-sm ${n === data.page ? "btn-primary" : "btn-light"}"
            data-page="${n}"
          >
            ${n}
          </button>
        `,
      )
      .join("") +
    `
      <button
        class="btn btn-sm btn-light"
        data-page="${data.page + 1}"
        ${data.page === data.pages ? "disabled" : ""}
      >
        →
      </button>
    `;
}
async function loadAreas() {
  areas = await api("areas");
  document.querySelectorAll(".area-select").forEach((el) => {
    const old = el.value;
    el.innerHTML =
      '<option value="">Tất cả khu vực</option>' +
      areas
        .map(
          (a) => `
            <option value="${a.id}">
              ${esc(a.area_name)}${Number(a.is_active) ? "" : " (Ngừng sử dụng)"}
            </option>
          `,
        )
        .join("");
    el.value = old;
  });
  $("#areaTable").innerHTML = `
    <table class="table">
      <thead>
        <tr>
          <th>MÃ KHU VỰC</th>
          <th>TÊN KHU VỰC</th>
          <th>MÔ TẢ</th>
          <th>TỌA ĐỘ TRUNG TÂM</th>
          <th>TRẠNG THÁI</th>
          <th></th>
        </tr>
      </thead>
      <tbody>
        ${areas
          .map(
            (a) => `
              <tr>
                <td>${esc(a.area_code)}</td>
                <td>${esc(a.area_name)}</td>
                <td>${esc(a.description)}</td>
                <td>
                  ${
                    a.latitude !== null && a.longitude !== null
                      ? esc(a.latitude) + ", " + esc(a.longitude)
                      : "Chưa khai báo"
                  }
                </td>
                <td>${Number(a.is_active) ? "Đang sử dụng" : "Ngừng sử dụng"}</td>
                <td>
                  <button class="btn btn-sm btn-light" data-area="${a.id}">
                    Chỉnh sửa
                  </button>
                </td>
              </tr>
            `,
          )
          .join("")}
      </tbody>
    </table>
  `;
  if (!$("#operatingAreasMap"))
    $("#areasMapSlot").innerHTML = AreaMaps.card(
      "operatingAreasMap",
      "Tâm các khu vực hoạt động",
    );
  if (currentView === "areas") AreaMaps.render("operatingAreasMap", areas);
}
async function setView(view, preset = null) {
  const previousView = currentView;
  currentView = view;
  $("#globalError").classList.add("d-none");
  document
    .querySelectorAll("[data-view]")
    .forEach((el) => el.classList.toggle("active", el.dataset.view === view));
  ["dashboard", "drivers", "areas", "settings"].forEach((v) =>
    $("#" + v + "View").classList.toggle(
      "d-none",
      v !== (view === "pending" ? "drivers" : view),
    ),
  );
  const titles = {
    dashboard: [
      "Tổng quan hoạt động",
      "Theo dõi đội ngũ và xử lý hồ sơ tài xế tại một nơi.",
    ],
    drivers: [
      "Quản lý người vận chuyển",
      "Tìm kiếm, cập nhật và quản lý toàn bộ đội ngũ tài xế.",
    ],
    pending: [
      "Duyệt hồ sơ tài xế",
      "Kiểm tra giấy tờ và phương tiện trước khi phê duyệt.",
    ],
    areas: ["Khu vực hoạt động", "Quản lý các địa bàn tài xế đăng ký hoạt động."],
    settings: ["Cài đặt", "Điều chỉnh không gian làm việc của bạn."],
  };
  $("#pageTitle").textContent = titles[view][0];
  $("#pageSubtitle").textContent = titles[view][1];
  $("#addDriver").classList.toggle(
    "d-none",
    !["dashboard", "drivers", "pending"].includes(view),
  );
  const filters = $("#filters");
  if (preset !== null || (previousView !== view && ["drivers", "pending"].includes(view)))
    filters.reset();
  filters.elements.profile_status.disabled = view === "pending";
  if (view === "pending") filters.elements.profile_status.value = "pending";
  if (preset)
    Object.entries(preset).forEach(([key, value]) => {
      if (filters.elements[key]) filters.elements[key].value = value;
    });
  if (view === "dashboard") {
    await refreshStats();
    $("#recentDrivers").innerHTML = table((await api("drivers")).items.slice(0, 5));
  } else if (view === "areas") await loadAreas();
  else if (view !== "settings") await loadDrivers();
}
const docImages = (names) => `
  <div class="doc-images">
    ${names
      .filter(Boolean)
      .map(
        (n) => `
          <a href="${media(n)}" target="_blank" rel="noopener">
            <img src="${media(n)}" alt="Ảnh giấy tờ, mở để xem đầy đủ" />
          </a>
        `,
      )
      .join("")}
  </div>
`;
async function showDetail(id) {
  currentDriver = await api("detail", null, { id });
  const d = currentDriver,
    c = d.checklist,
    a = d.account;
  $("#detailTitle").textContent = "Hồ sơ đối tác · " + d.driver_code;
  const timeline = (items, activity = false) =>
    items
      .map(
        (r) => `
          <article class="record-timeline">
            <span></span>
            <div>
              ${
                activity
                  ? badge(r.old_status) + " → " + badge(r.new_status)
                  : badge(r.decision)
              }
              <p>${esc(r.reason)}</p>
              <small>
                ${esc(r.admin_name || "Hệ thống")} · ${esc(r.reviewed_at || r.changed_at)}
              </small>
            </div>
          </article>
        `,
      )
      .join("") || '<p class="muted">Chưa có lịch sử.</p>';
  $("#detailBody").innerHTML = `
    <div class="record-layout">
      <div class="record-main">
        <div class="record-identity">
          ${photo(d)}
          <div>
            <h2>${esc(d.full_name)}</h2>
            <span>${esc(d.driver_code)} · ${esc(d.area_name)}</span>
          </div>
          <button class="btn btn-sm btn-light ms-auto" data-command="edit-driver">
            Chỉnh sửa
          </button>
        </div>
        <nav class="record-tabs" role="group" aria-label="Nội dung hồ sơ">
          <button class="selected" data-record-tab="overview">Tổng quan</button>
          <button data-record-tab="documents">
            Giấy tờ
            <b>${d.documents.length}</b>
          </button>
          <button data-record-tab="vehicles">
            Phương tiện
            <b>${d.vehicles.length}</b>
          </button>
          <button data-record-tab="history">Lịch sử</button>
        </nav>
        <section data-record-pane="overview">
          <h3 class="record-section-title">Thông tin tài xế</h3>
          <dl class="record-info">
            <dt>Số điện thoại</dt>
            <dd>${esc(d.phone)}</dd>
            <dt>Email</dt>
            <dd>${esc(d.email || "Chưa khai báo")}</dd>
            <dt>Ngày sinh</dt>
            <dd>${esc(d.date_of_birth || "Chưa khai báo")}</dd>
            <dt>Giới tính</dt>
            <dd>${esc(labels[d.gender] || "Chưa khai báo")}</dd>
            <dt>Địa chỉ</dt>
            <dd>${esc(d.address || "Chưa khai báo")}</dd>
            <dt>Ngày đăng ký</dt>
            <dd>${esc(d.registered_at)}</dd>
          </dl>
          ${AreaMaps.card("recordAreaMap", "Khu vực đăng ký hoạt động")}
          <div class="record-completeness">
            <h3>
              Mức độ hoàn thiện hồ sơ
              <span>${c.completed}/${c.total}</span>
            </h3>
            ${c.steps
              .map(
                (s) => `
                  <div>
                    <b class="${s.complete ? "done" : "not-done"}">
                      ${s.complete ? "✓" : "!"}
                    </b>
                    <span>
                      <strong>${esc(s.title)}</strong>
                      <small>
                        ${s.complete ? "Đã đủ thông tin" : esc(s.missing.join(", "))}
                      </small>
                    </span>
                  </div>
                `,
              )
              .join("")}
          </div>
          ${
            d.rejection_reason
              ? `
                <div class="alert alert-warning mt-3 small">
                  <strong>Yêu cầu bổ sung:</strong>
                  ${esc(d.rejection_reason)}
                </div>
              `
              : ""
          }
        </section>
        <section data-record-pane="documents" class="d-none">
          <div class="panel-heading">
            <h3 class="record-section-title">Tài liệu xác minh</h3>
            <button class="btn btn-sm btn-light" data-command="document">
              + Bổ sung
            </button>
          </div>
          <div class="doc-grid">
            ${
              d.documents
                .map(
                  (doc) => `
                  <article class="doc-card">
                    <h4>${esc(labels[doc.document_type])}</h4>
                    ${badge(doc.verification_status)}
                    <dl class="doc-info">
                      <dt>Số giấy tờ</dt>
                      <dd>${esc(doc.document_number)}</dd>
                      ${
                        doc.license_class
                          ? `
                            <dt>Hạng</dt>
                            <dd>${esc(doc.license_class)}</dd>
                          `
                          : ""
                      }
                      <dt>Ngày cấp</dt>
                      <dd>${esc(doc.issued_date || "Chưa có")}</dd>
                      <dt>Hết hạn</dt>
                      <dd>
                        ${doc.expiry_date ? expiryLabel(doc.expiry_date) : "Không ghi"}
                      </dd>
                    </dl>
                    ${docImages([doc.front_image_path, doc.back_image_path])}
                    <button class="btn btn-sm btn-light mt-3" data-document="${doc.id}">
                      Chỉnh sửa
                    </button>
                  </article>
                `,
                )
                .join("") || '<div class="empty">Chưa có giấy tờ.</div>'
            }
          </div>
        </section>
        <section data-record-pane="vehicles" class="d-none">
          <div class="panel-heading">
            <h3 class="record-section-title">Phương tiện đăng ký</h3>
            <button class="btn btn-sm btn-light" data-command="vehicle">
              + Thêm phương tiện
            </button>
          </div>
          ${
            d.vehicles
              .map(
                (v) => `
                <article class="record-vehicle">
                  <span class="record-vehicle-icon">▰</span>
                  <div>
                    <h4>${esc(v.license_plate)}</h4>
                    <p>
                      ${esc(labels[v.vehicle_type])} · ${esc(v.brand)} ${esc(v.model)}
                    </p>
                    <small>
                      ${esc(labels[v.status])} · ${esc(v.load_capacity_kg || 0)} kg
                    </small>
                    ${docImages([v.registration_image_path])}
                  </div>
                  <button class="btn btn-sm btn-light ms-auto" data-vehicle="${v.id}">
                    Chỉnh sửa
                  </button>
                </article>
              `,
              )
              .join("") || '<div class="empty">Chưa có phương tiện.</div>'
          }
        </section>
        <section data-record-pane="history" class="d-none">
          <h3 class="record-section-title">Lịch sử xóa / khôi phục</h3>
          ${
            (d.deletion_history || [])
              .map(
                (h) => `
                <article class="record-timeline">
                  <span></span>
                  <div>
                    <strong>
                      ${h.action === "delete" ? "Xóa vào thùng rác" : "Khôi phục hồ sơ"}
                    </strong>
                    <p>${esc(h.reason)}</p>
                    <small>${esc(h.admin_name)} · ${esc(h.created_at)}</small>
                  </div>
                </article>
              `,
              )
              .join("") || '<p class="muted">Chưa có thao tác.</p>'
          }
          <h3 class="record-section-title">Lịch sử hồ sơ</h3>
          ${timeline(d.reviews)}
          <h3 class="record-section-title mt-4">Lịch sử hoạt động</h3>
          ${timeline(d.history, true)}
        </section>
      </div>
      <aside class="record-sidebar">
        <span class="section-kicker">TRẠNG THÁI HỒ SƠ</span>
        <div class="record-status">${badge(d.profile_status)}</div>
        <dl class="record-meta">
          <dt>Gửi xét duyệt</dt>
          <dd>${esc(d.submitted_at || "Chưa gửi hồ sơ")}</dd>
          <dt>Tình trạng hợp tác</dt>
          <dd>${badge(d.activity_status)}</dd>
        </dl>
        <div class="record-actions">
          <button
            class="btn btn-outline-danger"
            data-delete="${d.id}"
            data-code="${esc(d.driver_code)}"
            data-name="${esc(d.full_name)}"
          >
            Xóa tài xế
          </button>
          ${
            d.profile_status === "pending"
              ? `
                <button
                  class="btn btn-primary"
                  data-command="approve"
                  ${c.ready ? "" : 'disabled title="Hồ sơ còn thiếu thông tin"'}
                >
                  ✓ Phê duyệt hồ sơ
                </button>
                <button class="btn btn-light" data-command="reject">
                  Yêu cầu bổ sung
                </button>
              `
              : ["draft", "rejected"].includes(d.profile_status)
                ? `
                  <button
                    class="btn btn-primary"
                    data-command="submit-profile"
                    ${c.ready ? "" : "disabled"}
                  >
                    Gửi hồ sơ xét duyệt →
                  </button>
                  <small>
                    ${
                      c.ready
                        ? "Hồ sơ đủ thông tin để gửi."
                        : "Cần hoàn thiện các mục còn thiếu trước khi gửi."
                    }
                  </small>
                `
                : '<p class="record-approved-note">✓ Hồ sơ đã được duyệt.</p>'
          }
          <button class="btn btn-light" data-command="status">
            Quản lý trạng thái hợp tác
          </button>
        </div>
        <div class="record-account">
          <span class="section-kicker">TÀI KHOẢN ĐĂNG NHẬP</span>
          <strong>${a ? esc(a.username) : "Chưa cấp tài khoản"}</strong>
          <small>
            ${
              a
                ? Number(a.is_active)
                  ? "Cho phép đăng nhập"
                  : "Đang khóa đăng nhập"
                : "Tài xế có thể tự đăng ký hoặc được Admin cấp."
            }
          </small>
          <button class="btn btn-sm btn-light" data-command="driver-account">
            ${a ? "Quản lý tài khoản" : "Cấp tài khoản"}
          </button>
        </div>
        <div class="record-note">
          Khi lưu thay đổi giấy tờ hoặc phương tiện, hồ sơ trở về bản nháp và cần gửi xét
          duyệt lại.
        </div>
      </aside>
    </div>
  `;
  AreaMaps.render("recordAreaMap", [
    {
      id: d.area_id,
      area_name: d.area_name,
      latitude: d.latitude,
      longitude: d.longitude,
      is_active: d.area_is_active,
    },
  ]);
  detail.show();
}

function documentEditor(doc = {}) {
  openEditor(
    "Bổ sung giấy tờ",
    "document-save",
    hidden("driver_id", currentDriver.id) +
      `
        <div class="row g-3">
          ${select(
            "Loại giấy tờ",
            "document_type",
            { identity: "CCCD / Căn cước", license: "Giấy phép lái xe" },
            doc.document_type || "identity",
          )}${input(
            "Số giấy tờ",
            "document_number",
            doc.document_number || "",
            "text",
            true,
          )}${input(
            "Hạng giấy phép (nếu có)",
            "license_class",
            doc.license_class || "",
          )}${input("Ngày cấp", "issued_date", doc.issued_date || "", "date")}${input(
            "Ngày hết hạn (nếu có)",
            "expiry_date",
            doc.expiry_date || "",
            "date",
          )}${input("Ảnh mặt trước", "front_image", "", "file")}${input(
            "Ảnh mặt sau",
            "back_image",
            "",
            "file",
          )}
        </div>
        <p class="small text-secondary mt-3">
          Mỗi tài xế có một bản ghi cho mỗi loại giấy tờ. Để trống ảnh để giữ ảnh hiện
          tại. Mỗi ảnh tối đa 3 MB.
        </p>
      `,
    () => refreshProfileDetail(currentDriver.id),
  );
}
function vehicleEditor(v = {}) {
  openEditor(
    v.id ? "Sửa phương tiện" : "Thêm phương tiện",
    "vehicle-save",
    hidden("driver_id", currentDriver.id) +
      hidden("id", v.id || "") +
      `
        <div class="row g-3">
          ${select(
            "Loại xe",
            "vehicle_type",
            { motorbike: "Xe máy", car: "Ô tô", truck: "Xe tải" },
            v.vehicle_type || "motorbike",
          )}${input(
            "Biển số",
            "license_plate",
            v.license_plate || "",
            "text",
            true,
          )}${input("Hãng xe", "brand", v.brand || "")}${input(
            "Dòng xe",
            "model",
            v.model || "",
          )}${input(
            "Tải trọng (kg)",
            "load_capacity_kg",
            v.load_capacity_kg || "",
            "number",
          )}${select(
            "Tình trạng",
            "status",
            { in_use: "Đang sử dụng", maintenance: "Bảo trì", inactive: "Ngừng sử dụng" },
            v.status || "in_use",
          )}${input("Ảnh đăng ký xe (tối đa 3 MB)", "registration_image", "", "file")}
        </div>
      `,
    () => refreshProfileDetail(currentDriver.id),
  );
}
function areaEditor(a = {}) {
  openEditor(
    a.id ? "Sửa khu vực" : "Thêm khu vực",
    "area-save",
    hidden("id", a.id || "") +
      `
        <div class="row g-3">
          ${input("Mã khu vực", "area_code", a.area_code || "", "text", true)}${input(
            "Tên khu vực",
            "area_name",
            a.area_name || "",
            "text",
            true,
          )}${input("Mô tả", "description", a.description || "")}${select(
            "Trạng thái",
            "is_active",
            { 1: "Đang sử dụng", 0: "Ngừng sử dụng" },
            a.is_active ?? 1,
          )}${input(
            "Vĩ độ tâm khu vực",
            "latitude",
            a.latitude ?? "",
            "number",
            true,
          )}${input(
            "Kinh độ tâm khu vực",
            "longitude",
            a.longitude ?? "",
            "number",
            true,
          )}
        </div>
        ${AreaMaps.card("areaEditorMap", "Khai báo tọa độ trung tâm")}
      `,
  );
  AreaMaps.editor(
    "areaEditorMap",
    $('#editorBody [name="latitude"]'),
    $('#editorBody [name="longitude"]'),
    a,
  );
}
// Hộp thoại xác nhận dùng chung cho xóa mềm và khôi phục.
function driverDeletionEditor(id, code, name, restore = false) {
  openEditor(
    restore ? "Khôi phục tài xế" : "Xóa tài xế",
    restore ? "driver-restore" : "driver-delete",
    hidden("driver_id", id) +
      `
        <p><strong>${esc(name)} · ${esc(code)}</strong></p>
        <p class="small">
          ${
            restore
              ? "Hồ sơ sẽ trở lại danh sách. " +
                "Admin cần kiểm tra và cấp lại quyền đăng nhập; " +
                "tài xế đang hoạt động sẽ chuyển sang chưa hoạt động."
              : "Tài xế sẽ được chuyển vào thùng rác, " +
                "ẩn khỏi danh sách, thống kê và bản đồ; " +
                "tài khoản ngừng truy cập ngay. " +
                "Giấy tờ và lịch sử vẫn được giữ để có thể khôi phục."
          }
        </p>
        <label class="form-label" for="deletionReason">Lý do *</label>
        <textarea
          id="deletionReason"
          name="reason"
          class="form-control"
          required
          maxlength="500"
          rows="3"
        ></textarea>
        <label class="form-label mt-3" for="confirmDriverCode">
          Nhập mã ${esc(code)} để xác nhận *
        </label>
        <input
          id="confirmDriverCode"
          name="confirm_code"
          class="form-control"
          required
          autocomplete="off"
        />
      `,
  );
  const button = $('#editorForm [type="submit"]');
  button.textContent = restore ? "Khôi phục tài xế" : "Xác nhận xóa";
  button.classList.toggle("btn-danger", !restore);
  button.classList.toggle("btn-primary", restore);
}
function driverAccountEditor() {
  const a = currentDriver.account || {};
  openEditor(
    a.username ? "Quản lý tài khoản tài xế" : "Cấp tài khoản tài xế",
    "driver-account-save",
    hidden("driver_id", currentDriver.id) +
      `
        <div class="row g-3">
          ${input("Tên đăng nhập", "username", a.username || "", "text", true)}${input(
            a.username
              ? "Mật khẩu mới (để trống để giữ nguyên)"
              : "Mật khẩu (ít nhất 10 ký tự)",
            "password",
            "",
            "password",
            !a.username,
          )}${select(
            "Quyền đăng nhập",
            "is_active",
            { 1: "Cho phép đăng nhập", 0: "Khóa đăng nhập" },
            a.is_active ?? 1,
          )}
        </div>
        <p class="small text-secondary mt-3">
          Tài khoản chỉ truy cập hồ sơ của tài xế này. Khóa đăng nhập độc lập với trạng
          thái hợp tác.
        </p>
      `,
    () => showDetail(currentDriver.id),
  );
}
if ($("#dashboardView")) {
  editor = new bootstrap.Modal($("#editorModal"));
  detail = new bootstrap.Modal($("#detailModal"));
  // Lưu form: khóa nút, gửi AJAX, cập nhật danh sách; nếu lỗi thì giữ dữ liệu đang nhập.
  $("#editorForm").addEventListener("submit", async (e) => {
    e.preventDefault();
    const button = e.target.querySelector('[type="submit"]');
    busy(button, true);
    e.target.querySelector(".form-error").textContent = "";
    try {
      await api(editorAction, new FormData(e.target));
      const callback = afterSave;
      const hiddenEvent = new Promise((resolve) =>
        $("#editorModal").addEventListener("hidden.bs.modal", resolve, {
          once: true,
        }),
      );
      editor.hide();
      await hiddenEvent;
      bootstrap.Toast.getOrCreateInstance($("#successToast")).show();
      await loadAreas();
      await refreshStats();
      if (currentView === "drivers" || currentView === "pending")
        await loadDrivers(currentPage);
      else if (currentView === "dashboard")
        $("#recentDrivers").innerHTML = table((await api("drivers")).items.slice(0, 5));
      if (callback) await callback();
    } catch (err) {
      const message = e.target.querySelector(".form-error");
      message.textContent = err.message;
      message.scrollIntoView({ block: "nearest" });
    } finally {
      busy(button, false);
    }
  });
  document.querySelectorAll("[data-view]").forEach((el) =>
    el.addEventListener(
      "click",
      run(() => setView(el.dataset.view)),
    ),
  );
  $("#addDriver").onclick = () => driverEditor();
  $("#addArea").onclick = () => areaEditor();
  $("#goPending").onclick = run(() => setView("pending"));
  $("#allDrivers").onclick = run(() => setView("drivers", {}));
  $("#goExpiring").onclick = run(() =>
    setView("drivers", { document_expiry: "attention" }),
  );
  $("#adminExpiryShortcut").onclick = run(() =>
    setView("drivers", { document_expiry: "attention" }),
  );
  $("#queueAll").onclick = run(() => setView("pending", {}));

  document.querySelectorAll("[data-profile-tab]").forEach((b) =>
    b.addEventListener(
      "click",
      run(() => setView("drivers", { profile_status: b.dataset.profileTab })),
    ),
  );
  $("#resetFilters").onclick = run(() => setView(currentView, {}));
  $("#advancedFiltersToggle").onclick = () => {
    const open = $("#advancedFiltersToggle").getAttribute("aria-expanded") !== "true";
    $("#advancedFiltersToggle").setAttribute("aria-expanded", String(open));
    $("#advancedFilters").classList.toggle("d-none", !open);
  };
  $("#toggleDriverMap").onclick = run(async () => {
    const open = $("#toggleDriverMap").getAttribute("aria-expanded") !== "true";
    $("#toggleDriverMap").setAttribute("aria-expanded", String(open));
    $("#toggleDriverMap").textContent = open ? "Thu gọn bản đồ" : "Mở rộng bản đồ";
    $("#adminMapSlot").classList.toggle("d-none", !open);
    if (open) await loadDrivers(currentPage);
  });
  $("#statsCards").addEventListener(
    "click",
    run(async (e) => {
      const card = e.target.closest("[data-quick]");
      if (!card) return;
      const quick = card.dataset.quick;
      await setView(
        quick === "pending" ? "pending" : "drivers",
        quick === "active"
          ? { activity_status: "active" }
          : quick === "blocked"
            ? { activity_status: "blocked" }
            : {},
      );
    }),
  );
  $("#accountButton").onclick = run(async () => {
    const account = await api("account");
    $("#accountBody").innerHTML = `
      <dl class="settings-info">
        <dt>Họ và tên</dt>
        <dd>${esc(account.full_name)}</dd>
        <dt>Tên đăng nhập</dt>
        <dd>${esc(account.username)}</dd>
        <dt>Vai trò</dt>
        <dd>Quản trị viên</dd>
      </dl>
    `;
    bootstrap.Modal.getOrCreateInstance($("#accountModal")).show();
  });
  $("#settingsButton").onclick = run(() => setView("settings"));
  let compact = false;
  try {
    compact = localStorage.getItem("aha.compactTables") === "1";
  } catch {}
  $("#compactTables").checked = compact;
  document.body.classList.toggle("compact-tables", compact);
  $("#compactTables").addEventListener("change", (e) => {
    document.body.classList.toggle("compact-tables", e.target.checked);
    try {
      localStorage.setItem("aha.compactTables", e.target.checked ? "1" : "0");
    } catch {}
  });
  let debounce;
  $("#filters").addEventListener("input", () => {
    clearTimeout(debounce);
    debounce = setTimeout(
      run(() => loadDrivers()),
      300,
    );
  });
  $("#filters").addEventListener("submit", (e) => e.preventDefault());
  document.addEventListener(
    "click",
    run(async (e) => {
      const b = e.target.closest("button");
      if (!b) return;
      if (b.dataset.recordTab) {
        document
          .querySelectorAll("[data-record-tab]")
          .forEach((x) => x.classList.toggle("selected", x === b));
        document
          .querySelectorAll("[data-record-pane]")
          .forEach((x) =>
            x.classList.toggle("d-none", x.dataset.recordPane !== b.dataset.recordTab),
          );
      }
      if (b.dataset.delete || b.dataset.restore) {
        driverDeletionEditor(
          b.dataset.delete || b.dataset.restore,
          b.dataset.code,
          b.dataset.name,
          !!b.dataset.restore,
        );
        return;
      }
      if (b.dataset.detail) await showDetail(b.dataset.detail);
      if (b.dataset.page) await loadDrivers(Number(b.dataset.page));
      if (b.dataset.area) areaEditor(areas.find((a) => String(a.id) === b.dataset.area));
      if (b.dataset.document)
        documentEditor(
          currentDriver.documents.find((d) => String(d.id) === b.dataset.document),
        );
      if (b.dataset.vehicle)
        vehicleEditor(
          currentDriver.vehicles.find((v) => String(v.id) === b.dataset.vehicle),
        );
      if (b.dataset.command) {
        const cmd = b.dataset.command;
        if (cmd === "submit-profile") {
          openEditor(
            "Gửi hồ sơ xét duyệt",
            "submit-profile",
            hidden("driver_id", currentDriver.id) +
              "<p>Hồ sơ sẽ chuyển vào hàng đợi xét duyệt sau khi gửi.</p>",
            () => showDetail(currentDriver.id),
          );
          $('#editorForm [type="submit"]').textContent = "Gửi hồ sơ";
        }
        if (cmd === "driver-account") driverAccountEditor();
        if (cmd === "edit-driver") driverEditor(currentDriver);
        if (cmd === "document") documentEditor();
        if (cmd === "vehicle") vehicleEditor();
        if (["approve", "reject"].includes(cmd))
          openEditor(
            cmd === "approve" ? "Duyệt hồ sơ tài xế" : "Từ chối hồ sơ tài xế",
            "review",
            hidden("driver_id", currentDriver.id) +
              hidden("decision", cmd === "approve" ? "approved" : "rejected") +
              `
                <p class="small text-secondary">
                  ${
                    cmd === "approve"
                      ? "Kiểm tra giấy tờ còn hạn, ảnh hai mặt và đăng ký phương tiện trước khi duyệt."
                      : "Nhập lý do để lưu vào hồ sơ và lịch sử."
                  }
                </p>
                <label class="form-label">Nhận xét / Lý do *</label>
                <textarea
                  name="reason"
                  class="form-control"
                  required
                  maxlength="500"
                  rows="3"
                ></textarea>
              `,
            () => refreshProfileDetail(currentDriver.id),
          );
        if (cmd === "status")
          openEditor(
            "Thay đổi trạng thái hoạt động",
            "status",
            hidden("driver_id", currentDriver.id) +
              `
                <div class="row g-3">
                  ${select(
                    "Trạng thái mới",
                    "activity_status",
                    {
                      inactive: "Chưa hoạt động",
                      active: "Đang hoạt động",
                      suspended: "Tạm ngưng",
                      blocked: "Bị khóa",
                      resigned: "Đã nghỉ",
                    },
                    currentDriver.activity_status,
                  )}
                </div>
                <label class="form-label mt-3">Lý do *</label>
                <textarea
                  name="reason"
                  class="form-control"
                  maxlength="500"
                  required
                  rows="3"
                ></textarea>
              `,
            () => refreshProfileDetail(currentDriver.id),
          );
      }
    }),
  );
  $("#passwordButton").onclick = () =>
    openEditor(
      "Đổi mật khẩu",
      "password",
      `
        <div class="row g-3">
          ${input("Mật khẩu hiện tại", "current_password", "", "password", true)}${input(
            "Mật khẩu mới (ít nhất 10 ký tự)",
            "new_password",
            "",
            "password",
            true,
          )}
        </div>
      `,
    );
  $("#logoutButton").onclick = run(async () => {
    await api("logout", new FormData());
    location.reload();
  });
  run(async () => {
    await loadAreas();
    await setView("dashboard");
  })();
}

document.addEventListener("change", (e) => {
  const field = e.target;
  if (!(field instanceof HTMLInputElement) || field.type !== "file") return;
  const previous = field.parentElement.querySelector(".upload-preview");
  if (previous) previous.remove();
  field.setCustomValidity("");
  if (!field.files?.[0]) return;
  const file = field.files[0];
  if (file.size > 3 * 1024 * 1024) {
    field.setCustomValidity("Ảnh phải nhỏ hơn 3 MB.");
    field.reportValidity();
    return;
  }
  field.setCustomValidity("");
  if (!file.type.startsWith("image/")) return;
  const preview = document.createElement("img");
  preview.className = "upload-preview";
  preview.alt = "Ảnh đã chọn, chưa lưu";
  const url = URL.createObjectURL(file);
  preview.onload = () => URL.revokeObjectURL(url);
  preview.src = url;
  field.insertAdjacentElement("afterend", preview);
});
