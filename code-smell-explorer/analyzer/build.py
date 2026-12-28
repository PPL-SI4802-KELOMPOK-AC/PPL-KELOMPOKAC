"""Run the whole analysis and write the data files for the website."""
import argparse
import json
import os
import subprocess
import sys
import time
from collections import Counter, defaultdict
from pathlib import Path

HERE = os.path.dirname(os.path.abspath(__file__))
sys.path.insert(0, HERE)
import corpus
import clones
import smells
import docs
from catalog import SMELLS, PRIORITY_LEGEND

WEIGHT = {1: 16, 2: 8, 3: 4, 4: 2, 5: 1}


def _git(args):
    try:
        return subprocess.check_output(["git", "-C", corpus.ROOT] + args, stderr=subprocess.DEVNULL).decode().strip()
    except Exception:
        return ""


def _repo_slug():
    url = _git(["config", "--get", "remote.origin.url"])
    if url.endswith(".git"):
        url = url[:-4]
    if "github.com" in url:
        return url.split("github.com", 1)[1].lstrip(":/")
    return os.path.basename(os.path.normpath(corpus.ROOT))


def assign_priorities(classes, findings, first_id):
    """Keep the original scoring rules and give every finding a report-wide ID."""
    by_class = defaultdict(list)
    for i, f in enumerate(findings, start=first_id):
        d = classes[f["class"]]
        p = f["base"]
        notes = []
        if d["hot"] and p >= 3:
            p -= 1
            notes.append("raised one level: fan-in %d" % d["ca"])
        if f["confidence"] == "low" and p < 3:
            p = 3
            notes.append("capped at P3: static proxy with low confidence")
        elif f["confidence"] == "medium" and p < 2:
            p = 2
            notes.append("capped at P2: heuristic detector")
        f["priority"] = p
        f["adjust"] = notes
        f["id"] = "F%03d" % i
        by_class[f["class"]].append(f)

    for fq, d in classes.items():
        fs = by_class.get(fq, [])
        d["findings"] = [f["id"] for f in sorted(fs, key=lambda f: (f["priority"], f["smell"]))]
        d["worst"] = min([f["priority"] for f in fs] or [6])
        d["risk"] = sum(WEIGHT[f["priority"]] for f in fs)
        cnt = Counter(f["priority"] for f in fs)
        d["prio_counts"] = {str(k): cnt.get(k, 0) for k in range(1, 6)}
        d["smell_ids"] = sorted({f["smell"] for f in fs})


def package_metrics(scope, classes):
    pk = defaultdict(list)
    for fq, d in classes.items():
        pk[d["namespace"]].append(fq)
    packages = []
    for ns, members in sorted(pk.items()):
        mset = set(members)
        ca_set = set()
        ce_app = set()
        ce_all = set()
        for fq in members:
            d = classes[fq]
            for o in d["out_refs"]:
                if o in mset:
                    continue
                ce_all.add(o)
                if o.lower().startswith("app\\"):
                    ce_app.add(o)
            for u in d["used_by"]:
                if u not in mset:
                    ca_set.add(u)
        na = len([m for m in members if classes[m]["abstract"]])
        A = na / float(len(members))
        ce = len(ce_app)
        I = ce / float(len(ca_set) + ce) if (ca_set or ce) else 0.0
        ce_t = len(ce_all)
        I_t = ce_t / float(len(ca_set) + ce_t) if (ca_set or ce_t) else 0.0
        packages.append({"scope": scope, "name": ns, "classes": len(members), "abstract": na, "sloc": sum(classes[m]["sloc"] for m in members),
                         "ca": len(ca_set), "ce_app": ce, "ce_total": ce_t, "I": round(I, 2), "I_total": round(I_t, 2),
                         "A": round(A, 2), "D": round(abs(A + I - 1), 2), "D_total": round(abs(A + I_t - 1), 2),
                         "members": sorted(members),
                         "worst": min([classes[m]["worst"] for m in members]),
                         "risk": sum(classes[m]["risk"] for m in members),
                         "depends_on": sorted({classes[o]["namespace"] for m in members for o in classes[m]["out_refs"]
                                               if o in classes and classes[o]["namespace"] != ns}),
                         })
    return packages


