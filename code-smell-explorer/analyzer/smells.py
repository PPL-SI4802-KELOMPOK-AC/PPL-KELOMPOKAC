"""Smell detectors.  Each detector returns findings (dicts) with a base priority 1..5."""
import re
from itertools import combinations
from collections import Counter, defaultdict
from catalog import SMELL_INDEX

BOILERPLATE = {"tablename", "rules", "attributelabels", "scenarios", "behaviors", "search", "getdb",
               "fields", "extrafields", "init", "formname"}


def tier(value, tiers):
    for th, p in tiers:
        if value >= th:
            return p
    return None


def finding(smell, cls, base, conf, measure, evidence, methods=None, lines=None, extra=None):
    f = {"smell": smell, "class": cls["fqcn"], "base": base, "confidence": conf, "measure": measure,
         "evidence": evidence[:12], "methods": (methods or [])[:20], "lines": (lines or [])[:20],
         "refactorings": SMELL_INDEX[smell]["refactorings"]}
    if extra:
        f.update(extra)
    return f


def is_data_class(d):
    ms = [m for m in d["methods"]]
    if len(ms) < 3 or d["kind"] != "class":
        return False
    boiler = 0
    for m in ms:
        ln = m["name"].lower()
        if ln in BOILERPLATE or m["accessor"] or (ln.startswith("get") and
                                                  any(c in ("hasone", "hasmany") for c in
                                                      [x.lower() for x in m["own_calls"]])):
            boiler += 1
    return boiler / float(len(ms)) >= 0.8 and d["wmc"] <= 40


def detect_all(classes, dup, pair_lines, file_to_class):
    findings = []
    all_called = set()
    for d in classes.values():
        for m in d["methods"]:
            all_called.update(c.lower() for c in m["called"])
            all_called.update(c.lower() for c in m["own_calls"])
    for fq, d in classes.items():
        info = dup.get(d["file"], {"dup_lines": [], "regions": []})
        dup_lines = [l for l in info["dup_lines"] if d["line"] <= l <= d["end_line"]]
        d["dup_lines"] = len(dup_lines)
        d["dup_pct"] = round(100.0 * len(dup_lines) / d["sloc"], 1) if d["sloc"] else 0.0
        d["dup_line_set"] = dup_lines
        d["clone_regions"] = [r for r in info["regions"] if d["line"] <= r["start"] <= d["end_line"]]
        partners = []
        for (a, b), cnt in pair_lines.items():
            if a == d["file"] and b in file_to_class:
                partners.append((file_to_class[b], cnt))
        partners.sort(key=lambda x: -x[1])
        d["clone_partners"] = [{"class": c, "lines": n} for c, n in partners[:6]]
        for m in d["methods"]:
            m["dup_lines"] = len([l for l in dup_lines if m["line"] <= l <= m["end_line"]])
        _class_findings(d, findings, all_called)
    _cross_class(classes, findings, pair_lines, file_to_class)
    return findings


