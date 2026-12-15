(function () {
  "use strict";
  var S = window.CSE, A = S.data, el = S.el;
  S.views.docs = function (root) {
    root.appendChild(el("h1", null, ["Scopes"]));
    root.appendChild(el("p", { class: "lead" }, [
      "Pilih nama folder untuk melihat hasilnya. Pilih All classes untuk membandingkan semua folder. ",
      "Jumlah dalam kurung di dropdown Scope menunjukkan jumlah kelas PHP."]));
    var rows = Object.keys(A.meta.scopes).map(function (scope) {
      var summary = A.meta.scopes[scope];
      return Object.assign({scope: scope}, summary.totals, summary.priority_totals);
    }).filter(S.inScope);
    var cols = [
      { key: "scope", label: "Folder", render: function (row) {
        return el("a", { href: "#/overview", onclick: function (e) {
          e.preventDefault();
          S.selectScope(row.scope, "#/overview");
        } }, [row.scope]);
      } },
      { key: "files", label: "Files", num: true },
      { key: "classes", label: "Classes", num: true },
      { key: "findings", label: "Findings", num: true }
    ];
    [1, 2, 3, 4, 5].forEach(function (p) {
      cols.push({ key: String(p), label: "P" + p, num: true, render: function (row) {
        return row[p] ? S.badge(p, String(row[p])) : "0";
      } });
    });
    root.appendChild(S.table(cols, rows, {
      sortKey: "scope", sortDir: 1, placeholder: "Cari folder...", csv: "scopes.csv"
    }));
  };

  S.views.about = function (root) {
    var M = A.meta, summary = S.summary(), totals = summary.totals;
    root.appendChild(el("h1", null, ["About this analysis"]));
    root.appendChild(S.card("Scope", [el("ul", null, [
      el("li", null, ["Source: ", el("code", null, [M.repo]), ", branch ", el("code", null, [M.branch]), ", commit ", el("code", null, [M.commit.slice(0, 7)]), ", generated " + M.generated + "."]),
      el("li", null, [S.scopeLabel(S.state.scope) + " · " + totals.classes + " classes in " +
        totals.files + " PHP files, " + totals.sloc.toLocaleString() + " SLOC, " + totals.methods + " methods."]),
      el("li", null, ["Each folder is analysed independently. The report includes classes in app, database factories, seeders, migrations and tests. Anonymous migrations are identified by their filenames."])])]));
    var rub = el("table", { class: "grid" }, [el("tr", null, [el("th", null, ["Priority"]), el("th", null, ["Meaning"]), el("th", null, ["Findings"])])]);
    [1, 2, 3, 4, 5].forEach(function (p) {
      rub.appendChild(el("tr", null, [el("td", null, [S.badge(p), " " + M.priority_legend[p].label]), el("td", null, [M.priority_legend[p].meaning]), el("td", { class: "num" }, [String(summary.priority_totals[p])])]));
    });
    root.appendChild(S.card("Priority rubric (1 = urgent ... 5 = minor)", [rub, el("ol", null, [
      el("li", null, ["Each detector converts its measurement to a base priority with the tiers shown on the ", el("a", { href: "#/smells" }, ["smell pages"]), "."]),
      el("li", null, ["A class that is central (fan-in >= 8 within its folder) is raised one level (never from P3 or lower into P1)."]),
      el("li", null, ["Proxy detectors with low confidence cannot rank above P3; heuristic detectors cannot rank above P2. P1 is therefore reserved for directly measured, large-magnitude problems."]),
      el("li", null, ["Class risk score = sum of finding weights (P1 = 16, P2 = 8, P3 = 4, P4 = 2, P5 = 1); it only orders classes."])])]));
    root.appendChild(S.card("Limitations - read before acting on the numbers", [el("ul", null, [
      el("li", null, ["Static, single-snapshot analysis. Divergent Change and Shotgun Surgery really need change history; here they are proxies and labelled so. Incomplete Library Class, Mutable Data and Loops were not assessed."]),
      el("li", null, ["Beck & Fowler deliberately give no hard thresholds ('no set of metrics rivals informed human intuition'). Thresholds here are heuristics; review each finding before refactoring."]),
      el("li", null, ["Framework-convention code (Eloquent relationships, FormRequest rules(), ServiceProvider bindings) can inflate duplication or low-cohesion numbers; these are down-weighted by confidence caps but not removed."]),
      el("li", null, ["DIT includes Laravel ancestors taken from the known framework hierarchy (not read from the vendor folder). CBO/RFC are name-based approximations; dynamic calls, facades, and magic properties are partially invisible."]),
      el("li", null, ["Class usage and code duplication are measured within each folder. Selecting All classes sums those results without running cross-folder checks."]),
      el("li", null, ["The parser handles PHP 7/8 classes and enums; unusual syntax or promoted constructor properties may be approximated."])])]));
    root.appendChild(S.card("Thresholds used for cell colouring", [el("p", null, Object.keys(M.thresholds).map(function (k) {
      return S.chip(k.toUpperCase() + " " + M.thresholds[k][0] + " / " + M.thresholds[k][1], "m"); }))]));
  };
})();