def compact_method(m):
    return {"name": m["name"], "vis": m["vis"], "static": m["static"], "abstract": m["abstract"],
            "line": m["line"], "end": m["end_line"], "sloc": m["sloc"], "cc": m["cc"],
            "params": m["nparams"], "depth": m["maxdepth"], "atfd": m["atfd"], "laa": m["laa"],
            "fdp": m["fdp"], "dup": m.get("dup_lines", 0), "arr": m["arr_keys"], "long": m.get("long_prio", 0),
            "unused": m["unused_params"], "chains": len(m["chains"]), "switch": m["switches"]}


def compact_classes(classes):
    class_records = []
    for fq in sorted(classes):
        d = classes[fq]
        rec = {k: d[k] for k in ("scope", "fqcn", "name", "namespace", "kind", "abstract", "file", "line", "end_line",
                                  "extends", "implements", "loc", "sloc", "comment_lines", "commented_code_lines",
                                  "comment_ratio", "nom", "npm", "nof", "nconst", "wmc", "max_cc", "avg_cc",
                                  "rfc", "lcom1", "lcom4", "lcom4_stateful", "dit", "dit_app", "noc", "cbo", "ca",
                                  "ce", "ce_app", "dup_lines", "dup_pct", "worst", "risk", "prio_counts",
                                  "hot", "findings", "smell_ids", "arr_keys", "yii_app",
                                  "max_method_sloc", "lcom_groups", "fields", "public_fields", "traits")}
        rec["out_refs"] = [o for o in d["out_refs"] if o in classes]
        rec["external_refs"] = [o for o in d["out_refs"] if o not in classes]
        rec["used_by"] = d["used_by"]
        rec["clone_partners"] = d["clone_partners"]
        rec["clone_regions"] = d["clone_regions"]
        rec["package"] = d["namespace"]
        rec["methods"] = [compact_method(m) for m in d["methods"]]
        rec["commented_code_ranges"] = smells._compress(d["commented_code_ranges"])
        class_records.append(rec)

    edges = []
    for fq, d in classes.items():
        for o in d["out_refs"]:
            if o in classes:
                edges.append([fq, o])
    return class_records, edges


def summarize(file_count, records, findings):
    priorities = Counter(f["priority"] for f in findings)
    return {
        "totals": {
            "files": file_count,
            "classes": len(records),
            "sloc": sum(c["sloc"] for c in records),
            "methods": sum(c["nom"] for c in records),
            "wmc": sum(c["wmc"] for c in records),
            "findings": len(findings),
        },
        "priority_totals": {str(p): priorities[p] for p in range(1, 6)},
    }


def smell_catalog(findings):
    smell_tot = defaultdict(lambda: Counter())
    for f in findings:
        smell_tot[f["smell"]][f["priority"]] += 1
    catalog = []
    for s in SMELLS:
        row = dict(s)
        row["count"] = sum(smell_tot[s["id"]].values())
        row["by_priority"] = {str(k): smell_tot[s["id"]].get(k, 0) for k in range(1, 6)}
        row["classes"] = len({f["class"] for f in findings if f["smell"] == s["id"]})
        catalog.append(row)
    return catalog


def analyze_scope(scope, first_id):
    """Compute clones, coupling and smells using only this folder's files."""
    parsed = corpus.load(scope)
    classes, _ = corpus.build_classes(parsed)
    if len(classes) != sum(len(row[2]) for row in parsed):
        raise ValueError(f"Nama kelas ganda dalam {scope}")

    dup, pair_lines = clones.detect(parsed)
    file_to_class = {d["file"]: fq for fq, d in classes.items()}
    findings = smells.detect_all(classes, dup, pair_lines, file_to_class)
    for finding in findings:
        finding["scope"] = scope

    for d in classes.values():
        d["scope"] = scope
        d["hot"] = d["ca"] >= 8

    assign_priorities(classes, findings, first_id)
    records, edges = compact_classes(classes)
    sources = {rel: text for rel, text, *_ in parsed}
    return records, findings, package_metrics(scope, classes), edges, sources


