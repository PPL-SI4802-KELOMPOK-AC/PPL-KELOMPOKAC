(function () {
  "use strict";
  var S = window.CSE, A = S.data, el = S.el;

  S.views.smells = function (root) {
    root.appendChild(el("h1", null, ["Smell catalogue"]));
    root.appendChild(el("p", { class: "lead" }, [
      "Smells from Chapter 3 of Fowler & Beck, ",
      el("i", null, ["Refactoring"]),
      " (1999) plus the additions of the 2018 second edition. 'direct' detectors measure the smell itself; 'proxy' detectors approximate it from structure because a single snapshot has no change history."]));
    var fs = A.findings.filter(S.inScope);
    var rows = A.smells.map(function (s) {
      var c = { 1: 0, 2: 0, 3: 0, 4: 0, 5: 0 }, n = 0, cl = {};
      fs.forEach(function (f) { if (f.smell === s.id) { c[f.priority]++; n++; cl[f["class"]] = 1; } });
      return { id: s.id, name: s.name, category: s.category, edition: s.edition, detector: s.detector,
               n: n, classes: Object.keys(cl).length, c: c, s: s, worst: n ? Math.min.apply(null, [1, 2, 3, 4, 5].filter(function (p) { return c[p]; })) : 6 };
    });
    var cols = [
      { key: "name", label: "Smell", render: function (r) { return el("a", { href: "#/smell/" + r.id }, [r.name]); } },
      { key: "category", label: "Category" },
      { key: "edition", label: "Edition", title: "1999 = original list, 2018 = added in 2nd edition, both = in both" },
      { key: "detector", label: "Detector", render: function (r) { return S.chip(r.detector, r.detector === "direct" ? "ok" : (r.detector === "proxy" ? "warnchip" : "")); } },
      { key: "n", label: "Findings", num: true },
      { key: "classes", label: "Classes", num: true },
      { key: "worst", label: "Worst", num: true, sortVal: function (r) { return -r.worst; }, render: function (r) { return r.n ? S.badge(r.worst) : "-"; }, text: function (r) { return "P" + r.worst; } },
      { key: "dist", label: "Priority mix", sortable: false, render: function (r) { return r.n ? S.stack(r.c, r.n, 12) : el("span", { class: "muted" }, ["-"]); } }
    ];
    root.appendChild(S.table(cols, rows, { sortKey: "n", placeholder: "Filter smells...", csv: "smells.csv" }));
  };

  S.views.smell = function (root, id) {
    var s = S.bySmell[id];
    if (!s) { root.appendChild(el("p", { class: "error" }, ["Unknown smell " + id])); return; }
    root.appendChild(el("div", { class: "crumbs" }, [el("a", { href: "#/smells" }, ["Smells"]), " / " + s.category]));
    root.appendChild(el("h1", null, [s.name]));
    root.appendChild(el("p", { class: "lead" }, [s.summary]));
    root.appendChild(el("div", { class: "cols2" }, [
      S.card("How it is measured here", [el("p", null, [s.how]), el("p", null, [el("b", null, ["Priority tiers: "]), s.tiers]),
        el("p", null, [S.chip(s.detector + " detector", s.detector === "direct" ? "ok" : "warnchip"), " ", S.chip("edition " + s.edition, "")])]),
      S.card("Typical refactorings (Fowler)", [el("div", { class: "chips" }, s.refactorings.map(function (r) { return S.chip(r, "ref"); }))])]));
    var fs = A.findings.filter(S.inScope).filter(function (f) { return f.smell === id; });
    var cols = [
      { key: "class", label: "Class", render: function (f) { return S.classLink(f["class"]); }, text: function (f) { return f["class"]; } },
      { key: "priority", label: "Priority", num: true, sortVal: function (f) { return -f.priority; }, render: function (f) { return S.badge(f.priority); }, text: function (f) { return "P" + f.priority; } },
      { key: "confidence", label: "Confidence" },
      { key: "measure", label: "Measure" },
      { key: "evidence", label: "Evidence", sortable: false, text: function (f) { return f.evidence.join(" | "); }, render: function (f) {
        return el("span", { class: "small" }, [f.evidence.slice(0, 2).join(" ; ")]); } },
      { key: "go", label: "", sortable: false, csv: false, render: function (f) {
        return el("a", { href: "#/class/" + encodeURIComponent(f["class"]) + "?tab=smells&smell=" + f.smell }, ["details"]); } }
    ];
    root.appendChild(S.card("Findings (" + fs.length + ")", [S.table(cols, fs, { sortKey: "priority", sortDir: -1, placeholder: "Filter findings...", csv: id + "-findings.csv" })]));
  };
})();
