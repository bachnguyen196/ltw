"use strict";
window.AreaMaps = (() => {
  const instances = new Map();
  const caption = "Điểm trung tâm khu vực đăng ký hoạt động";
  const isCoordinate = (a) =>
    a &&
    a.latitude !== null &&
    a.longitude !== null &&
    a.latitude !== "" &&
    a.longitude !== "" &&
    Number.isFinite(Number(a.latitude)) &&
    Number.isFinite(Number(a.longitude)) &&
    Math.abs(Number(a.latitude)) <= 90 &&
    Math.abs(Number(a.longitude)) <= 180;
  const icon = (inactive) =>
    L.divIcon({
      className: "area-pin-wrapper",
      html: `<span class="area-pin ${inactive ? "area-pin-inactive" : ""}"><span></span></span>`,
      iconSize: [32, 40],
      iconAnchor: [16, 38],
      popupAnchor: [0, -35],
    });
  function card(id, title = "Khu vực hoạt động") {
    return `<section class="area-map-card"><div class="area-map-heading"><strong>${title}</strong><span id="${id}Summary" class="area-map-summary"></span></div><div id="${id}" class="area-map-viewport" role="region" aria-label="Bản đồ tâm khu vực hoạt động"></div><p id="${id}Status" class="area-map-status" role="status"></p><div class="area-map-caption"><span class="map-caption-dot"></span>${caption}</div></section>`;
  }
  function render(id, entries = [], options = {}) {
    const element = document.getElementById(id);
    if (!element) return;
    if (typeof L === "undefined") {
      element.textContent = "Không tải được bản đồ. Bạn vẫn có thể chọn và lưu khu vực.";
      element.classList.add("area-map-unavailable");
      return;
    }
    let state = instances.get(id);
    if (state && state.element !== element) {
      state.resize?.disconnect();
      state.map.remove();
      instances.delete(id);
      state = null;
    }
    if (!state) {
      const map = L.map(element, {
        scrollWheelZoom: false,
        minZoom: 2,
        maxZoom: 18,
      }).setView([16.05, 106.15], 5);
      state = {
        element,
        map,
        group: L.layerGroup().addTo(map),
        click: null,
        fit: null,
      };
      instances.set(id, state);
      const tiles = L.tileLayer(
        window.AHA_MAP_CONFIG?.tileUrl || "https://tile.openstreetmap.de/{z}/{x}/{y}.png",
        {
          maxZoom: 18,
          attribution:
            window.AHA_MAP_CONFIG?.attribution ||
            '&copy; <a href="https://www.openstreetmap.org/copyright" target="_blank" rel="noopener">OpenStreetMap</a> contributors · <a href="https://tile.openstreetmap.de/" target="_blank" rel="noopener">OpenStreetMap DE</a>',
        },
      ).addTo(map);
      tiles.on("tileerror", () => {
        const status = document.getElementById(id + "Status");
        if (status)
          status.textContent =
            "Không tải được một phần nền bản đồ. Tọa độ và dấu ghim khu vực vẫn được giữ.";
      });
      state.resize = new ResizeObserver(() => {
        if (element.clientWidth && element.clientHeight) {
          map.invalidateSize({ pan: false });
          if (state.fit) {
            state.fit();
            state.fit = null;
          }
        }
      });
      state.resize.observe(element);
    }
    state.group.clearLayers();
    if (state.click) state.map.off("click", state.click);
    const distinct = Array.from(new Map(entries.map((a) => [String(a.id), a])).values());
    const valid = distinct.filter(isCoordinate),
      status = document.getElementById(id + "Status"),
      summary = document.getElementById(id + "Summary");
    if (status)
      status.textContent = options.editable
        ? "Nhấp vào bản đồ hoặc kéo ghim để chọn tọa độ trung tâm."
        : distinct.length > valid.length
          ? "Có khu vực chưa khai báo tọa độ trung tâm."
          : !valid.length
            ? options.emptyMessage || "Chưa có khu vực phù hợp với bộ lọc."
            : "";
    if (summary)
      summary.textContent =
        distinct.length === 1
          ? distinct[0].area_name
          : valid.length
            ? `${valid.length} khu vực`
            : options.editable
              ? "Chọn tâm khu vực"
              : "";
    element.dataset.areaCount = String(valid.length);
    delete element.dataset.centerLatitude;
    delete element.dataset.centerLongitude;
    function marker(a) {
      const lat = Number(a.latitude),
        lng = Number(a.longitude);
      const pin = L.marker([lat, lng], {
        icon: icon(Number(a.is_active) === 0),
        draggable: !!options.editable,
        title: a.area_name || caption,
        alt: caption,
      }).addTo(state.group);
      const popup = document.createElement("div");
      const title = document.createElement("strong");
      title.textContent = a.area_name || "Tâm khu vực";
      popup.append(title);
      const description = document.createElement("p");
      description.textContent = caption;
      popup.append(description);
      if (a.driver_count !== undefined) {
        const count = document.createElement("p");
        count.textContent = `${Number(a.driver_count)} tài xế phù hợp bộ lọc`;
        popup.append(count);
      }
      if (Number(a.is_active) === 0) {
        const note = document.createElement("p");
        note.textContent = "Khu vực đã ngừng sử dụng";
        popup.append(note);
      }
      const coords = document.createElement("small");
      coords.textContent = `${lat.toFixed(6)}, ${lng.toFixed(6)}`;
      popup.append(coords);
      pin.bindPopup(popup);
      if (options.editable)
        pin.on("dragend", () => {
          const p = pin.getLatLng();
          element.dataset.centerLatitude = String(p.lat);
          element.dataset.centerLongitude = String(p.lng);
          options.onPick?.(p.lat, p.lng);
        });
      return pin;
    }
    valid.forEach(marker);
    if (valid.length === 1) {
      element.dataset.centerLatitude = String(Number(valid[0].latitude));
      element.dataset.centerLongitude = String(Number(valid[0].longitude));
    }
    const fit = () => {
      if (valid.length === 1)
        state.map.setView(
          [Number(valid[0].latitude), Number(valid[0].longitude)],
          options.zoom || 12,
          { animate: false },
        );
      else if (valid.length > 1)
        state.map.fitBounds(
          valid.map((a) => [Number(a.latitude), Number(a.longitude)]),
          { padding: [35, 35], maxZoom: 12, animate: false },
        );
      else state.map.setView([16.05, 106.15], 5, { animate: false });
    };
    if (element.clientWidth && element.clientHeight) {
      state.fit = null;
      state.map.invalidateSize({ pan: false });
      fit();
    } else state.fit = fit;
    if (options.editable) {
      state.click = (e) => {
        state.group.clearLayers();
        marker({
          id: "editor",
          area_name: "Tâm khu vực",
          latitude: e.latlng.lat,
          longitude: e.latlng.lng,
          is_active: 1,
        });
        element.dataset.areaCount = "1";
        element.dataset.centerLatitude = String(e.latlng.lat);
        element.dataset.centerLongitude = String(e.latlng.lng);
        options.onPick?.(e.latlng.lat, e.latlng.lng);
      };
      state.map.on("click", state.click);
    }
  }
  function bindSelect(select, areas, id) {
    const update = () => {
      const area = areas.find((a) => String(a.id) === select.value);
      render(id, area ? [area] : [], {
        emptyMessage: "Chọn một khu vực để xem điểm trung tâm.",
      });
    };
    select.addEventListener("change", update);
    update();
    return update;
  }
  function editor(id, latitudeInput, longitudeInput, initial = {}) {
    const onPick = (lat, lng) => {
      latitudeInput.value = lat.toFixed(7);
      longitudeInput.value = lng.toFixed(7);
    };
    const update = () =>
      render(
        id,
        [
          {
            id: "editor",
            area_name: initial.area_name || "Tâm khu vực",
            latitude: latitudeInput.value,
            longitude: longitudeInput.value,
            is_active: 1,
          },
        ],
        { editable: true, onPick },
      );
    latitudeInput.min = "-90";
    latitudeInput.max = "90";
    longitudeInput.min = "-180";
    longitudeInput.max = "180";
    latitudeInput.step = longitudeInput.step = "0.0000001";
    latitudeInput.addEventListener("change", update);
    longitudeInput.addEventListener("change", update);
    update();
  }
  return { render, card, bindSelect, editor, isCoordinate };
})();