def print_summary(scope, summary):
    t = summary["totals"]
    counts = " | ".join(f"P{p}={n}" for p, n in summary["priority_totals"].items())
    print(f"{scope:<36} {t['files']:>3} file  {t['classes']:>3} kelas  "
          f"{t['findings']:>4} temuan  {counts}")


def build(scopes):
    records, findings, packages, edges = [], [], [], []
    sources, summaries = {}, {}
    class_names = set()
    for scope in scopes:
        rows, issues, groups, links, files = analyze_scope(scope, len(findings) + 1)
        names = {row["fqcn"] for row in rows}
        if class_names.intersection(names) or sources.keys() & files.keys():
            raise ValueError(f"Ada kelas atau file yang dihitung ulang pada {scope}")
        class_names.update(names)
        summaries[scope] = {**docs.scope_info(scope), **summarize(len(files), rows, issues)}
        print_summary(scope, summaries[scope])
        records.extend(rows)
        findings.extend(issues)
        packages.extend(groups)
        edges.extend(links)
        sources.update(files)

    # Only aggregate the completed results. Never rerun detectors across folders.
    summary = summarize(len(sources), records, findings)
    print_summary("TOTAL", summary)
    meta = {
        "generated": time.strftime("%Y-%m-%d %H:%M UTC", time.gmtime()),
        "repo": os.environ.get("GITHUB_REPOSITORY") or _repo_slug(),
        "branch": os.environ.get("GITHUB_REF_NAME") or _git(["branch", "--show-current"]) or "local",
        "commit": os.environ.get("GITHUB_SHA") or _git(["rev-parse", "HEAD"]) or "unknown",
        "scopes": summaries,
        "priority_legend": {str(k): {"label": v[0], "meaning": v[1]} for k, v in PRIORITY_LEGEND.items()},
        **summary,
        "thresholds": {"wmc": [20, 50], "cbo": [10, 20], "rfc": [50, 100], "dit": [3, 5], "noc": [5, 10],
                       "lcom4": [2, 4], "sloc": [300, 800], "nom": [15, 30], "cc": [10, 25], "dup_pct": [10, 30]},
    }
    analysis = {"meta": meta, "classes": records, "findings": findings, "packages": packages,
                "smells": smell_catalog(findings), "edges": edges}
    return analysis, sources


def main():
    parser = argparse.ArgumentParser(description="Analisis code smell PHP per folder.")
    parser.add_argument("output", nargs="?", type=Path, default=Path(HERE).parent,
                        help="Folder keluaran data.js dan sources.js")
    options = parser.add_mutually_exclusive_group()
    options.add_argument("--list-scopes", action="store_true", help="Tampilkan semua folder PHP")
    options.add_argument("--scope", help="Analisis satu folder saja, misalnya app/Services/Map")
    args = parser.parse_args()
    scopes = corpus.discover_scopes()
    if not scopes:
        parser.error(f"Tidak ada file PHP dalam cakupan di {corpus.ROOT}")
    if args.list_scopes:
        for scope, files in scopes.items():
            print(f"{scope} ({len(files)} file)")
        return
    if args.scope is not None:
        scope = args.scope.replace("\\", "/").rstrip("/")
        if scope not in scopes:
            parser.error(f"Scope tidak ditemukan: {scope}. Lihat --list-scopes.")
        scopes = [scope]

    analysis, sources = build(scopes)
    args.output.mkdir(parents=True, exist_ok=True)
    for filename, variable, data in (("data.js", "ANALYSIS", analysis),
                                     ("sources.js", "SOURCES", sources)):
        with (args.output / filename).open("w", encoding="utf-8") as fh:
            fh.write(f"window.{variable} = ")
            json.dump(data, fh, separators=(",", ":"))
            fh.write(";\n")


if __name__ == "__main__":
    main()
