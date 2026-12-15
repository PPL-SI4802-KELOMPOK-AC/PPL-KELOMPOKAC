(function () {
  "use strict";
  var S = window.CSE, A = S.data, el = S.el;
  var NS = "http://www.w3.org/2000/svg";

  S.views.packages = function (root) {
    var packages = A.packages.filter(S.inScope);
    root.appendChild(el("h1", null, ["Package metrics (Robert C. Martin)"]));
    root.appendChild(el("p", { class: "lead" }, [
      "A package is a PHP namespace. Ca counts analysed classes outside the package that use it; Ce counts distinct project classes outside the package that it uses. ",
      "I = Ce / (Ca + Ce), A = abstract classes and interfaces / classes, D = |A + I - 1| (distance from the main sequence)."]));
    root.appendChild(el("p", { class: "note" }, [
      "Ca and the dependency matrix use references within each analysed folder. Ce includes references to App classes in other folders."]));
    var cols = [
      { key: "name", label: "Package", render: function (p) { return el("b", null, [p.name || "(global)"]); } },
      { key: "scope", label: "Scope" },
      { key: "classes", label: "Classes", num: true },
      { key: "sloc", label: "SLOC", num: true },
      { key: "ca", label: "Ca", num: true, title: "afferent coupling" },
      { key: "ce_app", label: "Ce", num: true, title: "efferent coupling to project classes" },
      { key: "ce_total", label: "Ce (incl. framework)", num: true },
      { key: "I", label: "I", num: true, render: function (p) { return p.I.toFixed(2); } },
      { key: "A", label: "A", num: true, render: function (p) { return p.A.toFixed(2); } },
      { key: "D", label: "D", num: true, render: function (p) { return p.D.toFixed(2); }, cls: function (p) { return p.D >= 0.5 ? "hot" : (p.D >= 0.3 ? "warm" : ""); } },
      { key: "worst", label: "Worst", num: true, sortVal: function (p) { return -p.worst; }, render: function (p) { return S.badge(p.worst); } },
      { key: "risk", label: "Risk", num: true }
    ];
    root.appendChild(S.card("Package table", [S.table(cols, packages, { sortKey: "risk", placeholder: "", csv: "packages.csv" })]));

    if (!packages.length) return;

    /* main sequence chart */
    var W = 520, H = 440, P = 50;
    var svg = document.createElementNS(NS, "svg");
    svg.setAttribute("viewBox", "0 0 " + W + " " + H); svg.setAttribute("class", "svg");
    function add(tag, attrs, text, parent) {
      var n = document.createElementNS(NS, tag);
      Object.keys(attrs).forEach(function (a) { n.setAttribute(a, attrs[a]); });
      if (text !== undefined) n.textContent = text;
      (parent || svg).appendChild(n); return n;
    }
    var X = function (i) { return P + i * (W - 2 * P); }, Y = function (a) { return H - P - a * (H - 2 * P); };
    add("rect", { x: X(0), y: Y(0.4), width: X(0.4) - X(0), height: Y(0) - Y(0.4), class: "zone pain" });
    add("rect", { x: X(0.6), y: Y(1), width: X(1) - X(0.6), height: Y(0.6) - Y(1), class: "zone useless" });
    add("text", { x: X(0.02), y: Y(0.02), class: "zonel" }, "Zone of pain");
    add("text", { x: X(0.98), y: Y(0.98) + 12, class: "zonel", "text-anchor": "end" }, "Zone of uselessness");
    for (var i = 0; i <= 5; i++) {
      add("line", { x1: X(i / 5), y1: Y(0), x2: X(i / 5), y2: Y(1), class: "gridl" });
      add("line", { x1: X(0), y1: Y(i / 5), x2: X(1), y2: Y(i / 5), class: "gridl" });
      add("text", { x: X(i / 5), y: H - P + 16, class: "axl", "text-anchor": "middle" }, (i / 5).toFixed(1));
      add("text", { x: P - 6, y: Y(i / 5) + 4, class: "axl", "text-anchor": "end" }, (i / 5).toFixed(1));
    }
    add("line", { x1: X(0), y1: Y(1), x2: X(1), y2: Y(0), class: "mainseq" });
    add("text", { x: W / 2, y: H - 8, class: "axt", "text-anchor": "middle" }, "Instability I");
    add("text", { x: 14, y: H / 2, class: "axt", transform: "rotate(-90 14 " + H / 2 + ")", "text-anchor": "middle" }, "Abstractness A");
    packages.forEach(function (p, k) {
      var x = X(p.I), y = Y(p.A);
      var g = add("g", {});
      var c = add("circle", { cx: x, cy: y - 10 - (k % 2) * 14, r: 6 + Math.sqrt(p.classes) * 2, class: "dot p" + p.worst }, undefined, g);
      add("title", {}, p.name + ": I=" + p.I + " A=" + p.A + " D=" + p.D + " (" + p.classes + " classes)", c);
      if (packages.length <= 8) add("text", { x: x, y: y - 28 - (k % 2) * 14 - Math.sqrt(p.classes) * 2, class: "dotl", "text-anchor": "middle" }, (p.name || "(global)").replace(/^app\\/i, ""), g);
    });
    var plot = el("div", { class: "plot" });
    plot.appendChild(svg);
    root.appendChild(S.card("Main sequence (A + I = 1)", [plot]));

    /* dependency matrix */
    var names = packages.map(function (p) { return p.name; });
    var cnt = {};
    A.edges.forEach(function (e) {
      if (!S.inScope(S.byFq[e[0]])) return;
      var a = S.byFq[e[0]].package, b = S.byFq[e[1]].package;
      if (a === b) return;
      var k = a + ">" + b; cnt[k] = (cnt[k] || 0) + 1;
    });
    var tbl = el("table", { class: "grid matrix" });
    var head = el("tr", null, [el("th", null, ["from \\ to"])]);
    names.forEach(function (n) { head.appendChild(el("th", { class: "num" }, [n.replace(/^app\\/i, "")])); });
    tbl.appendChild(head);
    names.forEach(function (a) {
      var tr = el("tr", null, [el("th", null, [a.replace(/^app\\/i, "")])]);
      names.forEach(function (b) {
        var v = cnt[a + ">" + b];
        tr.appendChild(el("td", { class: "num " + (a === b ? "self" : (v ? "dep" : "")), title: a + " -> " + b }, [a === b ? "" : (v ? String(v) : "")]));
      });
      tbl.appendChild(tr);
    });
    root.appendChild(S.card("Class-level dependencies between packages (row uses column)", [el("div", { class: "tablewrap" }, [tbl]),
      el("p", { class: "muted small" }, ["Numbers are class-to-class references between analysed classes (framework references excluded)."])]));

    /* members */
    packages.forEach(function (p) {
      var w = el("div", { class: "chips" });
      p.members.forEach(function (m) { var c = S.byFq[m]; w.appendChild(S.chip(c.name + " " + (c.worst > 5 ? "" : "P" + c.worst), c.worst > 5 ? "m" : "p" + c.worst, "#/class/" + encodeURIComponent(m))); });
      root.appendChild(S.card((p.name || "(global)") + " (" + p.classes + " classes)", [w]));
    });
  };
})();
