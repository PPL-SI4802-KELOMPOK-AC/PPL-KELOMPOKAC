/* Core helpers, state and router for the Code Smell Explorer (no external dependencies). */
(function () {
  "use strict";
  var A = window.ANALYSIS;
  var GH = "https://github.com/" + A.meta.repo + "/blob/" + A.meta.branch + "/";

  var S = window.CSE = {
    data: A,
    state: { scope: "ALL" },
    views: {},
    byFq: {}, byFinding: {}, bySmell: {}, findingsByClass: {}
  };
  A.classes.forEach(function (c) { S.byFq[c.fqcn] = c; });
  A.findings.forEach(function (f) {
    S.byFinding[f.id] = f;
    (S.findingsByClass[f["class"]] = S.findingsByClass[f["class"]] || []).push(f);
  });
  A.smells.forEach(function (s) { S.bySmell[s.id] = s; });
  Object.keys(S.findingsByClass).forEach(function (k) {
    S.findingsByClass[k].sort(function (a, b) { return a.priority - b.priority || a.smell.localeCompare(b.smell); });
  });

  /* ---------- DOM helpers ---------- */
  S.el = function (tag, attrs, kids) {
    var n = document.createElement(tag);
    if (attrs) Object.keys(attrs).forEach(function (k) {
      var v = attrs[k];
      if (v === null || v === undefined || v === false) return;
      if (k === "class") n.className = v;
      else if (k === "html") n.innerHTML = v;
      else if (k === "text") n.textContent = v;
      else if (k.indexOf("on") === 0 && typeof v === "function") n.addEventListener(k.slice(2), v);
      else n.setAttribute(k, v === true ? "" : v);
    });
    (kids || []).forEach(function (c) {
      if (c === null || c === undefined || c === false) return;
      n.appendChild(typeof c === "string" || typeof c === "number" ? document.createTextNode(String(c)) : c);
    });
    return n;
  };
  S.clear = function (n) { while (n.firstChild) n.removeChild(n.firstChild); return n; };
  S.esc = function (s) { return String(s).replace(/[&<>"]/g, function (c) { return { "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;" }[c]; }); };
  S.num = function (v, d) { return (v === null || v === undefined) ? "-" : (d ? Number(v).toFixed(d) : String(v)); };

  S.PRIO = { 1: "Urgent", 2: "High", 3: "Medium", 4: "Low", 5: "Minor", 6: "Clean" };
  S.badge = function (p, text) {
    return S.el("span", { class: "badge p" + p, title: "Priority " + p + " - " + S.PRIO[p] },
      [text || (p > 5 ? "OK" : "P" + p)]);
  };
  S.classLink = function (fq, label) {
    var c = S.byFq[fq];
    return S.el("a", { href: "#/class/" + encodeURIComponent(fq), title: fq }, [label || (c ? c.name : fq.split("\\").pop())]);
  };
  S.smellLink = function (id) {
    var s = S.bySmell[id];
    return S.el("a", { href: "#/smell/" + id }, [s ? s.name : id]);
  };
  S.ghLink = function (file, line, text) {
    return S.el("a", { href: GH + file + (line ? "#L" + line : ""), target: "_blank", rel: "noopener" }, [text || file]);
  };
  var scopes = A.meta.scopes;
  var scopeNames = Object.keys(scopes);
  S.inScope = function (row) {
    return S.state.scope === "ALL" || row.scope === S.state.scope;
  };
  S.scoped = function () { return A.classes.filter(S.inScope); };
  S.summary = function () {
    return S.state.scope === "ALL" ? A.meta : scopes[S.state.scope];
  };
  S.scopeLabel = function (name) {
    return name === "ALL" ? "All classes" : scopes[name].label;
  };

  /* threshold colouring: returns css class for a metric value */
  S.th = function (metric, v) {
    var t = A.meta.thresholds[metric];
    if (!t || v === null || v === undefined || v === "-") return "";
    if (v >= t[1]) return "hot";
    if (v >= t[0]) return "warm";
    return "";
  };

  /* stacked priority bar */
  S.stack = function (counts, total, height) {
    var wrap = S.el("div", { class: "stack", style: "height:" + (height || 14) + "px" });
    for (var p = 1; p <= 5; p++) {
      var n = counts[p] || counts[String(p)] || 0;
      if (!n) continue;
      wrap.appendChild(S.el("span", { class: "seg p" + p, style: "width:" + (100 * n / total) + "%", title: "P" + p + ": " + n }));
    }
    return wrap;
  };

  /* sortable / filterable table */
  S.table = function (columns, rows, opts) {
    opts = opts || {};
    var state = { key: opts.sortKey || null, dir: opts.sortDir || -1, q: "" };
    var wrap = S.el("div", { class: "tablewrap" });
    var tools = S.el("div", { class: "tabletools" });
    var input = S.el("input", { type: "search", placeholder: opts.placeholder || "Filter...", class: "filter" });
    var info = S.el("span", { class: "muted" });
    tools.appendChild(input);
    (opts.extraTools || []).forEach(function (t) { tools.appendChild(t); });
    tools.appendChild(info);
    if (opts.csv) {
      tools.appendChild(S.el("button", { class: "btn", onclick: function () { S.downloadCsv(opts.csv, columns, current()); } }, ["Download CSV"]));
    }
    var table = S.el("table", { class: "grid" });
    var thead = S.el("thead"), tbody = S.el("tbody");
    var tr = S.el("tr");
    columns.forEach(function (c) {
      var th = S.el("th", { class: (c.num ? "num " : "") + (c.sortable === false ? "" : "sortable"), title: c.title || "" }, [c.label]);
      if (c.sortable !== false) th.addEventListener("click", function () {
        if (state.key === c.key) state.dir = -state.dir; else { state.key = c.key; state.dir = c.num ? -1 : 1; }
        draw();
      });
      c._th = th;
      tr.appendChild(th);
    });
    thead.appendChild(tr);
    table.appendChild(thead); table.appendChild(tbody);
    wrap.appendChild(tools); wrap.appendChild(table);
    function current() {
      var out = rows.slice();
      if (state.q) {
        var q = state.q.toLowerCase();
        out = out.filter(function (r) {
          return columns.some(function (c) {
            var v = c.text ? c.text(r) : r[c.key];
            return v !== undefined && v !== null && String(v).toLowerCase().indexOf(q) >= 0;
          });
        });
      }
      if (opts.filter) out = out.filter(opts.filter);
      if (state.key) {
        var col = columns.filter(function (c) { return c.key === state.key; })[0];
        var get = col && col.sortVal ? col.sortVal : function (r) { return r[state.key]; };
        out.sort(function (a, b) {
          var x = get(a), y = get(b);
          if (x === y) return 0;
          if (typeof x === "string" || typeof y === "string") return String(x).localeCompare(String(y)) * state.dir;
          return ((x > y) ? 1 : -1) * state.dir;
        });
      }
      return out;
    }
    function draw() {
      columns.forEach(function (c) {
        c._th.classList.remove("asc", "desc");
        if (c.key === state.key) c._th.classList.add(state.dir > 0 ? "asc" : "desc");
      });
      var data = current();
      S.clear(tbody);
      data.slice(0, opts.limit || 2000).forEach(function (r) {
        var row = S.el("tr", opts.rowClass ? { class: opts.rowClass(r) } : null);
        columns.forEach(function (c) {
          var content = c.render ? c.render(r) : S.num(r[c.key]);
          var td = S.el("td", { class: (c.num ? "num " : "") + (c.cls ? c.cls(r) : "") });
          if (content instanceof Node) td.appendChild(content); else td.textContent = content;
          row.appendChild(td);
        });
        tbody.appendChild(row);
      });
      info.textContent = data.length + " of " + rows.length + " rows";
    }
    input.addEventListener("input", function () { state.q = input.value; draw(); });
    wrap.redraw = draw;
    draw();
    return wrap;
  };

  S.downloadCsv = function (name, columns, rows) {
    var cols = columns.filter(function (c) { return c.csv !== false; });
    var lines = [cols.map(function (c) { return '"' + c.label + '"'; }).join(",")];
    rows.forEach(function (r) {
      lines.push(cols.map(function (c) {
        var v = c.text ? c.text(r) : (c.csvVal ? c.csvVal(r) : r[c.key]);
        if (v === undefined || v === null) v = "";
        return '"' + String(v).replace(/"/g, '""') + '"';
      }).join(","));
    });
    var blob = new Blob([lines.join("\n")], { type: "text/csv" });
    var a = document.createElement("a");
    a.href = URL.createObjectURL(blob); a.download = name; document.body.appendChild(a); a.click();
    setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 500);
  };

  S.card = function (title, body, cls) {
    return S.el("section", { class: "card " + (cls || "") }, [title ? S.el("h3", null, [title]) : null].concat(body));
  };
  S.kpi = function (label, value, sub, href, cls) {
    return S.el(href ? "a" : "div", { class: "kpi " + (cls || ""), href: href }, [
      S.el("div", { class: "kpi-value" }, [String(value)]),
      S.el("div", { class: "kpi-label" }, [label]),
      sub ? S.el("div", { class: "kpi-sub" }, [sub]) : null]);
  };
  S.chip = function (text, cls, href) {
    return S.el(href ? "a" : "span", { class: "chip " + (cls || ""), href: href }, [text]);
  };

  /* router */
  var main = document.getElementById("main");
  var navLinks = document.querySelectorAll("#nav a");
  S.route = function () {
    var h = location.hash.replace(/^#\/?/, "");
    var parts = h.split("?")[0].split("/");
    var name = parts.shift() || "overview";
    var arg = parts.join("/");
    var query = {};
    new URLSearchParams(h.split("?")[1] || "").forEach(function (value, key) {
      query[key] = value;
    });
    try { arg = decodeURIComponent(arg); } catch (e) { /* keep raw */ }
    if (name === "class" && S.byFq[arg] && !S.inScope(S.byFq[arg])) {
      location.replace("#/classes");
      return;
    }
    navLinks.forEach(function (a) {
      var t = a.getAttribute("data-view");
      var cur = name === "class" ? "classes" : (name === "smell" ? "smells" : name);
      a.classList.toggle("active", t === cur);
    });
    S.clear(main);
    var v = S.views[name] || S.views.overview;
    window.scrollTo(0, 0);
    try { v(main, arg, query); }
    catch (e) { main.appendChild(S.el("pre", { class: "error" }, ["Render error: " + e.message + "\n" + e.stack])); }
  };
  window.addEventListener("hashchange", S.route);

  var sel = document.getElementById("scope");
  function addOption(parent, key, count) {
    var label = S.scopeLabel(key) + " (" + count + ")";
    parent.appendChild(S.el("option", { value: key, title: key }, [label]));
  }
  addOption(sel, "ALL", A.meta.totals.classes);
  var groups = new Map();
  scopeNames.forEach(function (name) {
    var scope = scopes[name];
    if (!groups.has(scope.group)) {
      var group = S.el("optgroup", { label: scope.group });
      groups.set(scope.group, group);
      sel.appendChild(group);
    }
    addOption(groups.get(scope.group), name, scope.totals.classes);
  });
  S.selectScope = function (scope, target) {
    sel.value = S.state.scope = scope;
    sel.title = scope === "ALL" ? "All classes" : scope;
    if (target && location.hash !== target) location.hash = target;
    else S.route();
  };
  sel.addEventListener("change", function () {
    S.selectScope(sel.value, location.hash.startsWith("#/class/") ? "#/classes" : null);
  });
  if (scopeNames.length === 1) sel.value = S.state.scope = scopeNames[0];
  document.title = "Code Smell Explorer - " + A.meta.repo.split("/").pop();
  document.getElementById("meta").textContent =
    A.meta.repo + " @ " + A.meta.branch + " (" + A.meta.commit.slice(0, 7) + ") - generated " + A.meta.generated;
})();
