(function () {
  "use strict";
  var S = window.CSE, A = S.data, el = S.el;

  /* ---------------- class list ---------------- */
  S.views.classes = function (root, arg, query) {
    root.appendChild(el("h1", null, ["Classes"]));
    root.appendChild(el("p", { class: "lead" }, [
      "Object-oriented metrics and worst smell priority for classes in the selected scope. Click a column to sort; thresholds colour the cells (amber = warning, red = critical, see About)."]));
    var classes = S.scoped();
    var pkgs = {}; classes.forEach(function (c) { pkgs[c.package] = 1; });
    var pkgSel = el("select", { class: "filter" }, [el("option", { value: "" }, ["all packages"])].concat(
      Object.keys(pkgs).sort().map(function (p) { return el("option", { value: p }, [p]); })));
    var prSel = el("select", { class: "filter" }, [el("option", { value: "" }, ["any priority"])].concat(
      [1, 2, 3, 4, 5].map(function (p) { return el("option", { value: p }, ["worst P" + p + (p === 1 ? "" : " or better")]); })));
    if (query && query.prio) prSel.value = query.prio;
    var cols = [
      { key: "name", label: "Class", text: function (c) { return c.fqcn; }, render: function (c) {
        return el("span", null, [S.classLink(c.fqcn), el("div", { class: "muted tiny" }, [c.package])]); } },
      { key: "scope", label: "Scope", render: function (c) {
        return el("span", { title: c.scope }, [S.scopeLabel(c.scope)]); } },
      m("sloc", "SLOC", "sloc", "source lines of code (non-blank, non-comment)"),
      m("nom", "NOM", "nom", "number of methods"),
      m("wmc", "WMC", "wmc", "weighted methods per class (sum of cyclomatic complexity)"),
      m("dit", "DIT", "dit", "depth of inheritance tree (incl. Laravel framework ancestors)"),
      m("noc", "NOC", "noc", "number of children"),
      m("cbo", "CBO", "cbo", "coupling between objects (classes used + classes using it)"),
      m("rfc", "RFC", "rfc", "response for a class"),
      m("lcom4_stateful", "LCOM4", "lcom4", "lack of cohesion: connected method groups (accessors excluded)"),
      { key: "ca", label: "Ca", num: true, title: "afferent coupling: analysed classes that use this class" },
      { key: "ce", label: "Ce", num: true, title: "efferent coupling: distinct classes used" },
      { key: "dup_pct", label: "Dup %", num: true, render: function (c) { return c.dup_pct.toFixed(1); }, cls: function (c) { return S.th("dup_pct", c.dup_pct); } },
      { key: "worst", label: "Worst", num: true, render: function (c) { return S.badge(c.worst); }, sortVal: function (c) { return -c.worst; }, text: function (c) { return "P" + c.worst; } },
      { key: "risk", label: "Risk", num: true, title: "P1=16, P2=8, P3=4, P4=2, P5=1 summed over findings" },
      { key: "nf", label: "#", num: true, title: "number of findings", sortVal: function (c) { return c.findings.length; }, render: function (c) { return String(c.findings.length); } }
    ];
    function m(key, label, th, title) {
      return { key: key, label: label, num: true, title: title, cls: function (c) { return S.th(th, c[key]); } };
    }
    var t = S.table(cols, classes, {
      sortKey: "risk", placeholder: "Filter by name, package, scope...", csv: "classes.csv",
      extraTools: [pkgSel, prSel],
      filter: function (c) {
        return (!pkgSel.value || c.package === pkgSel.value) && (!prSel.value || c.worst <= Number(prSel.value));
      }
    });
    pkgSel.addEventListener("change", t.redraw); prSel.addEventListener("change", t.redraw);
    root.appendChild(t);
  };

  /* ---------------- class detail ---------------- */
  S.views["class"] = function (root, arg, query) {
    var c = S.byFq[arg];
    if (!c) { root.appendChild(el("p", { class: "error" }, ["Unknown class: " + arg])); return; }
    var tab = (query && query.tab) || "smells";
    root.appendChild(el("div", { class: "crumbs" }, [el("a", { href: "#/classes" }, ["Classes"]), " / ", c.package]));
    var h = el("h1", null, [c.name + " ", S.badge(c.worst)]);
    root.appendChild(h);
    var sub = el("p", { class: "lead" }, [
      c.kind + " " + c.fqcn + (c.extends.length ? " extends " + c.extends.join(", ") : "") + " - ",
      S.ghLink(c.file, c.line, c.file + ":" + c.line + "-" + c.end_line)]);
    root.appendChild(sub);
    var tags = el("p");
    tags.appendChild(S.chip(c.scope, "doc", "#/docs"));
    if (c.hot) tags.appendChild(S.chip("central class", "hotchip"));
    root.appendChild(tags);

    function tile(label, v, th, title, d) {
      return el("div", { class: "tile " + (th ? S.th(th, v) : ""), title: title || "" }, [
        el("div", { class: "tv" }, [d ? Number(v).toFixed(d) : String(v)]), el("div", { class: "tl" }, [label])]);
    }
    root.appendChild(el("div", { class: "tiles" }, [
      tile("SLOC", c.sloc, "sloc", "source lines (" + c.loc + " physical)"),
      tile("NOM", c.nom, "nom", c.npm + " public methods"),
      tile("NOF", c.nof, null, "declared fields"),
      tile("WMC", c.wmc, "wmc", "sum of cyclomatic complexity; max method CC " + c.max_cc),
      tile("DIT", c.dit, "dit", "incl. framework ancestors; project-only DIT " + c.dit_app),
      tile("NOC", c.noc, "noc"),
      tile("CBO", c.cbo, "cbo", "Ca " + c.ca + " + Ce " + c.ce + " (union)"),
      tile("RFC", c.rfc, "rfc"),
      tile("LCOM4", c.lcom4_stateful, "lcom4", "LCOM1 = " + c.lcom1 + ", LCOM4 incl. stateless methods = " + c.lcom4),
      tile("Dup %", c.dup_pct, "dup_pct", c.dup_lines + " duplicated lines", 1),
      tile("Comment %", c.comment_ratio * 100, null, c.commented_code_lines + " commented-out code lines", 0)
    ]));

    var tabs = [["smells", "Smells (" + c.findings.length + ")"], ["methods", "Methods (" + c.nom + ")"],
      ["deps", "Dependencies"], ["clones", "Clones"], ["source", "Source"]];
    var bar = el("div", { class: "tabs" });
    var body = el("div", { class: "tabbody" });
    tabs.forEach(function (t) {
      bar.appendChild(el("a", { href: "#/class/" + encodeURIComponent(c.fqcn) + "?tab=" + t[0], class: t[0] === tab ? "active" : "" }, [t[1]]));
    });
    root.appendChild(bar); root.appendChild(body);
    var fn = { smells: tabSmells, methods: tabMethods, deps: tabDeps, clones: tabClones, source: tabSource }[tab] || tabSmells;
    fn(body, c, query || {});
  };

  function tabSmells(body, c, query) {
    var fs = S.findingsByClass[c.fqcn] || [];
    if (!fs.length) { body.appendChild(el("p", { class: "ok" }, ["No smell crossed a detection threshold for this class."])); return; }
    fs.forEach(function (f) {
      var s = S.bySmell[f.smell];
      var card = el("div", { class: "finding p" + f.priority + (query.smell === f.smell ? " focus" : ""), id: f.id }, [
        el("div", { class: "fhead" }, [S.badge(f.priority), " ", S.smellLink(f.smell),
          el("span", { class: "chip conf" }, [f.confidence + " confidence"]),
          el("span", { class: "chip" }, [s.detector + " detector"]),
          el("span", { class: "muted small" }, [f.id])]),
        el("div", { class: "fmeasure" }, [f.measure]),
        el("ul", { class: "evidence" }, f.evidence.map(function (e) { return el("li", null, [e]); }))
      ]);
      if (f.methods && f.methods.length) {
        var mw = el("div", { class: "chips" }, [el("span", { class: "muted small" }, ["methods: "])]);
        f.methods.slice(0, 14).forEach(function (mn) {
          var m = c.methods.filter(function (x) { return x.name === mn; })[0];
          mw.appendChild(m ? S.chip(mn, "m", "#/class/" + encodeURIComponent(c.fqcn) + "?tab=source&line=" + m.line) : S.chip(mn, "m"));
        });
        if (f.methods.length > 14) mw.appendChild(el("span", { class: "muted small" }, [" +" + (f.methods.length - 14) + " more"]));
        card.appendChild(mw);
      }
      if (f.adjust && f.adjust.length) card.appendChild(el("div", { class: "muted small" }, ["Priority note: base P" + f.base + "; " + f.adjust.join("; ")]));
      card.appendChild(el("div", { class: "chips" }, [el("span", { class: "muted small" }, ["Refactorings: "])].concat(
        f.refactorings.map(function (r) { return S.chip(r, "ref"); }))));
      body.appendChild(card);
    });
  }

  function tabMethods(body, c) {
    var cols = [
      { key: "name", label: "Method", render: function (m) { return S.chip(m.name, "m plain", "#/class/" + encodeURIComponent(c.fqcn) + "?tab=source&line=" + m.line); } },
      { key: "vis", label: "Vis" },
      { key: "line", label: "Line", num: true },
      { key: "sloc", label: "SLOC", num: true, cls: function (m) { return m.sloc >= 60 ? "hot" : (m.sloc >= 30 ? "warm" : ""); } },
      { key: "cc", label: "CC", num: true, cls: function (m) { return S.th("cc", m.cc); } },
      { key: "params", label: "Params", num: true, cls: function (m) { return m.params >= 5 ? "hot" : (m.params >= 4 ? "warm" : ""); } },
      { key: "depth", label: "Nesting", num: true },
      { key: "atfd", label: "ATFD", num: true, title: "foreign data accesses", cls: function (m) { return m.atfd >= 8 ? "hot" : (m.atfd >= 5 ? "warm" : ""); } },
      { key: "laa", label: "LAA", num: true, title: "locality of attribute access" },
      { key: "dup", label: "Dup lines", num: true },
      { key: "arr", label: "Array keys", num: true },
      { key: "flags", label: "Smell flags", sortable: false, render: function (m) {
        var w = el("span");
        if (m.long) w.appendChild(S.chip("long method P" + m.long, "p" + m.long));
        if (m.params >= 4) w.appendChild(S.chip("params", "p4"));
        if (m.atfd >= 5 && m.laa < 0.33) w.appendChild(S.chip("feature envy", "p3"));
        if (m.unused && m.unused.length) w.appendChild(S.chip("unused param", "p5"));
        if (m.chains) w.appendChild(S.chip("chain", "p4"));
        return w;
      } }
    ];
    body.appendChild(S.table(cols, c.methods, { sortKey: "sloc", placeholder: "Filter methods...", csv: c.name + "-methods.csv" }));
  }

  function tabDeps(body, c) {
    var list = function (title, items, fn) {
      var box = S.card(title + " (" + items.length + ")", []);
      if (!items.length) box.appendChild(el("p", { class: "muted" }, ["none"]));
      var w = el("div", { class: "chips" });
      items.forEach(function (i) { w.appendChild(fn(i)); });
      box.appendChild(w); return box;
    };
    body.appendChild(el("div", { class: "cols2" }, [
      list("Uses (project classes)", c.out_refs, function (q) { return S.chip(S.byFq[q].name, "m", "#/class/" + encodeURIComponent(q)); }),
      list("Used by (analysed classes)", c.used_by, function (q) { return S.chip(S.byFq[q].name, "m", "#/class/" + encodeURIComponent(q)); })]));
    body.appendChild(list("External / framework references", c.external_refs, function (q) { return S.chip(q, "ext"); }));
    if (c.extends.length || c.implements.length) {
      body.appendChild(S.card("Inheritance", [el("p", null, [
        "extends: " + (c.extends.join(", ") || "-"), el("br"), "implements: " + (c.implements.join(", ") || "-"), el("br"),
        "DIT " + c.dit + " (project-only " + c.dit_app + "), NOC " + c.noc])]));
    }
    if (c.lcom_groups && c.lcom_groups.length > 1) {
      body.appendChild(S.card("Cohesion groups (LCOM4 method clusters)", c.lcom_groups.map(function (g, i) {
        return el("div", null, [el("b", null, ["group " + (i + 1) + ": "]), g.join(", ")]); })));
    }
  }

  function tabClones(body, c) {
    body.appendChild(el("p", { class: "lead" }, [c.dup_lines + " of " + c.sloc + " lines (" + c.dup_pct.toFixed(1) + "%) belong to a clone of at least 6 lines."]));
    if (c.clone_partners.length) {
      body.appendChild(S.card("Classes sharing the most duplicated lines", [S.table([
        { key: "class", label: "Class", render: function (p) { return S.classLink(p["class"]); } },
        { key: "lines", label: "Shared lines", num: true }], c.clone_partners, { limit: 10, placeholder: "" })]));
    }
    var rows = c.clone_regions.map(function (r) { return r; });
    if (rows.length) {
      body.appendChild(S.card("Clone regions in this class", [S.table([
        { key: "start", label: "Lines", num: true, render: function (r) { return S.el("a", { href: "#/class/" + encodeURIComponent(c.fqcn) + "?tab=source&line=" + r.start }, [r.start + "-" + r.end]); }, text: function (r) { return r.start + "-" + r.end; } },
        { key: "size", label: "Size", num: true, sortVal: function (r) { return r.end - r.start + 1; }, render: function (r) { return String(r.end - r.start + 1); } },
        { key: "spread", label: "Copies", num: true, title: "occurrences in the code base" },
        { key: "files", label: "Classes", num: true, title: "distinct classes containing the block" },
        { key: "p", label: "Example partners", sortable: false, render: function (r) {
          var w = el("span");
          r.partners.slice(0, 3).forEach(function (p) {
            var cl = A.classes.filter(function (x) { return x.file === p.file; })[0];
            w.appendChild(cl ? S.chip(cl.name + ":" + p.line, "m", "#/class/" + encodeURIComponent(cl.fqcn) + "?tab=source&line=" + p.line) : S.chip(p.file + ":" + p.line, "ext"));
          });
          return w; } }
      ], rows, { sortKey: "size", placeholder: "" })]));
    }
  }

  var srcLoaded = null;
  function loadSources(cb) {
    if (window.SOURCES) { cb(); return; }
    if (!srcLoaded) {
      srcLoaded = [];
      var s = document.createElement("script");
      s.src = "sources.js";
      s.onload = function () { srcLoaded.forEach(function (f) { f(); }); srcLoaded = []; };
      s.onerror = function () { srcLoaded.forEach(function (f) { f(true); }); };
      document.head.appendChild(s);
    }
    srcLoaded.push(cb);
  }

  function tabSource(body, c, query) {
    var box = el("div", { class: "src" }, [el("p", { class: "muted" }, ["Loading source..."])]);
    body.appendChild(box);
    loadSources(function (err) {
      S.clear(box);
      if (err || !window.SOURCES) { box.appendChild(el("p", { class: "error" }, ["sources.js not found next to index.html."])); return; }
      var lines = window.SOURCES[c.file].split("\n");
      var mark = {};
      var fs = S.findingsByClass[c.fqcn] || [];
      fs.forEach(function (f) {
        (f.lines || []).forEach(function (r) {
          for (var l = r[0]; l <= r[1]; l++) { (mark[l] = mark[l] || []).push(f); }
        });
      });
      var dupSet = {};
      c.clone_regions.forEach(function (r) { for (var l = r.start; l <= r.end; l++) dupSet[l] = 1; });
      var cmt = {};
      c.commented_code_ranges.forEach(function (r) { for (var l = r[0]; l <= r[1]; l++) cmt[l] = 1; });
      box.appendChild(el("div", { class: "srcnote muted small" }, [
        "Gutter colours: ", S.chip("smell lines (priority)", "p3"), " ", S.chip("clone", "clonechip"), " ", S.chip("commented-out code", "cmtchip"),
        "   ", S.ghLink(c.file, c.line, "open on GitHub")]));
      var pre = el("div", { class: "code" });
      for (var i = c.line; i <= c.end_line && i <= lines.length; i++) {
        var ms = mark[i];
        var best = ms ? Math.min.apply(null, ms.map(function (f) { return f.priority; })) : 0;
        var cls = "ln" + (best ? " sm p" + best : "") + (dupSet[i] ? " dup" : "") + (cmt[i] ? " cmt" : "");
        var row = el("div", { class: cls, id: "L" + i, title: ms ? ms.map(function (f) { return "P" + f.priority + " " + S.bySmell[f.smell].name; }).filter(function (x, k, a) { return a.indexOf(x) === k; }).join("\n") : "" }, [
          el("span", { class: "no" }, [String(i)]), el("span", { class: "tx" }, [lines[i - 1] === "" ? " " : lines[i - 1]])]);
        pre.appendChild(row);
      }
      box.appendChild(pre);
      var target = query.line ? Number(query.line) : 0;
      if (target) {
        var n = document.getElementById("L" + target);
        if (n) { n.classList.add("target"); setTimeout(function () { n.scrollIntoView({ block: "center" }); }, 30); }
      }
    });
  }
})();
