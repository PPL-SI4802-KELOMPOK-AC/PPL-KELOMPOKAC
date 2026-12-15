(function () {
  "use strict";
  var S = window.CSE, A = S.data, el = S.el;
  var NS = "http://www.w3.org/2000/svg";

  var METRICS = [
    { k: "sloc", n: "SLOC", f: "Source lines of code", d: "Non-blank, non-comment lines of the class.", t: "300 / 800" },
    { k: "nom", n: "NOM", f: "Number of methods", d: "Methods declared in the class.", t: "15 / 30" },
    { k: "wmc", n: "WMC", f: "Weighted methods per class (CK)", d: "Sum of cyclomatic complexity of all methods (1 + if/elseif/for/foreach/while/case/catch/&&/||/?:/??).", t: "20 / 50" },
    { k: "dit", n: "DIT", f: "Depth of inheritance tree (CK)", d: "Ancestors up to the root. Laravel framework ancestors are included (FormRequest = 3, Authenticatable / Command = 2, Model / Controller = 1, assumed from the Laravel class hierarchy).", t: "3 / 5" },
    { k: "noc", n: "NOC", f: "Number of children (CK)", d: "Direct subclasses within the analysed set.", t: "5 / 10" },
    { k: "cbo", n: "CBO", f: "Coupling between objects (CK)", d: "Distinct classes the class uses or that use it (new, static calls, type hints, extends/implements, catch, instanceof).", t: "10 / 20" },
    { k: "rfc", n: "RFC", f: "Response for a class (CK)", d: "Own methods plus distinct method names they call (approximation: by method name).", t: "50 / 100" },
    { k: "lcom4_stateful", n: "LCOM4", f: "Lack of cohesion (Hitz-Montazeri)", d: "Connected components of methods linked by shared $this fields or $this calls. Accessors/constructors and stateless methods are excluded. 1 = cohesive.", t: "2 / 4" },
    { k: "lcom1", n: "LCOM1", f: "Lack of cohesion (original CK)", d: "P - Q over method pairs (P = no shared field, Q = shares a field), floor 0.", t: "-" },
    { k: "ca", n: "Ca", f: "Afferent coupling", d: "Analysed classes that use this class within the same folder.", t: "-" },
    { k: "ce", n: "Ce", f: "Efferent coupling", d: "Distinct classes (project + framework + PHP) used by this class.", t: "-" },
    { k: "dup_pct", n: "Dup %", f: "Duplicated code share", d: "Share of lines inside clones of >= 6 lines (40-token window, variables/literals abstracted).", t: "10 / 30" },
    { k: "max_cc", n: "Max CC", f: "Highest method complexity (McCabe)", d: "Cyclomatic complexity of the most complex method.", t: "10 / 25" }
  ];

  function stats(vals) {
    var v = vals.slice().sort(function (a, b) { return a - b; });
    var n = v.length;
    var q = function (p) { return v[Math.min(n - 1, Math.floor(p * (n - 1) + 0.5))]; };
    var sum = v.reduce(function (a, b) { return a + b; }, 0);
    return { min: v[0], med: q(0.5), p90: q(0.9), max: v[n - 1], avg: sum / n, sum: sum };
  }

  S.views.metrics = function (root) {
    var cls = S.scoped();
    root.appendChild(el("h1", null, ["Object-oriented metrics"]));
    root.appendChild(el("p", { class: "lead" }, [
      "Chidamber-Kemerer (1994) class metrics and size/duplication measures for ", cls.length,
      " classes. Package-level metrics (Robert Martin) are on the ", el("a", { href: "#/packages" }, ["Packages"]), " page."]));

    if (!cls.length) return;
    /* summary table */
    var rows = METRICS.map(function (m) {
      var st = stats(cls.map(function (c) { return Number(c[m.k]); }));
      var top = cls.slice().sort(function (a, b) { return b[m.k] - a[m.k]; })[0];
      return { m: m, st: st, top: top, key: m.k };
    });
    var f = function (x) { return Number.isInteger(x) ? String(x) : x.toFixed(1); };
    var cols = [
      { key: "n", label: "Metric", sortVal: function (r) { return r.m.n; }, render: function (r) { return el("span", { title: r.m.d }, [el("b", null, [r.m.n]), " ", el("span", { class: "muted small" }, [r.m.f])]); }, text: function (r) { return r.m.n + " " + r.m.f; } },
      { key: "min", label: "Min", num: true, sortVal: function (r) { return r.st.min; }, render: function (r) { return f(r.st.min); } },
      { key: "avg", label: "Avg", num: true, sortVal: function (r) { return r.st.avg; }, render: function (r) { return f(r.st.avg); } },
      { key: "med", label: "Median", num: true, sortVal: function (r) { return r.st.med; }, render: function (r) { return f(r.st.med); } },
      { key: "p90", label: "P90", num: true, sortVal: function (r) { return r.st.p90; }, render: function (r) { return f(r.st.p90); } },
      { key: "max", label: "Max", num: true, sortVal: function (r) { return r.st.max; }, render: function (r) { return f(r.st.max); } },
      { key: "t", label: "Warn / critical", render: function (r) { return r.m.t; }, sortable: false },
      { key: "top", label: "Highest class", sortable: false, render: function (r) { return S.classLink(r.top.fqcn); } },
      { key: "over", label: "Classes over critical", num: true, sortVal: function (r) {
          var t = A.meta.thresholds[r.m.k === "lcom4_stateful" ? "lcom4" : (r.m.k === "max_cc" ? "cc" : r.m.k)];
          return t ? cls.filter(function (c) { return c[r.m.k] >= t[1]; }).length : -1; },
        render: function (r) {
          var t = A.meta.thresholds[r.m.k === "lcom4_stateful" ? "lcom4" : (r.m.k === "max_cc" ? "cc" : r.m.k)];
          return t ? String(cls.filter(function (c) { return c[r.m.k] >= t[1]; }).length) : "-"; } }
    ];
    root.appendChild(S.card("Distribution across the analysed classes", [S.table(cols, rows, { limit: 30, placeholder: "", csv: "metric-distribution.csv", sortKey: "n", sortDir: 1 })]));

    /* ranking bars */
    var sel = el("select", { class: "filter" }, METRICS.map(function (m) { return el("option", { value: m.k }, [m.n + " - " + m.f]); }));
    sel.value = "wmc";
    var barBox = el("div");
    function drawBars() {
      S.clear(barBox);
      var k = sel.value;
      var top = cls.slice().sort(function (a, b) { return b[k] - a[k]; }).slice(0, 15);
      var mx = Math.max.apply(null, top.map(function (c) { return c[k]; }).concat([1]));
      top.forEach(function (c) {
        barBox.appendChild(el("div", { class: "barrow" }, [
          el("span", { class: "barlabel" }, [S.classLink(c.fqcn)]),
          el("div", { class: "bartrack" }, [el("div", { class: "bar " + S.th(k === "lcom4_stateful" ? "lcom4" : (k === "max_cc" ? "cc" : k), c[k]), style: "width:" + (100 * c[k] / mx) + "%" })]),
          el("span", { class: "barnum" }, [f(Number(c[k]))])]));
      });
    }
    sel.addEventListener("change", drawBars);
    root.appendChild(S.card("Top 15 classes by metric", [el("div", { class: "tabletools" }, [sel]), barBox]));
    drawBars();

    /* scatter */
    var xs = el("select", { class: "filter" }, METRICS.map(function (m) { return el("option", { value: m.k }, [m.n]); }));
    var ys = el("select", { class: "filter" }, METRICS.map(function (m) { return el("option", { value: m.k }, [m.n]); }));
    xs.value = "cbo"; ys.value = "wmc";
    var svgBox = el("div", { class: "plot" });
    function draw() {
      S.clear(svgBox);
      var W = 760, H = 420, P = 46;
      var kx = xs.value, ky = ys.value;
      var mxX = Math.max.apply(null, cls.map(function (c) { return c[kx]; }).concat([1])) * 1.05;
      var mxY = Math.max.apply(null, cls.map(function (c) { return c[ky]; }).concat([1])) * 1.05;
      var svg = document.createElementNS(NS, "svg");
      svg.setAttribute("viewBox", "0 0 " + W + " " + H); svg.setAttribute("class", "svg");
      function add(tag, attrs, text) {
        var n = document.createElementNS(NS, tag);
        Object.keys(attrs).forEach(function (a) { n.setAttribute(a, attrs[a]); });
        if (text !== undefined) n.textContent = text;
        svg.appendChild(n); return n;
      }
      for (var i = 0; i <= 5; i++) {
        var gx = P + i * (W - 2 * P) / 5, gy = H - P - i * (H - 2 * P) / 5;
        add("line", { x1: gx, y1: P, x2: gx, y2: H - P, class: "gridl" });
        add("line", { x1: P, y1: gy, x2: W - P, y2: gy, class: "gridl" });
        add("text", { x: gx, y: H - P + 16, class: "axl", "text-anchor": "middle" }, f(mxX * i / 5));
        add("text", { x: P - 6, y: gy + 4, class: "axl", "text-anchor": "end" }, f(mxY * i / 5));
      }
      add("text", { x: W / 2, y: H - 6, class: "axt", "text-anchor": "middle" }, kx.toUpperCase());
      add("text", { x: 12, y: H / 2, class: "axt", transform: "rotate(-90 12 " + H / 2 + ")", "text-anchor": "middle" }, ky.toUpperCase());
      cls.forEach(function (c) {
        var x = P + (c[kx] / mxX) * (W - 2 * P), y = H - P - (c[ky] / mxY) * (H - 2 * P);
        var r = 4 + Math.sqrt(c.sloc) / 4;
        var a = add("a", { href: "#/class/" + encodeURIComponent(c.fqcn) });
        var circ = document.createElementNS(NS, "circle");
        circ.setAttribute("cx", x); circ.setAttribute("cy", y); circ.setAttribute("r", r);
        circ.setAttribute("class", "dot p" + c.worst);
        var t = document.createElementNS(NS, "title");
        t.textContent = c.name + " - " + kx + " " + c[kx] + ", " + ky + " " + c[ky] + ", SLOC " + c.sloc + ", worst P" + c.worst;
        circ.appendChild(t); a.appendChild(circ);
        if (r > 12) {
          var lab = document.createElementNS(NS, "text");
          lab.setAttribute("x", x + r + 3); lab.setAttribute("y", y + 4); lab.setAttribute("class", "dotl"); lab.textContent = c.name;
          a.appendChild(lab);
        }
      });
      svgBox.appendChild(svg);
    }
    xs.addEventListener("change", draw); ys.addEventListener("change", draw);
    root.appendChild(S.card("Metric scatter plot (bubble size = SLOC, colour = worst priority)", [
      el("div", { class: "tabletools" }, ["x: ", xs, " y: ", ys]), svgBox]));
    draw();

    /* reference */
    root.appendChild(S.card("Metric definitions and thresholds used", [S.table([
      { key: "n", label: "Metric", render: function (m) { return el("b", null, [m.n]); } },
      { key: "f", label: "Name" }, { key: "d", label: "How it is computed here" }, { key: "t", label: "Warn / critical", sortable: false }],
      METRICS, { sortKey: null, placeholder: "", limit: 30 }),
      el("p", { class: "muted small" }, ["Thresholds are heuristics from tool documentation and the literature; they colour cells but never decide priorities on their own. Compare values only within this study (counting rules differ between tools)."])]));
  };
})();
