/* Biohostels · comportamiento compartido (fase 3) */
(function () {
  "use strict";

  var CURRENCIES = [
    { code: "COP", flag: "🇨🇴", nombre: "Peso colombiano", locale: "es-CO" },
    { code: "USD", flag: "🇺🇸", nombre: "Dólar EE. UU.", locale: "en-US" },
    { code: "EUR", flag: "🇪🇺", nombre: "Euro", locale: "es-ES" },
    { code: "MXN", flag: "🇲🇽", nombre: "Peso mexicano", locale: "es-MX" },
    { code: "BRL", flag: "🇧🇷", nombre: "Real brasileño", locale: "pt-BR" },
    { code: "ARS", flag: "🇦🇷", nombre: "Peso argentino", locale: "es-AR" },
    { code: "CLP", flag: "🇨🇱", nombre: "Peso chileno", locale: "es-CL" },
    { code: "PEN", flag: "🇵🇪", nombre: "Sol peruano", locale: "es-PE" },
    { code: "GBP", flag: "🇬🇧", nombre: "Libra esterlina", locale: "en-GB" },
    { code: "CAD", flag: "🇨🇦", nombre: "Dólar canadiense", locale: "en-CA" },
    { code: "JPY", flag: "🇯🇵", nombre: "Yen japonés", locale: "ja-JP" },
    { code: "CHF", flag: "🇨🇭", nombre: "Franco suizo", locale: "de-CH" }
  ];
  var FALLBACK = {
    COP: 1, USD: 4300, EUR: 4680, MXN: 218, BRL: 760, ARS: 4.6, CLP: 4.55,
    PEN: 1160, GBP: 5450, CAD: 3120, JPY: 28.5, CHF: 4860
  };
  var rates = Object.assign({}, FALLBACK);
  var code = "COP";
  var searchResults = null;

  function store(key, value) { try { localStorage.setItem(key, value); } catch (e) { /* noop */ } }
  function read(key) { try { return localStorage.getItem(key); } catch (e) { return null; } }

  function fmt(cop) {
    var c = CURRENCIES.filter(function (x) { return x.code === code; })[0] || CURRENCIES[0];
    var rate = rates[code] || FALLBACK[code] || 1;
    try {
      return new Intl.NumberFormat(c.locale, { style: "currency", currency: c.code, maximumFractionDigits: 0 }).format(Number(cop || 0) / rate);
    } catch (e) { return c.code + " " + Math.round(Number(cop || 0) / rate); }
  }

  function renderPrices() {
    var nodes = document.querySelectorAll("[data-cop]");
    for (var i = 0; i < nodes.length; i++) nodes[i].textContent = fmt(nodes[i].getAttribute("data-cop"));
  }

  function setCurrency(next) {
    if (!CURRENCIES.some(function (c) { return c.code === next; })) return;
    code = next;
    store("bio-currency", next);
    document.documentElement.dataset.currency = next;
    var codeEl = document.getElementById("currencyCode");
    if (codeEl) codeEl.textContent = next;
    renderPrices();
    var sel = document.getElementById("currencySelect");
    if (sel) sel.value = next;
  }

  function loadRates() {
    fetch("api/rates", { cache: "no-store" })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (d && d.rates) {
          rates = Object.assign({ COP: 1 }, d.rates);
          store("bio-rates", JSON.stringify({ rates: rates, date: d.date || "" }));
          renderPrices();
          var stamp = document.getElementById("ratesDate");
          if (stamp) stamp.textContent = d.live ? (d.date || "tasas en vivo") : "tasas de referencia";
        }
      })
      .catch(function () { /* usa respaldo */ });
  }

  function applyTheme(theme) {
    document.documentElement.dataset.theme = theme;
    store("bio-theme", theme);
    var btn = document.getElementById("themeBtn");
    if (btn) btn.textContent = theme === "dark" ? "☀" : "☾";
  }

  function normalize(s) {
    return (s || "").toLowerCase().normalize("NFD").replace(/[\u0300-\u036f]/g, "");
  }

  function applyFilters() {
    var text = normalize(document.getElementById("filterText") ? document.getElementById("filterText").value : "");
    var city = document.getElementById("filterCity") ? document.getElementById("filterCity").value : "";
    var onlyAvail = document.getElementById("onlyAvailable") && document.getElementById("onlyAvailable").classList.contains("on");
    var onlyFav = document.getElementById("onlyFav") && document.getElementById("onlyFav").classList.contains("on");
    var cards = document.querySelectorAll("[data-listing]");
    for (var i = 0; i < cards.length; i++) {
      var card = cards[i];
      var hay = normalize(card.getAttribute("data-search") || "");
      var show = (!text || hay.indexOf(text) >= 0) && (!city || card.getAttribute("data-city") === city);
      if (onlyAvail && card.getAttribute("data-available") !== "true") show = false;
      if (onlyFav && !card.querySelector("[data-fav].on")) show = false;
      var tipoBtn = document.querySelector("[data-tipo-filter].on");
      var tipo = tipoBtn ? tipoBtn.getAttribute("data-tipo-filter") : "";
      if (tipo && card.getAttribute("data-tipo") !== tipo) show = false;
      card.classList.toggle("hidden", !show);
    }
    var empty = document.getElementById("emptyState");
    var visibleCards = Array.prototype.filter.call(document.querySelectorAll("[data-listing]"), function (c) { return !c.classList.contains("hidden"); });
    if (empty) empty.style.display = visibleCards.length ? "none" : "block";
    var countEl = document.getElementById("resultsCount");
    if (countEl) countEl.textContent = visibleCards.length;
    var noteEl = document.getElementById("resultsNote");
    if (noteEl) noteEl.textContent = searchResults ? "disponible(s) para tus fechas" : (visibleCards.length === 1 ? "alojamiento activo" : "alojamientos activos");
  }

  function bindFilters() {
    var t = document.getElementById("filterText");
    if (t) t.addEventListener("input", applyFilters);
    var c = document.getElementById("filterCity");
    if (c) {
      var cities = {};
      var cards = document.querySelectorAll("[data-listing]");
      for (var i = 0; i < cards.length; i++) cities[cards[i].getAttribute("data-city")] = true;
      Object.keys(cities).sort().forEach(function (city) {
        var opt = document.createElement("option");
        opt.value = city; opt.textContent = city;
        c.appendChild(opt);
      });
      c.addEventListener("change", applyFilters);
    }
    ["onlyAvailable", "onlyFav"].forEach(function (id) {
      var b = document.getElementById(id);
      if (b) b.addEventListener("click", function () { b.classList.toggle("on"); applyFilters(); });
    });
  }

  function bindSearch() {
    var form = document.getElementById("searchForm");
    if (!form) return;
    form.addEventListener("submit", function (e) {
      e.preventDefault();
      var d = new FormData(form);
      var q = "checkIn=" + encodeURIComponent(d.get("checkIn") || "") +
        "&checkOut=" + encodeURIComponent(d.get("checkOut") || "") +
        "&guests=" + encodeURIComponent(d.get("guests") || "1");
      var status = document.getElementById("searchStatus");
      if (status) status.textContent = "Buscando disponibilidad…";
      fetch("api/availability/search?" + q)
        .then(function (r) { return r.json(); })
        .then(function (data) {
          searchResults = {};
          (data.results || []).forEach(function (r) { searchResults[r.listingId] = r; });
          var cards = document.querySelectorAll("[data-listing]");
          for (var i = 0; i < cards.length; i++) {
            var card = cards[i];
            var res = searchResults[card.getAttribute("data-listing")];
            var badge = card.querySelector(".avail");
            if (!badge || !res) continue;
            card.setAttribute("data-available", res.available ? "true" : "false");
            badge.classList.toggle("ok", !!res.available);
            badge.classList.toggle("no", !res.available);
            badge.textContent = res.available ? "Disponible" : ((res.issues && res.issues[0] && res.issues[0].message) || "No disponible");
          }
          if (status) status.textContent = "Búsqueda actualizada · " + (data.results || []).filter(function (r) { return r.available; }).length + " alojamientos libres";
          applyFilters();
        })
        .catch(function () { if (status) status.textContent = "No se pudo consultar la disponibilidad."; });
    });
  }

  function bindFavorites() {
    var buttons = document.querySelectorAll("[data-fav]");
    for (var i = 0; i < buttons.length; i++) {
      buttons[i].addEventListener("click", function (e) {
        e.preventDefault();
        e.stopPropagation();
        if (!window.BIO_USER) { location.href = "panel"; return; }
        var btn = e.currentTarget;
        fetch("api/favorites", {
          method: "POST", headers: { "Content-Type": "application/json" },
          body: JSON.stringify({ id: btn.getAttribute("data-fav") })
        })
          .then(function (r) { return r.json(); })
          .then(function (d) {
            if (d.user) {
              var list = d.user.favorites || [];
              document.querySelectorAll("[data-fav]").forEach(function (b) {
                b.classList.toggle("on", list.indexOf(b.getAttribute("data-fav")) >= 0);
              });
              applyFilters();
            }
          })
          .catch(function () { /* noop */ });
      });
    }
  }

  function bindGallery() {
    var imgs = document.querySelectorAll(".gallery img, .ms-gallery img");
    if (!imgs.length) return;
    var overlay = document.createElement("div");
    overlay.style.cssText = "position:fixed;inset:0;background:#000c;display:none;align-items:center;justify-content:center;z-index:99;cursor:zoom-out";
    var big = document.createElement("img");
    big.style.cssText = "max-width:92vw;max-height:88vh;border-radius:16px";
    overlay.appendChild(big);
    document.body.appendChild(overlay);
    for (var i = 0; i < imgs.length; i++) {
      imgs[i].style.cursor = "zoom-in";
      imgs[i].addEventListener("click", function (e) {
        big.src = e.currentTarget.src;
        overlay.style.display = "flex";
      });
    }
    overlay.addEventListener("click", function () { overlay.style.display = "none"; });
  }

  var bioMessages = [{ role: "assistant", text: "¡Hola! Soy Bio. Te ayudo a encontrar tu hospedaje ideal: dime ciudad, presupuesto y fechas y verifico disponibilidad real." }];
  var bioLoading = false;

  function escHtml(s) {
    return String(s || "").replace(/[&<>"']/g, function (c) { return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" }[c]; });
  }

  function renderBio() {
    var box = document.getElementById("bioMessages");
    if (!box) return;
    box.innerHTML = bioMessages.map(function (m) {
      return '<div class="bio-msg ' + m.role + '">' + escHtml(m.text) + "</div>";
    }).join("") + (bioLoading ? '<div class="bio-msg assistant">Bio está escribiendo…</div>' : "");
    box.scrollTop = box.scrollHeight;
  }

  function renderSugs(list) {
    var box = document.getElementById("bioSugs");
    if (!box) return;
    box.innerHTML = (list || []).map(function (s) {
      var noteClass = s.available === false ? "note no" : "note";
      return '<div class="bio-sug"><img src="' + escHtml(s.imagen) + '" alt="">' +
        '<div style="flex:1;min-width:0"><strong>' + escHtml(s.titulo) + '</strong><br>' +
        "<small>" + escHtml(s.ciudad) + " · ⭐ " + s.rating + " · " + fmt(s.precioNoche) + "</small><br>" +
        '<small class="' + noteClass + '">' + escHtml(s.note) + "</small><br>" +
        '<a class="btn btn--dark btn--sm" href="p/' + encodeURIComponent(s.slug || s.listingId) + '">Ver y reservar</a></div></div>';
    }).join("");
  }

  function bioSend(text) {
    var t = (text || "").trim();
    if (!t || bioLoading) return;
    bioMessages.push({ role: "user", text: t });
    bioLoading = true;
    renderBio();
    fetch("api/ai/agent", {
      method: "POST", headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ messages: bioMessages.slice(-10) })
    })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        bioMessages.push({ role: "assistant", text: d.reply || "…" });
        renderSugs(d.suggestions || []);
      })
      .catch(function () {
        bioMessages.push({ role: "assistant", text: "Tuve un problema de conexión. Inténtalo de nuevo." });
        renderSugs([]);
      })
      .then(function () { bioLoading = false; renderBio(); });
  }

  function bindBio() {
    var fab = document.getElementById("bioFab");
    var panel = document.getElementById("bioPanel");
    if (!fab || !panel) return;
    fab.addEventListener("click", function () {
      panel.hidden = false;
      panel.style.display = "flex";
      fab.style.display = "none";
      renderBio();
      var input = document.getElementById("bioInput");
      if (input) input.focus();
    });
    var close = document.getElementById("bioClose");
    if (close) close.addEventListener("click", function () {
      panel.hidden = true;
      panel.style.display = "none";
      fab.style.display = "";
    });
    var form = document.getElementById("bioForm");
    if (form) form.addEventListener("submit", function (e) {
      e.preventDefault();
      var input = document.getElementById("bioInput");
      bioSend(input ? input.value : "");
      if (input) input.value = "";
    });
    var quick = document.querySelectorAll(".bio-quick button");
    for (var i = 0; i < quick.length; i++) {
      quick[i].addEventListener("click", function (e) { bioSend(e.currentTarget.getAttribute("data-q")); });
    }
    renderBio();
  }

  function bindTipoTabs() {
    var tabs = document.querySelectorAll("[data-tipo-filter]");
    for (var i = 0; i < tabs.length; i++) {
      tabs[i].addEventListener("click", function (e) {
        for (var j = 0; j < tabs.length; j++) tabs[j].classList.remove("on");
        e.currentTarget.classList.add("on");
        applyFilters();
      });
    }
    var clear = document.getElementById("clearFilters");
    if (clear) clear.addEventListener("click", function () {
      var t = document.getElementById("filterText"); if (t) t.value = "";
      var c = document.getElementById("filterCity"); if (c) c.value = "";
      for (var k = 0; k < tabs.length; k++) tabs[k].classList.toggle("on", tabs[k].getAttribute("data-tipo-filter") === "");
      ["onlyAvailable", "onlyFav"].forEach(function (id) { var b = document.getElementById(id); if (b) b.classList.remove("on"); });
      applyFilters();
    });
  }

  function bindFollow() {
    var buttons = document.querySelectorAll("[data-follow]");
    for (var i = 0; i < buttons.length; i++) {
      buttons[i].addEventListener("click", function (e) {
        e.preventDefault();
        e.stopPropagation();
        if (!window.BIO_USER) { location.href = "panel"; return; }
        var name = e.currentTarget.getAttribute("data-follow");
        fetch("api/follows", {
          method: "POST", headers: { "Content-Type": "application/json" },
          body: JSON.stringify({ id: name })
        })
          .then(function (r) { return r.json(); })
          .then(function (d) {
            if (!d.user) return;
            var list = d.user.follows || [];
            document.querySelectorAll("[data-follow]").forEach(function (b) {
              var on = list.indexOf(b.getAttribute("data-follow")) >= 0;
              b.classList.toggle("on", on);
              b.textContent = on ? "✓ Siguiendo" : "+ Seguir";
              b.setAttribute("aria-pressed", on ? "true" : "false");
            });
          })
          .catch(function () { /* noop */ });
      });
    }
  }

  function bindUserMenu() {
    var btn = document.getElementById("userMenuBtn");
    var menu = document.getElementById("userMenu");
    if (!btn || !menu) return;
    btn.addEventListener("click", function (e) {
      e.stopPropagation();
      var open = menu.hidden;
      menu.hidden = !open;
      btn.setAttribute("aria-expanded", open ? "true" : "false");
    });
    document.addEventListener("click", function (e) {
      if (!menu.hidden && !menu.contains(e.target)) { menu.hidden = true; btn.setAttribute("aria-expanded", "false"); }
    });
    var logout = document.getElementById("logoutBtn");
    if (logout) logout.addEventListener("click", function () {
      fetch("api/auth/logout", { method: "POST" }).then(function () { location.reload(); }).catch(function () { location.reload(); });
    });
  }

  function bindFaq() {
    var qs = document.querySelectorAll(".ld-faq-q");
    for (var i = 0; i < qs.length; i++) {
      qs[i].addEventListener("click", function (e) {
        var item = e.currentTarget.parentElement;
        var wasOpen = item.classList.contains("open");
        document.querySelectorAll(".ld-faq-item.open").forEach(function (it) {
          it.classList.remove("open");
          var q = it.querySelector(".ld-faq-q"); if (q) q.setAttribute("aria-expanded", "false");
        });
        if (!wasOpen) { item.classList.add("open"); e.currentTarget.setAttribute("aria-expanded", "true"); }
      });
    }
  }

  function bindLeads() {
    var modal = document.getElementById("leadModal");
    if (!modal) return;
    function open(titulo, tipo, detalle) {
      document.getElementById("leadTitulo").textContent = titulo || "Escríbenos";
      document.getElementById("leadTipo").textContent = (tipo || "contacto").toUpperCase();
      document.getElementById("leadDetalle").value = detalle || "";
      var msg = document.getElementById("leadMsg");
      if (msg) msg.hidden = true;
      modal.hidden = false;
    }
    function close() { modal.hidden = true; }
    var buttons = document.querySelectorAll("[data-lead]");
    for (var i = 0; i < buttons.length; i++) {
      buttons[i].addEventListener("click", function (e) {
        open(e.currentTarget.getAttribute("data-titulo"), e.currentTarget.getAttribute("data-tipo"), e.currentTarget.getAttribute("data-detalle"));
      });
    }
    var closeBtn = document.getElementById("leadClose");
    if (closeBtn) closeBtn.addEventListener("click", close);
    modal.addEventListener("mousedown", function (e) { if (e.target === modal) close(); });
    var form = document.getElementById("leadForm");
    if (form) form.addEventListener("submit", function (e) {
      e.preventDefault();
      var d = Object.fromEntries(new FormData(form));
      var payload = { name: d.name || "", email: d.email || "", message: (d.detalle ? "(" + d.detalle + ") " : "") + (d.message || "") };
      var btn = document.getElementById("leadSubmit");
      if (btn) { btn.disabled = true; btn.textContent = "⏳ Enviando…"; }
      fetch("api/leads", { method: "POST", headers: { "Content-Type": "application/json" }, body: JSON.stringify(payload) })
        .then(function (r) { return r.json(); })
        .then(function (resp) {
          var msg = document.getElementById("leadMsg");
          if (msg) { msg.hidden = false; msg.textContent = resp.error || "Solicitud enviada. Te contactamos en 24h."; }
          if (!resp.error) form.reset();
        })
        .catch(function () {
          var msg = document.getElementById("leadMsg");
          if (msg) { msg.hidden = false; msg.textContent = "Error de conexión."; }
        })
        .then(function () { if (btn) { btn.disabled = false; btn.textContent = "Enviar solicitud"; } });
    });
  }

  function bindPlanSim() {
    var tabs = document.querySelectorAll("[data-plan]");
    var note = document.getElementById("planSimNote");
    if (!tabs.length || !note) return;
    function render(btn) {
      var rate = parseFloat(btn.getAttribute("data-rate") || "0");
      note.innerHTML = "Ejemplo " + fmt(200000) + " → comisión <strong>" + fmt(Math.round(200000 * rate)) + "</strong>";
    }
    for (var i = 0; i < tabs.length; i++) {
      tabs[i].addEventListener("click", function (e) {
        for (var j = 0; j < tabs.length; j++) tabs[j].classList.remove("on");
        e.currentTarget.classList.add("on");
        render(e.currentTarget);
      });
    }
    var active = document.querySelector("[data-plan].on") || tabs[0];
    if (active) render(active);
  }

  function bindEdgeTab() {
    var tab = document.getElementById("edgeTab");
    if (!tab) return;
    var timer = null;
    function open() { clearTimeout(timer); tab.classList.add("open"); }
    function scheduleClose() {
      clearTimeout(timer);
      timer = setTimeout(function () { if (!tab.matches(":hover")) tab.classList.remove("open"); }, 220);
    }
    document.addEventListener("mousemove", function (e) {
      if (e.clientX >= window.innerWidth - 24) open();
      else scheduleClose();
    });
    tab.addEventListener("mouseleave", scheduleClose);
    tab.addEventListener("focus", open);
    tab.addEventListener("blur", scheduleClose);
  }

  function bindBack() {
    var btn = document.getElementById("backBtn");
    if (!btn) return;
    btn.addEventListener("click", function () {
      if (window.history.length > 1) window.history.back();
      else location.href = "./";
    });
  }

  function bindReviews() {
    var box = document.getElementById("reviews");
    if (!box) return;
    var id = box.getAttribute("data-listing");
    fetch("api/reviews?listingId=" + encodeURIComponent(id))
      .then(function (r) { return r.json(); })
      .then(function (d) {
        var rows = d.reviews || [];
        box.innerHTML = rows.length
          ? rows.map(function (r) { return "<p><strong>" + (r.name || "Huésped") + "</strong> · " + r.rating + "★ · " + (r.text || "") + "</p>"; }).join("")
          : "<p>Sé el primero en opinar.</p>";
      })
      .catch(function () { /* noop */ });
  }

  document.addEventListener("DOMContentLoaded", function () {
    var savedCurrency = read("bio-currency");
    if (savedCurrency) code = savedCurrency;
    var savedRates = read("bio-rates");
    if (savedRates) { try { var c = JSON.parse(savedRates); if (c.rates) rates = Object.assign({ COP: 1 }, c.rates); } catch (e) { /* noop */ } }
    document.documentElement.dataset.currency = code;

    var sel = document.getElementById("currencySelect");
    if (sel) {
      CURRENCIES.forEach(function (c) {
        var opt = document.createElement("option");
        opt.value = c.code; opt.textContent = c.flag + " " + c.code;
        sel.appendChild(opt);
      });
      sel.value = code;
      sel.addEventListener("change", function () { setCurrency(sel.value); });
    }
    var themeBtn = document.getElementById("themeBtn");
    if (themeBtn) themeBtn.addEventListener("click", function () {
      applyTheme(document.documentElement.dataset.theme === "dark" ? "light" : "dark");
    });
    applyTheme(read("bio-theme") === "dark" ? "dark" : "light");
    renderPrices();
    loadRates();
    bindFilters();
    bindSearch();
    bindFavorites();
    bindGallery();
    bindReviews();
    bindBio();
    bindTipoTabs();
    bindFollow();
    bindUserMenu();
    bindFaq();
    bindLeads();
    bindPlanSim();
    bindEdgeTab();
    bindBack();
  });

  window.BIO = { fmt: fmt, setCurrency: setCurrency, applyFilters: applyFilters };
})();