def _class_findings(d, out, all_called):
    ms = d["methods"]
    # ---- Duplicated Code
    if d["dup_pct"] >= 50 and d["dup_lines"] >= 250:
        p = 1
    elif d["dup_pct"] >= 50 or (d["dup_pct"] >= 35 and d["dup_lines"] >= 100):
        p = 2
    else:
        p = tier(d["dup_pct"], [(20, 3), (10, 4), (5, 5)])
    if p is None and d["dup_lines"] >= 10:
        p = 5
    if p:
        ev = ["%d of %d source lines (%.1f%%) are part of a clone" % (d["dup_lines"], d["sloc"], d["dup_pct"])]
        for pt in d["clone_partners"][:3]:
            ev.append("shares %d lines with %s" % (pt["lines"], pt["class"]))
        for r in sorted(d["clone_regions"], key=lambda r: -(r["end"] - r["start"]))[:4]:
            ev.append("clone lines %d-%d (%d places)" % (r["start"], r["end"], r["spread"]))
        out.append(finding("duplicated-code", d, p, "high",
                           "%.1f%% duplicated (%d lines)" % (d["dup_pct"], d["dup_lines"]), ev,
                           methods=[m["name"] for m in sorted(ms, key=lambda m: -m["dup_lines"]) if m["dup_lines"] > 5],
                           lines=[[r["start"], r["end"]] for r in d["clone_regions"]]))
    # ---- Long Method
    flagged = []
    for m in ms:
        if m["abstract"]:
            continue
        mp = None
        if m["sloc"] >= 250 or m["cc"] >= 40:
            mp = 1
        elif m["sloc"] >= 120 or m["cc"] >= 25:
            mp = 2
        elif m["sloc"] >= 60 or m["cc"] >= 15:
            mp = 3
        elif m["sloc"] >= 30 or m["cc"] >= 10:
            mp = 4
        elif m["sloc"] >= 25:
            mp = 5
        if mp:
            m["long_prio"] = mp
            flagged.append((mp, m))
    if flagged:
        worst = min(x[0] for x in flagged)
        if len(flagged) >= 8 and worst > 1:
            worst -= 1
        flagged.sort(key=lambda x: (x[0], -x[1]["sloc"]))
        ev = ["%s: %d SLOC, CC %d, nesting %d" % (m["name"], m["sloc"], m["cc"], m["maxdepth"]) for _, m in flagged[:8]]
        out.append(finding("long-method", d, worst, "high",
                           "%d long methods, longest %d SLOC, max CC %d" % (
                               len(flagged), max(m["sloc"] for _, m in flagged), d["max_cc"]),
                           ev, methods=[m["name"] for _, m in flagged],
                           lines=[[m["line"], m["end_line"]] for _, m in flagged]))
    # ---- Large Class
    cands = []
    for th, pr in ((1500, 1), (800, 2), (500, 3), (300, 4)):
        if d["sloc"] >= th:
            cands.append(pr)
            break
    for th, pr in ((250, 1), (100, 2), (50, 3)):
        if d["wmc"] >= th:
            cands.append(pr)
            break
    for th, pr in ((40, 2), (25, 3), (15, 4)):
        if d["nom"] >= th:
            cands.append(pr)
            break
    if cands:
        ev = ["SLOC %d, %d methods (%d public), %d fields, WMC %d, LCOM4 %d" % (
            d["sloc"], d["nom"], d["npm"], d["nof"], d["wmc"], d["lcom4_stateful"])]
        out.append(finding("large-class", d, min(cands), "high",
                           "SLOC %d / NOM %d / WMC %d" % (d["sloc"], d["nom"], d["wmc"]), ev))
    # ---- Long Parameter List
    lp = [(m["nparams"], m) for m in ms if m["nparams"] >= 4]
    if lp:
        mx = max(x[0] for x in lp)
        pr = 2 if mx >= 7 else (3 if mx >= 5 else 4)
        lp.sort(key=lambda x: -x[0])
        out.append(finding("long-parameter-list", d, pr, "high",
                           "max %d parameters, %d methods with >= 4" % (mx, len(lp)),
                           ["%s(%d params)" % (m["name"], n) for n, m in lp[:8]],
                           methods=[m["name"] for _, m in lp], lines=[[m["line"], m["line"]] for _, m in lp]))
    # ---- Primitive Obsession (array-as-record)
    pr = tier(d["arr_keys"], [(150, 2), (60, 3), (25, 4), (10, 5)])
    if pr:
        top = sorted(ms, key=lambda m: -m["arr_keys"])[:5]
        out.append(finding("primitive-obsession", d, pr, "medium",
                           "%d string-key array reads" % d["arr_keys"],
                           ["%s: %d array-key reads" % (m["name"], m["arr_keys"]) for m in top if m["arr_keys"]],
                           methods=[m["name"] for m in top if m["arr_keys"]]))
    # ---- Data Clumps
    clump = Counter()
    where = defaultdict(list)
    for m in ms:
        names = sorted({n for n, _t, _d in _params(m)})
        if len(names) >= 3:
            for combo in combinations(names, 3):
                clump[combo] += 1
                where[combo].append(m["name"])
    if clump:
        combo, cnt = clump.most_common(1)[0]
        pr = tier(cnt, [(10, 3), (6, 4), (4, 5)])
        if pr:
            out.append(finding("data-clumps", d, pr, "medium",
                               "(%s) repeated in %d methods" % (", ".join("$" + c for c in combo), cnt),
                               ["$%s travel together in %d signatures" % ("/$".join(combo), cnt)],
                               methods=where[combo]))
    # ---- Switch statements / Repeated conditionals
    reps = d["cond_repeats"]
    worst = max(reps.values()) if reps else 0
    total = sum(reps.values())
    metric = max(worst, total // 3)
    pr = tier(metric, [(30, 2), (15, 3), (6, 4), (3, 5)])
    if pr is None and d["switches"]:
        pr = 5
    if pr:
        ev = ["%dx  %s" % (n, c[:90]) for c, n in sorted(reps.items(), key=lambda x: -x[1])[:5]]
        if d["switches"]:
            ev.append("%d switch statement(s)" % d["switches"])
        out.append(finding("switch-statements", d, pr, "high" if reps else "medium",
                           "%d repeated literal conditions (max %dx), %d switch" % (len(reps), worst, d["switches"]),
                           ev))
    # ---- Temporary Field
    if len(d["fields"]) >= 3 and d["temp_fields"]:
        pr = 4 if len(d["temp_fields"]) >= 3 else 5
        out.append(finding("temporary-field", d, pr, "low",
                           "%d fields used by a single method" % len(d["temp_fields"]),
                           ["$this->%s" % f for f in d["temp_fields"]]))
    # ---- Divergent Change (proxies)
    pr = None
    why = []
    if d["lcom4_stateful"] >= 3 and d["nom"] >= 6:
        pr = 2 if d["lcom4_stateful"] >= 5 else 3
        why.append("LCOM4 = %d field-cohesive method groups" % d["lcom4_stateful"])
        for g in d["lcom_groups"][:3]:
            why.append("group: " + ", ".join(g[:5]))
    if d["ce_app"] >= 20 and d["nom"] >= 20:
        pr = 2 if pr is None else min(pr, 2)
        why.append("%d project collaborators across %d methods" % (d["ce_app"], d["nom"]))
    if pr:
        out.append(finding("divergent-change", d, pr, "low", "; ".join(why[:1]), why))
    # ---- Lazy class
    if d["kind"] == "class" and d["wmc"] <= 4 and d["nom"] <= 4 and d["sloc"] <= 30 and not is_data_class(d) \
            and d["ca"] <= 2 and d["name"] not in ("Task",):
        out.append(finding("lazy-class", d, 5, "medium", "SLOC %d, NOM %d" % (d["sloc"], d["nom"]),
                           ["Very small class: %d methods, %d SLOC, used by %d classes" % (d["nom"], d["sloc"], d["ca"])]))
    # ---- Speculative generality / dead code
    dead = [m["name"] for m in ms if m["vis"] in ("private", "protected") and m["name"].lower() not in all_called
            and not m["name"].startswith("__")]
    up = sum(len(m["unused_params"]) for m in ms
             if not m["abstract"] and m["name"].lower() not in ("beforeaction", "rules", "behaviors"))
    ul = sum(len(m["unused_locals"]) for m in ms)
    items = len(dead) + up + ul
    if items >= 3:
        pr = 4 if (len(dead) >= 3 or up >= 10) else 5
        ev = []
        if dead:
            ev.append("unused private/protected methods: " + ", ".join(dead[:6]))
        if up:
            ev.append("%d unused parameters" % up)
            for m in ms:
                if m["unused_params"]:
                    ev.append("%s(%s)" % (m["name"], ", ".join("$" + x for x in m["unused_params"])))
                if len(ev) > 8:
                    break
        if ul:
            ev.append("%d assigned-but-never-read local variables" % ul)
        out.append(finding("speculative-generality", d, pr, "medium",
                           "%d dead methods, %d unused params, %d unused locals" % (len(dead), up, ul), ev,
                           methods=dead))
    # ---- Data class
    if is_data_class(d):
        pr = 4 if d["public_fields"] else 5
        out.append(finding("data-class", d, pr, "medium",
                           "%d of %d methods are accessors/boilerplate" % (
                               len([m for m in ms if m["accessor"] or m["name"].lower() in BOILERPLATE]), len(ms)),
                           ["ActiveRecord-style model: data + framework hooks, behaviour lives elsewhere"]))
    # ---- Comments
    cc = d["commented_code_lines"]
    pr = tier(cc, [(200, 2), (100, 3), (40, 4), (10, 5)])
    if pr is None and d["comment_ratio"] >= 0.3 and d["comment_lines"] >= 20:
        pr = 5
    if pr:
        out.append(finding("comments", d, pr, "medium",
                           "%d commented-out code lines (comment ratio %.0f%%)" % (cc, d["comment_ratio"] * 100),
                           ["%d comment lines in total, %d look like code" % (d["comment_lines"], cc)],
                           lines=_compress(d["commented_code_ranges"])))
    # ---- Feature envy
    fe = [m for m in ms if m["atfd"] >= 5 and m["laa"] < 0.33 and not m["abstract"]]
    if fe:
        worst = 3 if max(m["atfd"] for m in fe) >= 8 else 4
        if len(fe) >= 5 and worst > 1:
            worst -= 1
        fe.sort(key=lambda m: -m["atfd"])
        out.append(finding("feature-envy", d, worst, "medium",
                           "%d methods; worst ATFD %d" % (len(fe), fe[0]["atfd"]),
                           ["%s: ATFD %d, LAA %.2f, %d foreign providers" % (m["name"], m["atfd"], m["laa"], m["fdp"])
                            for m in fe[:8]],
                           methods=[m["name"] for m in fe], lines=[[m["line"], m["end_line"]] for m in fe]))
    # ---- Message chains
    ch = [(m, c) for m in ms for c in m["chains"]]
    if ch:
        pr = 3 if len(ch) >= 10 else (4 if len(ch) >= 3 else 5)
        out.append(finding("message-chains", d, pr, "medium", "%d chains of >= 3 non-fluent hops" % len(ch),
                           ["%s line %d: %s->%s" % (m["name"], c["line"], c["root"], "->".join(c["hops"][:5]))
                            for m, c in ch[:6]], methods=sorted({m["name"] for m, _ in ch}),
                           lines=[[c["line"], c["line"]] for _, c in ch]))
    # ---- Middle man
    cand = [m for m in ms if not m["abstract"] and not m["accessor"] and m["name"].lower() != "__construct"]
    dele = [m for m in cand if m["delegate"]]
    if len(dele) >= 3 and cand and len(dele) / float(len(cand)) >= 0.5:
        ratio = len(dele) / float(len(cand))
        out.append(finding("middle-man", d, 3 if ratio >= 0.8 else 4, "medium",
                           "%d of %d methods only delegate" % (len(dele), len(cand)),
                           [m["name"] for m in dele[:8]], methods=[m["name"] for m in dele]))
    # ---- Global data
    g = d["yii_app"] + d["globals"] + len(d["static_props"])
    pr = tier(g, [(15, 3), (6, 4), (3, 5)])
    if pr:
        out.append(finding("global-data", d, pr, "medium",
                           "%d Yii::$app uses, %d global/static" % (d["yii_app"], d["globals"] + len(d["static_props"])),
                           ["Reads the global Yii::$app registry directly (hidden dependency)"]))
    # ---- Mysterious name
    cr = sorted({(m["name"], v) for m in ms for v in m["cryptic"]})
    versioned = [m["name"] for m in ms if re.search(r"V\d+$", m["name"])]
    total = len(cr) + len(versioned)
    pr = tier(total, [(40, 4), (5, 5)])
    if pr:
        names = sorted({v for _, v in cr})
        out.append(finding("mysterious-name", d, pr, "low",
                           "%d cryptic variables, %d versioned methods" % (len(names), len(versioned)),
                           ["variables: " + ", ".join("$" + n for n in names[:12]),
                            "versioned methods: " + ", ".join(versioned[:8])], methods=versioned))


def _params(m):
    # reconstructed from the parameter count only available in names; keep (name,type,default)
    return [(n, None, False) for n in m.get("param_names", [])]


def _compress(lines):
    lines = sorted(set(lines))
    out = []
    for l in lines:
        if out and l - out[-1][1] <= 1:
            out[-1][1] = l
        else:
            out.append([l, l])
    return out


def _cross_class(classes, findings, pair_lines, file_to_class):
    by = {d["fqcn"]: d for d in classes.values()}
    # Shotgun surgery proxy (clone spread / fan-in)
    for fq, d in classes.items():
        spread = max([r.get("files", 1) for r in d["clone_regions"]] or [0])
        pr = None
        why = []
        if spread >= 8:
            pr = 3
        elif spread >= 4:
            pr = 4
        if pr:
            why.append("a duplicated block is copied across %d different classes - a fix must be repeated in each" % spread)
        if d["ca"] >= 12:
            pr = 4 if pr is None else pr
            why.append("%d analysed classes depend on it" % d["ca"])
        if pr:
            findings.append(finding("shotgun-surgery", d, pr, "low", why[0], why))
    # Inappropriate intimacy (mutual references)
    for fq, d in classes.items():
        mutual = [o for o in d["out_refs"] if o in by and fq in by[o]["out_refs"]]
        if len(mutual) >= 2:
            findings.append(finding("inappropriate-intimacy", d, 5, "low",
                                    "mutual references with %d classes" % len(mutual),
                                    ["%s <-> %s" % (d["name"], by[o]["name"]) for o in mutual[:8]]))
    # Refused bequest
    for fq, d in classes.items():
        for par in d["extends"]:
            if par in by:
                pd = by[par]
                members = {m["name"].lower() for m in pd["methods"] if m["vis"] != "private"} | \
                          {f.lower() for f in pd["fields"]}
                used = set()
                for m in d["methods"]:
                    used.update(x.lower() for x in m["own_calls"])
                    used.update(x.lower() for x in m["props"])
                if len(members) >= 3 and not (used & members):
                    findings.append(finding("refused-bequest", d, 4, "low",
                                            "uses none of the %d inherited members of %s" % (len(members), pd["name"]),
                                            ["%s extends %s but never calls or reads its members" % (d["name"], pd["name"])]))
    # Alternative classes with different interfaces
    alt = defaultdict(list)
    for (a, b), cnt in pair_lines.items():
        ca, cb = file_to_class.get(a), file_to_class.get(b)
        if not ca or not cb or ca == cb:
            continue
        da, db = by[ca], by[cb]
        if cb in da["extends"] or ca in db["extends"]:
            continue
        small = min(da["sloc"], db["sloc"])
        if small < 40 or cnt < 0.3 * small:
            continue
        na = {m["name"].lower() for m in da["methods"]}
        nb = {m["name"].lower() for m in db["methods"]}
        jac = len(na & nb) / float(len(na | nb)) if (na | nb) else 1
        if jac < 0.4 and min(len(na), len(nb)) >= 4:
            alt[ca].append((cb, cnt, jac))
    for ca, lst in alt.items():
        x = by[ca]
        lst.sort(key=lambda t: -t[1])
        findings.append(finding("alternative-classes", x, 4, "low",
                                "%d look-alike classes, best match %s (%d shared lines, name overlap %.2f)" % (
                                    len(lst), by[lst[0][0]]["name"], lst[0][1], lst[0][2]),
                                ["%s: %d shared lines, method-name overlap %.2f" % (by[c]["fqcn"], n, j)
                                 for c, n, j in lst[:6]]))
    # Parallel layers / hierarchies
    fam = defaultdict(list)
    for fq, d in classes.items():
        key = d["name"]
        for pre in ("KKP", "Jurnal"):
            if key.startswith(pre) and len(key) > len(pre):
                key = key[len(pre):]
        key = re.sub(r"(V\d+|Sap)$", "", key)
        key = key.replace("Amor", "Amortisasi") if key == "Amor" else key
        fam[key].append(fq)
    for key, members in fam.items():
        layers = {_layer(classes[m]) for m in members}
        if key and len(members) >= 3 and len(layers) >= 3:
            for m in members:
                d = classes[m]
                findings.append(finding("parallel-hierarchies", d, 3 if len(members) >= 5 else 4, "medium",
                                        "concept '%s' replicated in %d classes / %d layers" % (key, len(members), len(layers)),
                                        [", ".join(sorted(classes[x]["name"] + " (" + _layer(classes[x]) + ")" for x in members))],
                                        extra={"family": key}))


def _layer(d):
    ns = d["namespace"]
    if ns.endswith("models"):
        return "models"
    if ns.endswith("kkp"):
        return "library.kkp"
    if ns.endswith("jurnal"):
        return "library.jurnal"
    if ns.endswith("library"):
        return "library.document"
    return ns.split("\\")[-1]
