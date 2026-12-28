(function () {
  "use strict";
  var S = window.CSE, A = S.data, el = S.el;

  S.views.overview = function (root) {
    var classes = S.scoped();
    var summary = S.summary();
    var findings = A.findings.filter(S.inScope);
    var pc = summary.priority_totals;
    var totals = summary.totals;
    var all = S.state.scope === "ALL";
    root.appendChild(el("h1", null, [all ? "All classes" : S.scopeLabel(S.state.scope)]));
    root.appendChild(el("p", { class: "lead" }, [
      all ? "Rekap hasil dari " : "Folder yang diperiksa ",
      el("a", { href: "#/docs" }, [all ? Object.keys(A.meta.scopes).length + " scope" : S.state.scope]),
      ". Setiap folder dianalisis terpisah. Duplikasi antarfolder tidak dihitung."]));

    var kp = el("div", { class: "kpis" }, [
      S.kpi("classes", classes.length, totals.files + " files", "#/classes"),
      S.kpi("source lines", totals.sloc.toLocaleString(), "SLOC (code lines)"),
      S.kpi("methods", totals.methods.toLocaleString()),
      S.kpi("findings", findings.length, "class x smell"),
      S.kpi("P1 urgent", pc[1], "fix first", "#/classes?prio=1", "p1"),
      S.kpi("P2 high", pc[2], null, "#/classes?prio=2", "p2"),
      S.kpi("P3 medium", pc[3], null, null, "p3")
    ]);
    root.appendChild(kp);

    /* priority distribution + smell bars */
    var left = S.card("Findings by priority", []);
    var total = findings.length || 1;
    left.appendChild(S.stack(pc, total, 22));
    var legend = el("div", { class: "legend" });
    for (var p = 1; p <= 5; p++) {
      legend.appendChild(el("span", { class: "lg" }, [S.badge(p), " " + S.PRIO[p] + ": " + pc[p]]));
    }
    left.appendChild(legend);
    left.appendChild(el("p", { class: "muted small" }, [
      "Priority = severity of the measurement, raised one level when the class is central (fan-in >= 8) and capped when the detector is only a static proxy. ",
      el("a", { href: "#/about" }, ["See rubric"]), "."]));

    var smellRows = A.smells.map(function (s) {
      var c = { 1: 0, 2: 0, 3: 0, 4: 0, 5: 0 }, n = 0, cl = {};
      findings.forEach(function (f) { if (f.smell === s.id) { c[f.priority]++; n++; cl[f["class"]] = 1; } });
      return { s: s, c: c, n: n, classes: Object.keys(cl).length };
    }).filter(function (r) { return r.n > 0; }).sort(function (a, b) {
      var wa = a.c[1] * 100 + a.c[2] * 10 + a.c[3]; var wb = b.c[1] * 100 + b.c[2] * 10 + b.c[3];
      return wb - wa || b.n - a.n;
    });
    var mx = Math.max.apply(null, smellRows.map(function (r) { return r.n; }).concat([1]));
    var right = S.card("Findings by smell type", []);
    smellRows.forEach(function (r) {
      var st = S.stack(r.c, r.n, 12);
      st.style.width = (100 * r.n / mx) + "%";
      right.appendChild(el("div", { class: "barrow" }, [
        el("a", { href: "#/smell/" + r.s.id, class: "barlabel" }, [r.s.name]),
        el("div", { class: "bartrack" }, [st]),
        el("span", { class: "barnum" }, [r.n + " in " + r.classes + " cls"])
      ]));
    });
    root.appendChild(el("div", { class: "cols2" }, [left, right]));

    /* top risk classes */
    var top = classes.slice().sort(function (a, b) { return b.risk - a.risk; }).slice(0, 12);
    var cols = [
      { key: "name", label: "Class", render: function (c) { return S.classLink(c.fqcn); }, sortable: false },
      { key: "worst", label: "Worst", render: function (c) { return S.badge(c.worst); }, sortable: false },
      { key: "risk", label: "Risk score", num: true, sortable: false, title: "sum of finding weights: P1=16, P2=8, P3=4, P4=2, P5=1" },
      { key: "sloc", label: "SLOC", num: true, sortable: false, cls: function (c) { return S.th("sloc", c.sloc); } },
      { key: "wmc", label: "WMC", num: true, sortable: false, cls: function (c) { return S.th("wmc", c.wmc); } },
      { key: "cbo", label: "CBO", num: true, sortable: false, cls: function (c) { return S.th("cbo", c.cbo); } },
      { key: "dup_pct", label: "Dup %", num: true, sortable: false, render: function (c) { return c.dup_pct.toFixed(1); }, cls: function (c) { return S.th("dup_pct", c.dup_pct); } },
      { key: "smells", label: "Top smells", sortable: false, render: function (c) {
        var fs = (S.findingsByClass[c.fqcn] || []).slice(0, 3);
        var w = el("span");
        fs.forEach(function (f) { w.appendChild(S.chip(S.bySmell[f.smell].name.split(" / ")[0].split(" (")[0], "p" + f.priority, "#/class/" + encodeURIComponent(c.fqcn))); });
        return w;
      } }
    ];
    root.appendChild(S.card("Classes with the highest risk scores", [S.table(cols, top, { limit: 12, placeholder: "" })]));

    /* heatmap */
    var smellIds = smellRows.map(function (r) { return r.s.id; });
    var hm = el("div", { class: "heatwrap" });
    var tbl = el("table", { class: "heat" });
    var head = el("tr", null, [el("th", null, ["class"])]);
    smellIds.forEach(function (id) {
      head.appendChild(el("th", { class: "rot", title: S.bySmell[id].name }, [el("div", null, [S.bySmell[id].name.split(" / ")[0].split(" (")[0]])]));
    });
    tbl.appendChild(head);
    classes.slice().sort(function (a, b) { return b.risk - a.risk; }).forEach(function (c) {
      var tr = el("tr", null, [el("th", { class: "rowh" }, [S.classLink(c.fqcn)])]);
      smellIds.forEach(function (id) {
        var fs = (S.findingsByClass[c.fqcn] || []).filter(function (f) { return f.smell === id; });
        if (!fs.length) tr.appendChild(el("td", { class: "hc none" }));
        else {
          var p = Math.min.apply(null, fs.map(function (f) { return f.priority; }));
          tr.appendChild(el("td", { class: "hc p" + p, title: c.name + " - " + S.bySmell[id].name + ": P" + p + " - " + fs[0].measure }, [
            el("a", { href: "#/class/" + encodeURIComponent(c.fqcn) + "?tab=smells&smell=" + id }, ["P" + p])]));
        }
      });
      tbl.appendChild(tr);
    });
    hm.appendChild(tbl);
    root.appendChild(S.card("Smell heat map (class x smell, colour = priority)", [hm,
      el("p", { class: "muted small" }, ["Classes are ordered by risk score. Click a cell to jump to the evidence."])]));
  };
})();
